<?php

namespace Tests;

use App\Models\Approval;
use App\Models\Category;
use App\Models\Client;
use App\Models\Image;
use App\Models\Project;
use App\Models\User;
use App\Services\ImageStore;
use Illuminate\Http\UploadedFile;

trait MakesContent
{
    protected const PASSWORD = 'Granite-lamp-4471';

    protected function user(string $role = 'admin', array $more = []): User
    {
        static $n = 0;

        return User::create($more + ['name' => ucfirst($role), 'email' => $role.(++$n).'@example.test', 'password' => self::PASSWORD, 'role' => $role, 'is_active' => true]);
    }

    /** Signs someone in with a fresh session, as a new browser would. */
    protected function as(User $user): static
    {
        $this->flushSession();

        return $this->actingAs($user);
    }

    /** A real JPEG on disk. Each colour gives a different file. */
    protected function jpeg(int $w = 1700, int $h = 1100, int $tone = 120): string
    {
        $path = tempnam(sys_get_temp_dir(), 'rd').'.jpg';
        $gd = imagecreatetruecolor($w, $h);
        imagefill($gd, 0, 0, imagecolorallocate($gd, $tone, 90, 60));
        imagefilledrectangle($gd, 0, 0, 1 + $tone, 20, imagecolorallocate($gd, 255, 255, 255));
        imagejpeg($gd, $path, 60);

        return $path;
    }

    protected function upload(string $path, string $name): UploadedFile
    {
        return new UploadedFile($path, $name, null, null, true);
    }

    /** The same file in the form Livewire's test client needs. */
    protected function drop(string $path, string $name): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, file_get_contents($path));
    }

    protected function image(int $tone = 120, int $w = 500, int $h = 340): Image
    {
        return app(ImageStore::class)->fromPath($this->jpeg($w, $h, $tone), "photo-{$tone}.jpg");
    }

    protected function project(string $title = 'Nile View', array $more = [], int $photos = 2): Project
    {
        static $tone = 0;
        $project = Project::create($more + [
            'title_en' => $title, 'title_ar' => 'مشروع '.$title, 'country' => 'eg', 'type' => 'hospitality', 'tagline_en' => 'A room by the river', 'tagline_ar' => 'قاعة على النهر',
        ]);
        $project->categories()->attach(Category::where('slug', 'hospitality')->value('id'));
        for ($i = 0; $i < $photos; $i++) {
            $project->photos()->create([
                'image_id' => $this->image(++$tone % 250)->id, 'kind' => $i % 2 ? 'executed' : 'render', 'is_cover' => $i === 0, 'sort_order' => $i, 'alt_en' => "Photo {$i}", 'alt_ar' => "صورة {$i}",
            ]);
        }

        return $project->fresh(['photos.image']);
    }

    protected function live(Project|Client $item): Project|Client
    {
        Approval::record($item, $item::REQUIRED_APPROVAL, 'approved', ['approved_by_name' => 'Owner', 'approval_date' => today()]);
        $item->fresh()->update(['published' => true]);

        return $item instanceof Project ? $item->fresh(['photos.image']) : $item->fresh();
    }

    protected function client(string $name = 'Harbour Bank'): Client
    {
        return Client::create(['name' => $name, 'name_ar' => 'بنك الميناء', 'logo_image_id' => $this->image(200, 300, 200)->id])->fresh();
    }

    protected function enquiryData(array $more = []): array
    {
        return $more + ['name' => 'Mona Adel', 'phone' => '+20 100 000 0000', 'country' => 'eg', 'service' => 'fit-out', 'contact_method' => 'phone', 'consent' => '1', 'message' => 'A 200 m2 office', 'started_at' => now()->subMinute()->getTimestampMs()];
    }
}
