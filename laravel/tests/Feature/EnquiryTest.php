<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\URL;
use Illuminate\Http\Request;
use App\Services\AttachmentInspector;
use App\Mail\EnquiryDigest;
use App\Mail\NewEnquiry;
use App\Models\Enquiry;
use App\Services\EnquiryMailer;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;
use ZipArchive;

class EnquiryTest extends TestCase
{
    private function send(array $more = [], string $path = '/contact')
    {
        return $this->postJson($path, $this->enquiryData($more));
    }

    public function test_a_request_is_saved_with_a_reference(): void
    {
        $this->send(['phone' => '٠١٠٠٠٠٠٠٠٠٠', 'area_m2' => '١٬٢٠٠', 'source_page' => '/projects/x'], '/ar/contact')->assertCreated();
        $e = Enquiry::sole();
        $this->assertSame(['01000000000', 1200.0, 'ar', 'new', '/projects/x'], [$e->phone, $e->area_m2, $e->lang, $e->fresh()->status, $e->source_page]);
        $this->assertMatchesRegularExpression('/^RD-\d{6}-[0-9A-F]{5}$/', $e->reference);
    }

    public function test_the_form_also_works_without_javascript(): void
    {
        $this->post('/contact', $this->enquiryData())->assertRedirect(url('/contact').'#form')->assertSessionHas('enquiry_done');
        $this->post('/ar/contact', $this->enquiryData(['name' => '']))->assertRedirect(url('/ar/contact').'#form')->assertSessionHasErrors('name');
    }

    public function test_missing_and_wrong_fields_are_explained(): void
    {
        $this->send(['name' => '', 'phone' => '12', 'consent' => '', 'service' => 'x', 'country' => 'us', 'contact_method' => 'email', 'email' => ''])
            ->assertStatus(422)->assertJsonValidationErrors(['name', 'phone', 'consent', 'service', 'country', 'email']);
        $this->assertSame(0, Enquiry::count());
    }

    public function test_a_bot_that_fills_the_hidden_field_is_told_ok_and_nothing_is_saved(): void
    {
        $this->send(['website' => 'http://spam.test'])->assertCreated();
        $this->assertSame(0, Enquiry::count());
    }

    public function test_a_form_sent_in_under_a_second_is_refused(): void
    {
        $this->send(['started_at' => now()->subMilliseconds(400)->getTimestampMs()])->assertStatus(422)->assertJsonValidationErrors('form');
    }

    public function test_a_double_click_does_not_create_two_requests(): void
    {
        $a = $this->send()->assertCreated()->json('text');
        $this->assertSame($a, $this->send()->assertCreated()->json('text'));
        $this->assertSame(1, Enquiry::count());
        $this->travel(31)->minutes();
        $this->send(['started_at' => now()->subMinute()->getTimestampMs()])->assertCreated();
        $this->assertSame(2, Enquiry::count());
    }

    public function test_one_address_can_send_five_requests_in_ten_minutes(): void
    {
        foreach (range(1, 5) as $i) {
            $this->send(['message' => "Request {$i}"])->assertCreated();
        }
        $this->send(['message' => 'Request 6'])->assertStatus(429);
        $this->assertSame(5, Enquiry::count());
    }

    public function test_files_are_kept_outside_the_public_folder_under_a_random_name(): void
    {
        $this->post('/contact', $this->enquiryData(['files' => [$this->upload($this->jpeg(400, 300), '../../plan <1>.jpg')]]), ['Accept' => 'application/json'])->assertCreated();
        $a = Enquiry::sole()->attachments()->sole();
        $this->assertSame('jpg', $a->detected_type);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{40}\.bin$/', $a->stored_name);
        $this->assertStringNotContainsString('/', $a->original_name);
        Storage::disk('local')->assertExists('enquiries/'.$a->stored_name);
        Storage::disk('public')->assertMissing('enquiries/'.$a->stored_name);
        $this->get('/admin/files/attachments/'.$a->id)->assertRedirect('/admin/login');
        $this->get('/media/enquiries/'.$a->stored_name)->assertNotFound();
        $this->get('/storage/enquiries/'.$a->stored_name)->assertNotFound();
    }

    private static function zipWith(array $entries): string
    {
        $path = tempnam(sys_get_temp_dir(), 'rd').'.zip';
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        foreach ($entries as $name => $body) {
            $zip->addFromString($name, $body);
        }
        $zip->close();

        return $path;
    }

    private static function file(string $body): string
    {
        $path = tempnam(sys_get_temp_dir(), 'rd');
        file_put_contents($path, $body);

        return $path;
    }

    public static function badFiles(): array
    {
        return [
            'php named pdf' => [fn () => self::file('<?php echo 1;'), 'plan.pdf'],
            'windows program named jpg' => [fn () => self::file('MZ'.str_repeat("\0", 200)), 'photo.jpg'],
            'script' => [fn () => self::file("#!/bin/sh\nls"), 'a.png'],
            'html' => [fn () => self::file('<html><script>1</script></html>'), 'a.pdf'],
            'svg' => [fn () => self::file('<svg xmlns="http://www.w3.org/2000/svg"/>'), 'a.svg'],
            'empty' => [fn () => self::file(''), 'a.pdf'],
            'broken jpeg' => [fn () => self::file("\xFF\xD8\xFF".'nothing'), 'a.jpg'],
            'zip with a program' => [fn () => self::zipWith(['drawings/run.exe' => 'x']), 'a.zip'],
            'zip inside a zip' => [fn () => self::zipWith(['b.zip' => 'x']), 'a.zip'],
            'zip that climbs out' => [fn () => self::zipWith(['../../evil.txt' => 'x']), 'a.zip'],
            'zip of programs that mentions a pdf' => [fn () => self::zipWith(['%PDF-1.7.txt' => '%PDF-1.7', 'run.exe' => 'x']), 'a.pdf'],
            'zip bomb' => [fn () => self::zipWith(['zeros.bin' => str_repeat("\0", 3 * 1024 * 1024)]), 'a.zip'],
            'excel with macros' => [fn () => self::zipWith(['[Content_Types].xml' => '<x/>', 'xl/workbook.xml' => '<x/>', 'xl/vbaProject.bin' => 'x']), 'a.xlsx'],
        ];
    }

    #[DataProvider('badFiles')]
    public function test_dangerous_files_are_refused_whatever_their_name(\Closure $make, string $name): void
    {
        $this->post('/contact', $this->enquiryData(['files' => [$this->upload($make(), $name)]]), ['Accept' => 'application/json'])->assertStatus(422);
        $this->assertSame(0, Enquiry::count());
        $this->assertSame([], Storage::disk('local')->allFiles('enquiries'));
    }

    public function test_ordinary_drawings_and_documents_are_accepted(): void
    {
        $files = [
            $this->upload(self::file("%PDF-1.7\n"), 'a.pdf'),
            $this->upload(self::file('AC1032'.str_repeat("\0", 50)), 'b.dwg'),
            $this->upload(self::zipWith(['plans/ground.pdf' => '%PDF-1.4', 'plans/first.dwg' => 'AC1032']), 'c.zip'),
        ];
        $this->post('/contact', $this->enquiryData(['files' => $files]), ['Accept' => 'application/json'])->assertCreated();
        $this->assertSame(['pdf', 'dwg', 'zip'], Enquiry::sole()->attachments->pluck('detected_type')->all());
        $this->post('/contact', $this->enquiryData(['message' => 'four', 'files' => array_fill(0, 4, $this->upload(self::file("%PDF-1.7\n"), 'a.pdf'))]), ['Accept' => 'application/json'])->assertStatus(422);
    }

    public function test_mail_goes_out_when_it_is_set_up_and_the_request_is_kept_when_it_is_not(): void
    {
        Mail::fake();
        $this->send();
        $this->assertSame('not_configured', Enquiry::sole()->notify_status);
        Mail::assertNothingSent();

        config(['redecor.notify_to' => ['office@example.test']]);
        $this->travel(2)->minutes();
        $this->assertSame(1, app(EnquiryMailer::class)->retryPending());
        Mail::assertSent(NewEnquiry::class, fn ($m) => $m->hasTo('office@example.test'));
        $this->assertSame('sent', Enquiry::sole()->notify_status);
        $this->assertSame(0, app(EnquiryMailer::class)->retryPending());
    }

    public function test_a_mail_server_failure_does_not_lose_the_request_and_is_retried_a_limited_number_of_times(): void
    {
        config(['redecor.notify_to' => ['office@example.test'], 'mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1]);
        $this->send()->assertCreated();
        $this->assertSame(['failed', 1], [Enquiry::sole()->notify_status, Enquiry::sole()->notify_attempts]);
        foreach (range(1, 8) as $i) {
            $this->travel(4)->hours();
            app(EnquiryMailer::class)->retryPending();
        }
        $this->assertSame(EnquiryMailer::MAX_ATTEMPTS, Enquiry::sole()->notify_attempts);
        $this->assertStringNotContainsString('127.0.0.1', Enquiry::sole()->notify_error);
    }

    public function test_the_daily_summary_lists_new_and_late_requests_and_stays_quiet_otherwise(): void
    {
        Mail::fake();
        config(['redecor.notify_to' => ['a@example.test'], 'redecor.digest_to' => ['boss@example.test']]);
        $this->assertFalse(app(EnquiryMailer::class)->digest());
        $this->send();
        Enquiry::sole()->update(['next_follow_up' => today()->subDay()]);
        $this->assertTrue(app(EnquiryMailer::class)->digest());
        Mail::assertSent(EnquiryDigest::class, fn ($m) => $m->hasTo('boss@example.test') && str_contains($m->render(), 'Mona Adel'));
    }

    public function test_a_field_sent_as_a_list_is_refused_without_an_error_page(): void
    {
        $lists = array_fill_keys(['name', 'phone', 'email', 'company', 'area_m2', 'message', 'service', 'country', 'project_type', 'contact_method', 'source_page', 'started_at', 'consent'], ['x' => ['y']]);
        $this->postJson('/contact', $lists)->assertStatus(422)->assertJsonValidationErrors(['name', 'phone', 'service']);

        $this->from('/contact')->post('/contact', $lists)->assertRedirect();
        $this->get('/contact')->assertOk();
        $this->postJson('/contact', $this->enquiryData(['files' => 'x']))->assertStatus(422);
        $this->assertSame(0, Enquiry::count());
    }

    public function test_a_flood_of_wrong_forms_is_slowed_down(): void
    {
        foreach (range(1, 30) as $i) {
            $this->send(['name' => ''])->assertStatus(422);
        }
        $this->send(['name' => ''])->assertStatus(429)->assertJsonValidationErrors('form');
        $this->post('/ar/contact', $this->enquiryData(['name' => '']))->assertRedirect(url('/ar/contact').'#form')->assertSessionHasErrors('form');
    }

    public function test_links_in_mails_use_the_address_of_the_site_whatever_the_request_said(): void
    {
        config(['app.url' => 'https://www.redecor.test']);
        $enquiry = Enquiry::create(['reference' => 'RD-1', 'name' => 'Mona & Co', 'phone' => '1', 'country' => 'eg', 'service' => 'fit-out', 'contact_method' => 'phone', 'lang' => 'en', 'message' => 'Tom & "Jerry"', 'fingerprint' => 'x'])->fresh('attachments');
        URL::setRequest(Request::create('http://evil.test/contact'));

        foreach ([new NewEnquiry($enquiry), new EnquiryDigest(collect([$enquiry]), collect())] as $mail) {
            $mail->assertSeeInHtml('https://www.redecor.test/admin/enquiries/'.$enquiry->id, false)->assertDontSeeInHtml('evil.test');
        }
        (new NewEnquiry($enquiry))->assertSeeInText('https://www.redecor.test/admin/enquiries/'.$enquiry->id)->assertSeeInText('Mona & Co')->assertSeeInText('Tom & "Jerry"');
    }

    public function test_a_virus_scanner_that_hangs_up_is_reported_as_an_unfinished_scan(): void
    {
        $server = stream_socket_server('tcp://127.0.0.1:0');
        config(['redecor.clamav_socket' => 'tcp://'.stream_socket_get_name($server, false)]);
        $path = self::file("%PDF-1.7\n".str_repeat('x', 9 * 1024 * 1024));
        $scanner = proc_open([PHP_BINARY, '-r', 'fclose(stream_socket_accept(fopen("php://fd/3", "r+")));'], [3 => $server], $pipes);
        $answer = app(AttachmentInspector::class)->scan($path);
        proc_close($scanner);
        $this->assertSame('error', $answer[0]);
    }

    public function test_a_slow_mail_server_is_given_up_on(): void
    {
        $this->assertLessThanOrEqual(20, config('mail.mailers.smtp.timeout') ?? 60);
    }
}
