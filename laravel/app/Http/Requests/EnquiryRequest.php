<?php

namespace App\Http\Requests;

use App\Services\AttachmentInspector;
use App\Services\OpsAlert;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class EnquiryRequest extends FormRequest
{
    /** @var array<int, array{file: UploadedFile, type: string, scan: array{0: string, 1: string}}> */
    public array $accepted = [];

    public function authorize(): bool
    {
        return true;
    }

    /** The hidden "website" field is invisible to people. Whoever fills it is a bot and gets a polite "sent". */
    public function isBot(): bool
    {
        return filled($this->input('website'));
    }

    protected function prepareForValidation(): void
    {
        // Every try counts here, right or wrong. The smaller limit in passedValidation() counts only what would be saved.
        $this->limit('enquiry-try:', 'tries_per_ip');

        // A list where a word belongs is not something a person can send. It becomes an empty field.
        foreach (['name', 'phone', 'company', 'email', 'country', 'service', 'project_type', 'area_m2', 'message', 'contact_method', 'consent', 'source_page', 'started_at'] as $field) {
            if (is_array($this->input($field))) {
                $this->merge([$field => null]);
            }
        }
        $this->merge([
            'phone' => strtr((string) $this->input('phone'), array_combine(['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'], range(0, 9))),
            'area_m2' => str_replace([',', '٬'], '', strtr((string) $this->input('area_m2'), array_combine(['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'], range(0, 9)))) ?: null,
            'email' => trim((string) $this->input('email')) ?: null,
        ]);
    }

    public function rules(): array
    {
        $c = config('redecor');

        return [
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:40', 'regex:/^[+()\d\s.\-]+$/', fn ($a, $v, $fail) => strlen(preg_replace('/\D/', '', $v)) < 7 ? $fail('') : null],
            'company' => ['nullable', 'string', 'max:160'],
            'email' => ['nullable', 'email:rfc', 'max:200', 'required_if:contact_method,email'],
            'country' => ['required', Rule::in($c['countries'])],
            'service' => ['required', Rule::in($c['enquiry']['services'])],
            'project_type' => ['nullable', Rule::in($c['types'])],
            'area_m2' => ['nullable', 'numeric', 'min:1', 'max:9999999'],
            'message' => ['nullable', 'string', 'max:4000'],
            'contact_method' => ['required', Rule::in($c['enquiry']['methods'])],
            'consent' => ['accepted'],
            'source_page' => ['nullable', 'string', 'max:200', 'regex:#^/[^\s<>]*$#'],
            'started_at' => ['nullable', 'integer'],
            'files' => ['nullable', 'array', 'max:'.$c['attachments']['max_files']],
            'files.*' => ['file'],
        ];
    }

    public function messages(): array
    {
        $e = fn (string $k, array $r = []) => copy_text("form.errors.{$k}", $r);
        $n = config('redecor.attachments.max_files');

        return [
            'name.*' => $e('name'), 'phone.*' => $e('phone'), 'phone' => $e('phone'),
            'email.required_if' => $e('email_needed'), 'email.*' => $e('email'),
            'country.*' => $e('country'), 'service.*' => $e('service'), 'consent.*' => $e('consent'),
            'area_m2.*' => $e('area'), 'message.*' => $e('message'), 'files.max' => $e('files_count', ['n' => $n]),
            'files.*.file' => $e('file_size', ['name' => '', 'mb' => config('redecor.attachments.max_file_mb')]),
            'files.*.uploaded' => $e('files_total', ['mb' => config('redecor.attachments.max_total_mb')]),
        ];
    }

    public function after(): array
    {
        return [function (Validator $v) {
            // A closure rule cannot carry the translated text itself.
            if ($v->errors()->has('phone')) {
                $v->errors()->forget('phone');
                $v->errors()->add('phone', copy_text('form.errors.phone'));
            }
            if ($this->isBot() || $v->errors()->isNotEmpty()) {
                return;
            }
            $started = (int) $this->input('started_at');
            if ($started > 0 && (now()->getTimestampMs() - $started) < config('redecor.enquiry.min_fill_ms')) {
                $v->errors()->add('form', copy_text('form.errors.too_fast'));

                return;
            }
            $this->checkFiles($v);
        }];
    }

    protected function passedValidation(): void
    {
        if ($this->isBot()) {
            return;
        }
        $this->limit('enquiry:', 'per_ip');
    }

    private function limit(string $prefix, string $max): void
    {
        $key = $prefix.$this->ip();
        if (RateLimiter::tooManyAttempts($key, config("redecor.enquiry.{$max}"))) {
            throw ValidationException::withMessages(['form' => copy_text('form.errors.too_many')])->status(429)->redirectTo($this->getRedirectUrl());
        }
        RateLimiter::hit($key, config('redecor.enquiry.per_ip_minutes') * 60);
    }

    protected function getRedirectUrl(): string
    {
        return lroute('contact').'#form';
    }

    private function checkFiles(Validator $v): void
    {
        $limits = config('redecor.attachments');
        $inspector = app(AttachmentInspector::class);
        $total = 0;
        foreach ($this->file('files') ?? [] as $file) {
            $name = mb_strimwidth($file->getClientOriginalName(), 0, 60, '…');
            $total += $file->getSize();
            if ($file->getSize() > $limits['max_file_mb'] * 1024 * 1024) {
                $v->errors()->add('files', copy_text('form.errors.file_size', ['name' => $name, 'mb' => $limits['max_file_mb']]));

                continue;
            }
            [$type, $problem] = $inspector->inspect($file->getRealPath());
            $scan = $problem === null ? $inspector->scan($file->getRealPath()) : ['', ''];
            if ($scan[0] === 'infected') {
                OpsAlert::send('attachment-infected', 'A file sent with the contact form was refused by the virus scanner.');
                $problem = 'infected';
            }
            if ($problem !== null) {
                $v->errors()->add('files', copy_text('form.errors.file_type', ['name' => $name, 'why' => copy_text("form.file_problems.{$problem}")]));

                continue;
            }
            $this->accepted[] = compact('file', 'type', 'scan');
        }
        if ($total > $limits['max_total_mb'] * 1024 * 1024) {
            $v->errors()->add('files', copy_text('form.errors.files_total', ['mb' => $limits['max_total_mb']]));
        }
    }
}
