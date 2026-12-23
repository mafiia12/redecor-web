<?php

namespace Tests\Feature;

use App\Models\Enquiry;
use App\Services\EnquiryMailer;
use App\Support\Prose;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Tests\MakesContent;
use Tests\TestCase;

class MonitoringTest extends TestCase
{
    use MakesContent;

    public function test_the_deep_health_check_hides_its_details_without_the_token(): void
    {
        config(['redecor.health_token' => 'monitor-token']);

        $this->get('/health/ready')->assertOk()->assertExactJson(['ok' => true]);
        $this->get('/health/ready', ['X-Health-Token' => 'wrong'])->assertExactJson(['ok' => true]);
        $this->get('/health/ready', ['X-Health-Token' => 'monitor-token'])->assertOk()->assertJson(['ok' => true, 'database' => true, 'storage' => true, 'failed_notifications' => 0]);
    }

    public function test_a_server_error_sends_one_alert_without_visitor_data(): void
    {
        Http::fake();
        config(['redecor.alert_webhook_url' => 'https://hooks.example.test/x']);

        report(new RuntimeException('phone 0100 leaked in a message'));
        report(new RuntimeException('again'));

        Http::assertSentCount(1);
        Http::assertSent(fn ($r) => str_contains($r['text'], 'server-error') && ! str_contains($r['text'], '0100'));
    }

    public function test_alerts_are_off_without_an_https_address(): void
    {
        Http::fake();
        config(['redecor.alert_webhook_url' => 'http://insecure.example.test']);
        report(new RuntimeException('x'));
        Http::assertNothingSent();
    }

    public function test_mail_that_keeps_failing_raises_an_alert(): void
    {
        Http::fake();
        config(['redecor.alert_webhook_url' => 'https://hooks.example.test/x', 'redecor.notify_to' => ['office@example.test'], 'mail.default' => 'array']);
        Mail::shouldReceive('to')->andThrow(new RuntimeException('smtp down'));
        $enquiry = Enquiry::create(['reference' => 'RD-1', 'name' => 'Mona', 'phone' => '1', 'country' => 'eg', 'service' => 'fit-out', 'notify_attempts' => EnquiryMailer::MAX_ATTEMPTS - 1]);

        app(EnquiryMailer::class)->send($enquiry->fresh());

        Http::assertSent(fn ($r) => str_contains($r['text'], 'RD-1') && ! str_contains($r['text'], 'Mona'));
    }

    public function test_long_texts_keep_their_headings_and_fact_lines(): void
    {
        $this->assertSame([['p', 'First.'], ['h', 'The site'], ['p', 'Second.']], Prose::blocks("First.\n\n## The site\nSecond."));
        $this->assertSame([[['المدة', '5 شهور'], ['Area', '420 m²']], 'Plain sentence.'], Prose::factsAndText("المدة: 5 شهور\nPlain sentence.\nArea: 420 m²"));

        $p = $this->live($this->project('Delta Lobby', ['story_en' => "First part.\n\n## The site\n\nSecond part.", 'details_en' => "Duration: 5 months\nHanded over in one phase."]));
        $this->get('/projects/'.$p->slug)->assertOk()->assertSee('<h3 class="h-small">The site</h3>', false)->assertSee('<dt>Duration</dt><dd>5 months</dd>', false)->assertSee('<p>Handed over in one phase.</p>', false)->assertDontSee('## ');
    }
}
