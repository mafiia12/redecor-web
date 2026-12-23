<?php

namespace App\Filament\Support;

use App\Models\Approval;
use App\Models\Client;
use App\Models\Image;
use App\Models\Project;
use App\Services\AttachmentInspector;
use App\Services\ImageStore;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Fieldset;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use RuntimeException;

/** Form fields and buttons that several screens share. */
class Ui
{
    /** The largest single file, in KB, that both we and the server's PHP settings accept. */
    public static function uploadLimit(int $wanted, ?string $perFile = null, ?string $perRequest = null): int
    {
        $perFile = ini_parse_quantity($perFile ?? (string) ini_get('upload_max_filesize')) / 1024;
        // The request holds a few lines besides the file.
        $perRequest = ini_parse_quantity($perRequest ?? (string) ini_get('post_max_size')) / 1024 - 64;

        return (int) min($wanted, $perFile > 0 ? $perFile : $wanted, $perRequest > 0 ? $perRequest : $wanted);
    }

    public static function megabytes(int $kb): string
    {
        return round($kb / 1024).'MB';
    }

    /** @return array<string, string> choices for a config list, with labels from the language files */
    public static function options(string $configKey, string $langPrefix): array
    {
        return collect(config($configKey))->mapWithKeys(fn ($v) => [$v => __("{$langPrefix}.{$v}")])->all();
    }

    /** The same field in Arabic and English, side by side. */
    public static function pair(string $name, string $label, int $max = 200, bool $long = false, bool $required = false, int $rows = 4): Fieldset
    {
        $make = fn (string $l, string $title) => ($long ? Textarea::make("{$name}_{$l}")->rows($rows)->autosize() : TextInput::make("{$name}_{$l}"))
            ->label($title)->maxLength($max)->required($required && $l === 'en')
            ->dehydrateStateUsing(fn ($state) => trim((string) $state))
            ->extraInputAttributes(['dir' => $l === 'ar' ? 'rtl' : 'ltr']);

        return Fieldset::make($label)->schema([$make('ar', 'عربي'), $make('en', 'English')])->columns(2)->columnSpanFull();
    }

    /** A photo picker that stores the photo through ImageStore and keeps its id. */
    public static function photo(string $name, string $label): FileUpload
    {
        return FileUpload::make($name)->label($label)
            ->image()->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])->maxSize(self::uploadLimit(config('redecor.image.max_upload_kb')))
            ->fetchFileInformation(false)
            ->afterStateHydrated(fn (FileUpload $component, $state) => $component->rawState(filled($state) ? [(string) Str::uuid() => (string) $state] : []))
            ->getUploadedFileUsing(function (string $file): ?array {
                $image = ctype_digit($file) ? Image::find($file) : null;

                return $image ? ['name' => $image->original_name ?: 'photo.webp', 'size' => 0, 'type' => 'image/webp', 'url' => $image->url(480)] : null;
            })
            ->saveUploadedFileUsing(function (FileUpload $component, TemporaryUploadedFile $file): string {
                try {
                    return (string) app(ImageStore::class)->fromUpload($file)->id;
                } catch (RuntimeException $e) {
                    throw ValidationException::withMessages([$component->getStatePath() => $e->getMessage()]);
                }
            })
            ->helperText('JPG أو PNG أو WebP. بنعمل منها مقاسات WebP ونشيل بيانات الكاميرا تلقائيًا.');
    }

    /** @param  Closure  $image  returns the Image model, or null */
    public static function thumb(Closure $image, int $width, int $height): ImageColumn
    {
        return ImageColumn::make('thumb')->label('')->state(fn ($record) => ($i = $image($record)) ? url($i->url(480)) : null)
            ->checkFileExistence(false)->imageWidth($width)->imageHeight($height)->extraImgAttributes(['alt' => '', 'loading' => 'lazy']);
    }

    /** Runs a change and shows a refusal as a message instead of an error page. */
    public static function attempt(Closure $change, string $done): bool
    {
        try {
            $change();
        } catch (ValidationException|RuntimeException $e) {
            // Only messages written for people are shown. Database and system errors go to the log.
            if (! $e instanceof ValidationException && $e::class !== RuntimeException::class) {
                throw $e;
            }
            Notification::make()->danger()->title($e instanceof ValidationException ? collect($e->errors())->flatten()->first() : $e->getMessage())->persistent()->send();

            return false;
        }
        Notification::make()->success()->title($done)->send();

        return true;
    }

    public static function permissionColor(string $state): string
    {
        return ['approved' => 'success', 'pending' => 'warning', 'rejected' => 'danger', 'revoked' => 'danger'][$state] ?? 'gray';
    }

    /** Publishing an item that visitors would still not see is refused, with the reason. */
    private static function publish(Project|Client $record): void
    {
        if ($record->permission() === 'approved' && $reason = $record->publishBlocker()) {
            throw ValidationException::withMessages(['published' => $reason]);
        }
        $record->update(['published' => true]);
    }

    public static function publishAction(): Action
    {
        return Action::make('publish')
            ->label(fn (Project|Client $record) => $record->published ? 'إخفاء من الموقع' : 'نشر على الموقع')
            ->icon(fn (Project|Client $record) => $record->published ? Heroicon::OutlinedEyeSlash : Heroicon::OutlinedRocketLaunch)
            ->color(fn (Project|Client $record) => $record->published ? 'gray' : 'success')
            ->requiresConfirmation()
            ->authorize('update')
            ->action(fn (Project|Client $record) => self::attempt(
                fn () => $record->published ? $record->fresh()->update(['published' => false]) : self::publish($record->fresh()),
                $record->published ? 'اتشال من الموقع.' : 'اتنشر على الموقع.',
            ));
    }

    /** Fields for one line of the approvals register. */
    public static function approvalFields(string $subject): array
    {
        $types = collect(config('redecor.approval_types'))->reject(fn ($t) => $t === ($subject === 'client' ? 'client_permission_to_publish' : 'logo_usage_permission'));

        return [
            Select::make('approval_type')->label('نوع الموافقة')->options($types->mapWithKeys(fn ($t) => [$t => __("admin.approval_type.{$t}")]))->default($types->first())->required()->selectablePlaceholder(false),
            Select::make('status')->label('الحالة')->options(self::options('redecor.approval_statuses', 'admin.permission'))->default('approved')->required()->selectablePlaceholder(false),
            TextInput::make('approved_by_name')->label('مين وافق')->maxLength(160)->requiredIf('status', 'approved')->validationMessages(['required_if' => 'اكتب اسم اللي وافق.']),
            TextInput::make('approver_organization')->label('الجهة')->maxLength(160),
            DatePicker::make('approval_date')->label('تاريخ الموافقة')->maxDate(now()->endOfDay())->default(today()),
            Textarea::make('evidence_note')->label('الدليل')->placeholder('مثال: إيميل بتاريخ كذا، رسالة WhatsApp، عقد')->rows(2)->maxLength(500),
            FileUpload::make('evidence')->label('ملف الدليل (اختياري)')->storeFiles(false)->maxSize(self::uploadLimit(15360))->acceptedFileTypes(['application/pdf', 'image/jpeg', 'image/png'])->helperText('PDF أو صورة، حتى '.self::megabytes(self::uploadLimit(15360)).'. بيتحفظ في مكان خاص مش على الموقع.'),
        ];
    }

    public static function recordApproval(Project|Client $subject, array $data): void
    {
        $file = $data['evidence'] ?? null;
        $details = collect($data)->only(['approved_by_name', 'approver_organization', 'approval_date', 'evidence_note'])->map(fn ($v) => $v ?? '')->all();
        $details['approval_date'] = $details['approval_date'] ?: null;
        if ($file instanceof TemporaryUploadedFile) {
            [$type, $problem] = app(AttachmentInspector::class)->inspect($file->getRealPath());
            if ($problem !== null || ! in_array($type, ['pdf', 'jpg', 'png'], true)) {
                throw ValidationException::withMessages(['evidence' => 'ملف الدليل لازم يكون PDF أو صورة سليمة.']);
            }
            $name = bin2hex(random_bytes(20)).'.bin';
            Storage::disk('local')->put('evidence/'.$name, $file->get());
            $details += ['evidence_file' => $name, 'evidence_filename' => mb_substr($file->getClientOriginalName(), 0, 200)];
        }
        Approval::record($subject, $data['approval_type'], $data['status'], $details);
    }

    public static function approvalAction(string $subject): Action
    {
        return Action::make('approval')->label('تسجيل موافقة')->icon(Heroicon::OutlinedClipboardDocumentCheck)->color('primary')
            ->authorize('update')
            ->modalDescription('السجل بيزيد بس ومش بيتمسح. أي تغيير بيتسجل سطر جديد، وسحب الموافقة بيخفي العنصر من الموقع فورًا.')
            ->schema(self::approvalFields($subject))
            ->action(fn (Project|Client $record, array $data) => self::attempt(fn () => self::recordApproval($record->fresh(), $data), 'اتسجلت.'));
    }

    /** One approval for several items, with the choice to publish them in the same step. */
    public static function bulkApproval(string $subject): BulkAction
    {
        return BulkAction::make('approve')->label('تسجيل موافقة للمحدد')->icon(Heroicon::OutlinedClipboardDocumentCheck)
            ->authorize(fn () => auth()->user()->canEdit())
            ->modalDescription('نفس الموافقة هتتسجل لكل عنصر محدد في السجل.')
            ->schema([...self::approvalFields($subject), Toggle::make('publish')->label('انشرهم على الموقع بعد التسجيل')])
            ->deselectRecordsAfterCompletion()
            ->action(function (Collection $records, array $data) {
                $left = [];
                self::attempt(function () use ($records, $data, &$left) {
                    foreach ($records as $record) {
                        $record = $record->fresh();
                        self::recordApproval($record, $data);
                        if (! $data['publish'] || $record->permission() !== 'approved') {
                            continue;
                        }
                        if ($reason = $record->publishBlocker()) {
                            $left[] = ($record->title_ar ?: $record->title_en ?: $record->name).': '.$reason;
                        } else {
                            $record->update(['published' => true]);
                        }
                    }
                }, 'اتسجلت الموافقة لعدد '.$records->count().'.');
                if ($left) {
                    Notification::make()->warning()->title('اتسابوا مخفيين')->body(implode("\n", $left))->persistent()->send();
                }
            });
    }

    public static function bulkPublish(bool $on): BulkAction
    {
        return BulkAction::make($on ? 'publish' : 'unpublish')->label($on ? 'نشر المحدد' : 'إخفاء المحدد')->icon($on ? Heroicon::OutlinedRocketLaunch : Heroicon::OutlinedEyeSlash)
            ->authorize(fn () => auth()->user()->canEdit())->requiresConfirmation()->deselectRecordsAfterCompletion()
            ->action(function (Collection $records) use ($on) {
                $ready = $on ? $records->filter(fn ($r) => (! config('redecor.enforce_approvals') || $r->permission() === 'approved') && ! $r->publishBlocker()) : $records;
                $ready->each(fn ($r) => $r->update(['published' => $on]));
                $left = $records->count() - $ready->count();
                Notification::make()->title(($on ? 'اتنشر ' : 'اتخفى ').$ready->count())->body($left ? "{$left} من غير موافقة أو من غير صور، فاتسابوا مخفيين." : null)->status($left ? 'warning' : 'success')->send();
            });
    }
}
