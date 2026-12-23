<?php

namespace Tests\browser;

use App\Models\Approval;
use App\Models\Category;
use App\Models\Client;
use App\Models\Project;
use App\Models\Service;
use App\Models\User;
use App\Services\ImageStore;
use Database\Seeders\BaseContentSeeder;
use Illuminate\Database\Seeder as BaseSeeder;
use RuntimeException;

/** Drawn photos and made-up names for the browser test. It refuses any database but its own. */
class Seeder extends BaseSeeder
{
    public function run(): void
    {
        if (config('database.connections.mysql.database') !== 'redecor_browser_test') {
            throw new RuntimeException('Only for the database redecor_browser_test.');
        }
        $this->call(BaseContentSeeder::class);
        foreach (['admin', 'editor', 'viewer'] as $role) {
            User::create(['name' => $role, 'email' => "{$role}@example.test", 'password' => env('BROWSER_TEST_PASSWORD'), 'role' => $role, 'is_active' => true]);
        }
        $approve = fn ($item, string $type) => Approval::record($item, $type, 'approved', ['approved_by_name' => 'Test owner', 'approval_date' => today()]);
        foreach (Category::orderBy('sort_order')->get() as $c => $category) {
            foreach (range(1, 2) as $n) {
                $p = Project::create([
                    'title_en' => "Sample {$category->name_en} {$n}", 'title_ar' => "نموذج {$category->name_ar} {$n}", 'country' => 'eg', 'type' => ['retail', 'residential', 'office', 'hospitality'][$c] ?? 'office',
                    'city_en' => 'Giza', 'city_ar' => 'الجيزة', 'tagline_en' => 'A sample line for the test.', 'tagline_ar' => 'سطر تجريبي للاختبار.', 'story_en' => 'Sample story.', 'story_ar' => 'قصة تجريبية.', 'featured' => true, 'sort_order' => $c * 10 + $n,
                ]);
                $p->categories()->attach($category);
                $p->services()->attach(Service::pluck('id'));
                foreach (range(0, 3) as $i) {
                    [$w, $h] = $i === 2 ? [1200, 1600] : [1800, 1200];
                    $image = app(ImageStore::class)->fromPath($this->draw($w, $h, $c * 40 + $n * 15 + $i * 5), "sample-{$c}{$n}{$i}.jpg");
                    $p->photos()->create(['image_id' => $image->id, 'kind' => $i < 2 ? 'render' : 'executed', 'is_cover' => $i === 0, 'sort_order' => $i, 'alt_en' => "Sample photo {$i}", 'alt_ar' => "صورة تجريبية {$i}"]);
                }
                $approve($p, 'client_permission_to_publish');
                $p->fresh()->update(['published' => true]);
            }
        }
        foreach (range(1, 6) as $n) {
            $client = Client::create(['name' => "Client {$n}", 'name_ar' => "عميل {$n}", 'logo_image_id' => app(ImageStore::class)->fromPath($this->draw(400, 200, 150 + $n * 9), "logo-{$n}.jpg")->id, 'sort_order' => $n]);
            if ($n < 6) {
                $approve($client, 'logo_usage_permission');
                $client->fresh()->update(['published' => true]);
            }
        }
        Project::create(['title_en' => 'Hidden draft', 'title_ar' => 'مسودة مخفية', 'slug' => 'hidden-draft', 'country' => 'eg', 'type' => 'office']);
    }

    private function draw(int $w, int $h, int $tone): string
    {
        $gd = imagecreatetruecolor($w, $h);
        imagefill($gd, 0, 0, imagecolorallocate($gd, $tone % 200 + 30, 130, 110));
        imagefilledellipse($gd, intdiv($w, 2), $h, $h, $h, imagecolorallocate($gd, 220, 210, 190));
        imagejpeg($gd, $file = tempnam(sys_get_temp_dir(), 'rd'), 80);

        return $file;
    }
}
