<?php

namespace App\Services;

use App\Http\Requests\EnquiryRequest;
use App\Models\Enquiry;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

class EnquiryIntake
{
    /** Saves the enquiry and its files together. A bot gets null, a double click gets the enquiry it already sent. */
    public function accept(EnquiryRequest $request): ?Enquiry
    {
        if ($request->isBot()) {
            return null;
        }
        $data = Arr::only($request->validated(), ['name', 'phone', 'company', 'email', 'country', 'service', 'project_type', 'area_m2', 'message', 'contact_method', 'source_page']);
        $data = array_map(fn ($v) => is_string($v) ? trim($v) : $v, $data);
        foreach (['company', 'email', 'project_type'] as $k) {
            $data[$k] = $data[$k] ?? '';
        }
        $files = array_map(fn ($a) => $a + ['sha256' => hash_file('sha256', $a['file']->getRealPath())], $request->accepted);
        $fingerprint = hash('sha256', mb_strtolower(implode('|', [
            $data['name'], preg_replace('/\D/', '', $data['phone']), $data['email'], $data['service'], $data['message'] ?? '', implode(',', array_column($files, 'sha256')),
        ])));

        $same = Enquiry::where('fingerprint', $fingerprint)->where('created_at', '>', now()->subMinutes(config('redecor.enquiry.dedupe_minutes')))->first();
        if ($same) {
            return $same;
        }

        $disk = Storage::disk('local');
        $stored = [];
        try {
            return DB::transaction(function () use ($data, $files, $fingerprint, $disk, &$stored) {
                $enquiry = Enquiry::create($data + [
                    'reference' => Enquiry::nextReference(), 'lang' => app()->getLocale(), 'fingerprint' => $fingerprint,
                ]);
                foreach ($files as $f) {
                    $name = bin2hex(random_bytes(20)).'.bin';
                    $disk->putFileAs('enquiries', $f['file'], $name);
                    $stored[] = 'enquiries/'.$name;
                    $enquiry->attachments()->create([
                        'stored_name' => $name,
                        'original_name' => mb_substr(preg_replace('/[\x00-\x1F\x7F\/\\\\]/u', '_', $f['file']->getClientOriginalName()), 0, 200),
                        'size' => $f['file']->getSize(), 'detected_type' => $f['type'], 'sha256' => $f['sha256'],
                        'scan_status' => $f['scan'][0], 'scan_detail' => $f['scan'][1],
                    ]);
                }

                return $enquiry;
            });
        } catch (Throwable $e) {
            $disk->delete($stored);
            throw $e;
        }
    }
}
