<?php

namespace Tests\Feature;

use App\Filament\Resources\Users\Pages\ManageUsers;
use App\Filament\Support\Ui;
use App\Models\AuditLog;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Auth\Pages\Login;
use Livewire\Livewire;
use Tests\TestCase;

class PanelAccessTest extends TestCase
{
    /** What each role may open, taken from the rules of the previous version. */
    private const RULES = [
        '/admin' => ['admin', 'editor', 'viewer'],
        '/admin/projects' => ['admin', 'editor', 'viewer'],
        '/admin/projects/create' => ['admin', 'editor'],
        '/admin/clients' => ['admin', 'editor', 'viewer'],
        '/admin/clients/create' => ['admin', 'editor'],
        '/admin/categories' => ['admin', 'editor', 'viewer'],
        '/admin/services' => ['admin', 'editor', 'viewer'],
        '/admin/services/create' => ['admin', 'editor'],
        '/admin/site-images' => ['admin', 'editor', 'viewer'],
        '/admin/testimonials' => ['admin', 'editor', 'viewer'],
        '/admin/team-members' => ['admin', 'editor', 'viewer'],
        '/admin/documents' => ['admin', 'editor', 'viewer'],
        '/admin/preview-links' => ['admin', 'editor', 'viewer'],
        '/admin/approvals' => ['admin', 'editor', 'viewer'],
        '/admin/import-logs' => ['admin', 'editor', 'viewer'],
        '/admin/readiness' => ['admin', 'editor', 'viewer'],
        '/admin/analytics' => ['admin', 'editor', 'viewer'],
        '/admin/texts' => ['admin', 'editor', 'viewer'],
        '/admin/import-projects' => ['admin', 'editor'],
        '/admin/bulk-photos' => ['admin', 'editor'],
        '/admin/enquiries' => ['admin'],
        '/admin/offices' => ['admin'],
        '/admin/redirects' => ['admin'],
        '/admin/settings' => ['admin'],
        '/admin/users' => ['admin'],
        '/admin/audit-logs' => ['admin'],
        '/admin/backups' => ['admin'],
        '/admin/export/enquiries.csv' => ['admin'],
        '/admin/export/readiness.xlsx' => ['admin', 'editor', 'viewer'],
        '/admin/export/template.xlsx' => ['admin', 'editor', 'viewer'],
    ];

    public function test_each_role_opens_only_its_own_screens(): void
    {
        foreach (User::ROLES as $role) {
            $user = $this->user($role);
            foreach (self::RULES as $path => $allowed) {
                $status = $this->as($user)->get($path)->baseResponse->getStatusCode();
                $this->assertSame(in_array($role, $allowed, true) ? 200 : 403, $status, "{$role} on {$path}");
            }
        }
    }

    public function test_visitors_and_disabled_accounts_cannot_open_the_panel(): void
    {
        foreach (array_keys(self::RULES) as $path) {
            $this->get($path)->assertRedirect('/admin/login');
        }
        $this->as($this->user('admin', ['is_active' => false]))->get('/admin')->assertForbidden();
    }

    public function test_sign_in_works_is_logged_and_is_limited(): void
    {
        $user = $this->user('editor');
        foreach (range(1, 5) as $i) {
            Livewire::test(Login::class)->fillForm(['email' => $user->email, 'password' => 'wrong-password'])->call('authenticate')->assertHasFormErrors(['email']);
        }
        $this->assertSame(5, AuditLog::where('action', 'login-failed')->count());
        Livewire::test(Login::class)->fillForm(['email' => $user->email, 'password' => self::PASSWORD])->call('authenticate')->assertNotified();
        $this->assertGuest();

        $this->travel(2)->minutes();
        Livewire::test(Login::class)->fillForm(['email' => $user->email, 'password' => self::PASSWORD])->call('authenticate')->assertHasNoFormErrors();
        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->fresh()->last_login_at);
    }

    public function test_weak_passwords_are_refused_and_a_new_user_can_be_added(): void
    {
        $this->as($this->user());
        $new = ['name' => 'Salma', 'email' => 'Salma@Example.test', 'role' => 'editor', 'is_active' => true];
        foreach (['short-1', 'onlylettershere', '123456789012', 'password-1234', 'salma-12345678'] as $weak) {
            Livewire::test(ManageUsers::class)->callAction('create', $new + ['password' => $weak])->assertHasActionErrors(['password']);
        }
        Livewire::test(ManageUsers::class)->callAction('create', $new + ['password' => self::PASSWORD])->assertHasNoActionErrors();
        $made = User::where('email', 'salma@example.test')->sole();
        $this->assertTrue(password_verify(self::PASSWORD, $made->password));
        $this->assertStringNotContainsString(self::PASSWORD, AuditLog::all()->toJson());
    }

    public function test_an_administrator_cannot_lock_themselves_out(): void
    {
        $me = $this->user();
        $this->as($me);
        Livewire::test(ManageUsers::class)->callAction(TestAction::make('edit')->table($me), ['name' => 'Me', 'role' => 'viewer', 'is_active' => false]);
        $this->assertSame(['admin', true], [$me->fresh()->role, $me->fresh()->is_active]);
        $this->assertFalse($me->can('delete', $me));
    }

    public function test_changing_a_password_or_role_ends_the_open_sessions(): void
    {
        $user = $this->user('editor');
        $row = fn () => ['id' => bin2hex(random_bytes(8)), 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()];
        \DB::table('sessions')->insert($row());
        $user->update(['role' => 'viewer']);
        $this->assertSame(0, \DB::table('sessions')->where('user_id', $user->id)->count());
        \DB::table('sessions')->insert($row());
        $user->update(['password' => 'Another-lamp-5582']);
        $this->assertSame(0, \DB::table('sessions')->where('user_id', $user->id)->count());
    }

    public function test_a_viewer_is_not_given_links_that_are_refused(): void
    {
        $project = $this->project('Nile Hall');
        $link = "/admin/projects/{$project->id}/edit";
        $this->as($this->user('viewer'))->get('/admin/readiness')->assertOk()->assertSee('Nile Hall')->assertDontSee($link);
        $this->get($link)->assertForbidden();
        $this->as($this->user('editor'))->get('/admin/readiness')->assertOk()->assertSee($link);
    }

    public function test_the_upload_boxes_promise_only_what_the_server_accepts(): void
    {
        $this->assertSame(204800, Ui::uploadLimit(204800, '1G', '1G'));
        $this->assertSame(204800, Ui::uploadLimit(204800, '0', '0'), 'zero means no limit');
        $this->assertSame(32768, Ui::uploadLimit(61440, '32M', '40M'));
        $this->assertLessThan(8192, Ui::uploadLimit(61440, '32M', '8M'));
        $this->assertGreaterThan(8000, Ui::uploadLimit(61440, '32M', '8M'));
        $this->assertSame('32MB', Ui::megabytes(32768));

        $ini = parse_ini_file(public_path('.user.ini'));
        $most = max(config('redecor.image.max_upload_kb'), config('redecor.document_max_kb'));
        $this->assertSame($most, Ui::uploadLimit($most, $ini['upload_max_filesize'], $ini['post_max_size']), 'the file we ship allows every single upload');
    }

    public function test_the_panel_loads_its_style_again_after_an_update(): void
    {
        $this->get('/admin/login')->assertOk()->assertSee('css/panel.css?v='.substr(md5_file(public_path('css/panel.css')), 0, 8), false);
    }
}
