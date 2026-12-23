<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Project;
use App\Models\User;
use App\Services\ContentPack;
use App\Services\Release;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** What the site does for the cPanel installer and for the address it is served from. */
class HostingTest extends TestCase
{
    public function test_http_and_the_other_spelling_of_the_domain_lead_to_one_address(): void
    {
        config(['app.url' => 'https://www.redecor.test']);

        $this->get('http://redecor.test/ar/projects?page=2')->assertStatus(301)->assertRedirect('https://www.redecor.test/ar/projects?page=2');
        $this->get('http://www.redecor.test/')->assertStatus(301)->assertRedirect('https://www.redecor.test/');
        $this->get('https://www.redecor.test/')->assertOk();
    }

    public function test_a_trial_subdomain_and_the_certificate_folder_are_left_alone(): void
    {
        config(['app.url' => 'https://www.redecor.test']);

        $this->get('https://new.redecor.test/')->assertOk();
        $this->get('http://www.redecor.test/.well-known/acme-challenge/x')->assertNotFound();
        $this->post('http://redecor.test/api/hit', ['name' => 'x', 'lang' => 'en'])->assertHeaderMissing('Location');
    }

    public function test_a_host_without_a_certificate_yet_can_switch_the_https_redirect_off(): void
    {
        config(['app.url' => 'https://www.redecor.test', 'redecor.force_https' => false]);

        $this->get('http://www.redecor.test/')->assertOk();
    }

    public function test_only_a_proxy_on_the_private_network_may_say_the_visit_was_secure(): void
    {
        config(['app.url' => 'https://www.redecor.test']);
        $headers = ['X-Forwarded-Proto' => 'https'];

        $this->withServerVariables(['REMOTE_ADDR' => '10.1.2.3'])->get('http://www.redecor.test/', $headers)->assertOk();
        $this->withServerVariables(['REMOTE_ADDR' => '41.33.0.9'])->get('http://www.redecor.test/', $headers)->assertStatus(301);
    }

    public function test_the_content_pack_loads_in_short_steps(): void
    {
        $dir = sys_get_temp_dir().'/rd-pack-'.getmypid();
        File::ensureDirectoryExists($dir);
        File::put($dir.'/pack.json', json_encode(['clients' => [], 'site_images' => [], 'projects' => [
            ['slug' => 'step-one', 'title_en' => 'Step One', 'title_ar' => 'الأول', 'type' => 'hospitality', 'country' => 'EG', 'categories' => ['hospitality'], 'services' => [], 'photos' => [], 'client' => null],
            ['slug' => 'step-two', 'title_en' => 'Step Two', 'title_ar' => 'الثاني', 'type' => 'hospitality', 'country' => 'EG', 'categories' => ['hospitality'], 'services' => [], 'photos' => [], 'client' => null],
        ]]));

        Artisan::call('redecor:import-content', ['dir' => $dir, '--step' => 0]);
        $steps = json_decode(Artisan::output(), true)['steps'];
        for ($i = 1; $i < $steps; $i++) {
            $this->assertSame(0, Artisan::call('redecor:import-content', ['dir' => $dir, '--step' => $i]));
        }
        File::deleteDirectory($dir);

        $this->assertSame(['step-one', 'step-two'], Project::orderBy('slug')->pluck('slug')->all());
        $this->assertSame(0, Project::where('published', true)->count());
    }

    public function test_the_installer_hands_over_the_admin_password_without_writing_it_on_a_command_line(): void
    {
        putenv('TEST_ADMIN_PW=Brass-Arch-2291');
        $this->artisan('redecor:create-admin', ['email' => 'Owner@redecor.test', '--name' => 'Owner', '--password-env' => 'TEST_ADMIN_PW'])->assertSuccessful();
        putenv('TEST_ADMIN_PW=short');
        $this->artisan('redecor:create-admin', ['email' => 'second@redecor.test', '--password-env' => 'TEST_ADMIN_PW'])->assertFailed();
        putenv('TEST_ADMIN_PW');

        $user = User::where('email', 'owner@redecor.test')->sole();
        $this->assertSame('admin', $user->role);
        $this->assertTrue(Hash::check('Brass-Arch-2291', $user->password));
        $this->assertDatabaseMissing('users', ['email' => 'second@redecor.test']);
    }

    public function test_the_photo_link_is_made_again_when_it_is_missing(): void
    {
        $public = sys_get_temp_dir().'/rd-public-'.getmypid();
        File::ensureDirectoryExists($public);
        $this->app->usePublicPath($public);

        $this->assertTrue(Release::linkMedia());
        $this->assertSame(storage_path('app/public'), readlink($public.'/media'));

        unlink($public.'/media');
        File::deleteDirectory($public);
    }

    public function test_a_proxy_cannot_change_the_name_of_the_site(): void
    {
        config(['app.url' => 'https://www.redecor.test']);
        $this->withServerVariables(['REMOTE_ADDR' => '10.1.2.3'])
            ->get('http://www.redecor.test/', ['X-Forwarded-Proto' => 'https', 'X-Forwarded-Host' => 'evil.test'])
            ->assertOk()->assertDontSee('evil.test');
    }

    public function test_the_indexed_address_may_be_typed_as_a_link(): void
    {
        foreach (['https://www.redecorgroup.com/', 'WWW.redecorgroup.com', ' www.redecorgroup.com/ar '] as $typed) {
            $_SERVER['PRIMARY_HOST'] = $typed;
            $host = (require config_path('redecor.php'))['primary_host'];
            unset($_SERVER['PRIMARY_HOST']);
            $this->assertSame('www.redecorgroup.com', $host);
        }
    }

    public function test_an_interrupted_content_pack_continues_where_it_stopped(): void
    {
        $dir = sys_get_temp_dir().'/rd-pack2-'.getmypid();
        $logo = fn (string $n) => ['key' => str_repeat($n, 32), 'sha256' => str_repeat($n, 64), 'width' => 480, 'height' => 300, 'widths' => [480], 'color' => '#FFFFFF', 'original_name' => "{$n}.png"];
        $file = function (string $n) use ($dir) {
            File::ensureDirectoryExists($dir.'/media/'.str_repeat($n, 32));
            File::put($dir.'/media/'.str_repeat($n, 32).'/480.webp', 'x');
        };
        $file('1');
        File::put($dir.'/pack.json', json_encode(['site_images' => [], 'projects' => [], 'clients' => [['name' => 'One', 'image' => $logo('1')], ['name' => 'Two', 'image' => $logo('2')]]]));

        rescue(fn () => (new ContentPack($dir))->runAll(), report: false);
        $file('2');
        (new ContentPack($dir))->runAll();
        $this->assertSame(['One', 'Two'], Client::orderBy('id')->pluck('name')->all());
        File::deleteDirectory($dir);
    }
}
