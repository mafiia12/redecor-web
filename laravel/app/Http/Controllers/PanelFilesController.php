<?php

namespace App\Http\Controllers;

use App\Models\Approval;
use App\Models\AuditLog;
use App\Models\Enquiry;
use App\Models\EnquiryAttachment;
use App\Models\SiteDocument;
use App\Services\Backup;
use App\Services\ProjectImporter;
use App\Services\Readiness;
use App\Services\Sheet;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

/** Private files and exports. Each download is checked here again and written to the audit log. */
class PanelFilesController extends Controller
{
    public function preview(Request $request)
    {
        $request->session()->put('staff_preview', true);
        $to = $request->query('to');

        return redirect()->to(is_string($to) && preg_match('#^/(?!/)[A-Za-z0-9/_\-]*$#', $to) ? $to : '/ar');
    }

    public function attachment(EnquiryAttachment $attachment)
    {
        abort_unless(auth()->user()->isAdmin(), 403);
        abort_if($attachment->scan_status === 'infected', 403);
        AuditLog::record('download', $attachment, ['enquiry' => $attachment->enquiry_id]);

        return $this->send('enquiries/'.$attachment->stored_name, $attachment->original_name);
    }

    public function evidence(Approval $approval)
    {
        abort_unless(auth()->user()->canEdit() && $approval->evidence_file, 403);
        AuditLog::record('download', $approval);

        return $this->send('evidence/'.$approval->evidence_file, $approval->evidence_filename ?: 'evidence');
    }

    public function document(SiteDocument $document)
    {
        return $this->send('documents/'.$document->stored_name, $document->filename);
    }

    public function backup(string $name)
    {
        abort_unless(auth()->user()->isAdmin(), 403);
        $path = Backup::find($name);
        abort_unless($path !== null, 404);
        AuditLog::record('download', 'Backup', ['file' => $name]);

        return response()->download($path, $name);
    }

    public function enquiries(Request $request, string $format)
    {
        abort_unless(auth()->user()->isAdmin(), 403);
        $day = fn (string $name) => Validator::make($request->only($name), [$name => 'required|string|date_format:Y-m-d'])->passes() ? $request->query($name) : null;
        $filters = array_filter(['status' => $request->query('status'), 'from' => $day('from'), 'to' => $day('to')], is_string(...));
        AuditLog::record('export', 'Enquiry', ['format' => $format] + $filters);
        $status = $filters['status'] ?? null;
        $rows = Enquiry::query()->with('assignee')->withCount('attachments')->orderByDesc('id')
            ->when(in_array($status, config('redecor.enquiry.statuses'), true), fn ($q) => $q->where('status', $status))
            ->when($filters['from'] ?? null, fn ($q, $from) => $q->whereDate('created_at', '>=', $from))
            ->when($filters['to'] ?? null, fn ($q, $to) => $q->whereDate('created_at', '<=', $to))
            ->lazy(200)->map(fn (Enquiry $e) => [
                'reference' => $e->reference, 'created' => $e->created_at->format('Y-m-d H:i'), 'status' => __("admin.status.{$e->status}"), 'name' => $e->name, 'company' => $e->company,
                'phone' => $e->phone, 'email' => $e->email, 'method' => __("site.form.methods.{$e->contact_method}"), 'country' => __("site.countries.{$e->country}"),
                'service' => __("site.form.services.{$e->service}"), 'type' => $e->project_type ? __("site.types.{$e->project_type}") : '', 'area' => $e->area_m2, 'message' => $e->message,
                'assignee' => $e->assignee?->name, 'follow_up' => $e->next_follow_up?->format('Y-m-d'), 'files' => $e->attachments_count, 'page' => $e->source_page, 'lang' => $e->lang,
            ]);

        return Sheet::download($rows, __('admin.export.enquiries'), 'redecor-enquiries', $format);
    }

    public function readiness(string $format)
    {
        $rows = collect(Readiness::rows())->map(fn ($r) => [
            'kind' => __("admin.{$r['kind']}"), 'permission' => __("admin.permission.{$r['permission']}"), 'published' => $r['published'] ? 'نعم' : 'لا', 'ready' => $r['ready'] ? 'نعم' : 'لا',
            'missing' => implode('، ', array_map(fn ($m) => __("admin.missing.{$m}"), $r['missing'])),
        ] + $r);

        return Sheet::download($rows, __('admin.export.readiness'), 'redecor-readiness', $format);
    }

    public function template(ProjectImporter $importer)
    {
        return response()->streamDownload(fn () => $importer->template(), 'redecor-projects-template.xlsx');
    }

    public function photoMap()
    {
        return response()->streamDownload(fn () => print ("filename,project_slug,order,kind,is_cover,alt_en,alt_ar\n"), 'redecor-photo-map.csv', ['Content-Type' => 'text/csv']);
    }

    private function send(string $path, string $name)
    {
        $disk = Storage::disk('local');
        abort_unless($disk->exists($path), 404);

        // Always a download, never opened inside the panel's own address.
        return $disk->download($path, $name, ['Content-Type' => 'application/octet-stream', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store']);
    }
}
