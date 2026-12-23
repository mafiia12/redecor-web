<?php

namespace Tests\Feature;

use App\Filament\Resources\Enquiries\Pages\ListEnquiries;
use App\Filament\Resources\Enquiries\Pages\ViewEnquiry;
use App\Models\AuditLog;
use App\Models\Enquiry;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class CrmTest extends TestCase
{
    private function enquiry(array $more = []): Enquiry
    {
        $this->post('/contact', $this->enquiryData($more), ['Accept' => 'application/json'])->assertCreated();

        return Enquiry::latest('id')->first();
    }

    public function test_a_request_is_followed_from_new_to_won_with_a_full_history(): void
    {
        $e = $this->enquiry();
        $sales = $this->user('editor');
        $this->as($this->user());
        $page = fn () => Livewire::test(ViewEnquiry::class, ['record' => $e->id]);

        $page()->assertOk()->assertSee('Mona Adel')->callAction('status', ['status' => 'contacted', 'note' => 'Called'])->assertHasNoActionErrors();
        $page()->callAction('assign', ['user' => $sales->id])->callAction('followUp', ['date' => today()->subDays(2)->toDateString()])->callAction('note', ['note' => 'Wants a site visit']);
        $e->refresh();
        $this->assertSame(['contacted', $sales->id, true], [$e->status, $e->assigned_to_id, $e->isOverdue()]);
        $this->assertSame(['note', 'follow_up', 'assign', 'status'], $e->events->pluck('kind')->all());

        Livewire::test(ListEnquiries::class)->filterTable('overdue', true)->assertCanSeeTableRecords([$e]);
        $page()->callAction('status', ['status' => 'won']);
        $this->assertFalse($e->fresh()->isOverdue());
        Livewire::test(ListEnquiries::class)->filterTable('overdue', true)->assertCanNotSeeTableRecords([$e]);
        Livewire::test(ListEnquiries::class)->filterTable('status', ['won'])->assertCanSeeTableRecords([$e])->searchTable('no such person')->assertCanNotSeeTableRecords([$e]);
    }

    public function test_attachments_are_downloaded_by_administrators_only_and_every_download_is_logged(): void
    {
        $e = $this->enquiry(['files' => [$this->upload($this->jpeg(300, 200), 'plan.jpg')]]);
        $file = $e->attachments->first();
        $this->as($this->user('editor'))->get('/admin/files/attachments/'.$file->id)->assertForbidden();
        $r = $this->as($this->user())->get('/admin/files/attachments/'.$file->id)->assertOk()->assertDownload('plan.jpg');
        $this->assertSame('application/octet-stream', $r->headers->get('Content-Type'));
        $this->assertSame(1, AuditLog::where('action', 'download')->where('entity', 'EnquiryAttachment')->count());

        Livewire::test(ViewEnquiry::class, ['record' => $e->id])->callAction('delete');
        $this->assertSame(0, Enquiry::count());
        $this->assertSame([], Storage::disk('local')->allFiles('enquiries'));
    }

    public function test_an_export_cannot_run_formulas_a_visitor_typed(): void
    {
        $this->enquiry(['name' => '=HYPERLINK("http://evil.test","x")', 'company' => '@SUM(1)', 'message' => "عايز\nعرض سعر"]);
        $this->as($this->user());
        $csv = $this->get('/admin/export/enquiries.csv')->assertOk()->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString('\'=HYPERLINK', $csv);
        $this->assertStringContainsString('\'@SUM', $csv);

        $path = tempnam(sys_get_temp_dir(), 'rd').'.xlsx';
        file_put_contents($path, $this->get('/admin/export/enquiries.xlsx')->streamedContent());
        $sheet = IOFactory::load($path)->getActiveSheet();
        $this->assertSame('s', $sheet->getCell('D2')->getDataType());
        $this->assertStringContainsString('عرض سعر', $sheet->getCell('M2')->getValue());
        $this->assertSame(1, substr_count($this->get('/admin/export/enquiries.csv?status=lost')->streamedContent(), "\n"));
    }

    public function test_deleting_a_request_leaves_a_line_in_the_log_without_personal_data(): void
    {
        $this->as($this->user());
        $this->postJson('/contact', $this->enquiryData())->assertCreated();
        $enquiry = Enquiry::sole();
        Livewire::test(ViewEnquiry::class, ['record' => $enquiry->id])->callAction('delete');
        $this->assertSame(0, Enquiry::count());
        $line = AuditLog::where(['action' => 'delete', 'entity' => 'Enquiry'])->sole();
        $this->assertSame(['reference' => $enquiry->reference], $line->changes);
    }
}
