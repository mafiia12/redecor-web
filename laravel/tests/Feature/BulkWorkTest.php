<?php

namespace Tests\Feature;

use App\Filament\Pages\BulkPhotosPage;
use App\Filament\Pages\ImportProjects;
use App\Models\ImportLog;
use App\Models\Project;
use App\Services\Backup;
use App\Services\BulkPhotos;
use App\Services\ProjectImporter;
use Filament\Actions\Testing\TestAction;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\After;
use Tests\TestCase;
use ZipArchive;

class BulkWorkTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs($this->user('editor'));
        // Imports make a database backup first. Tests keep theirs out of the real folder.
        $this->app->useStoragePath(sys_get_temp_dir().'/rd-bulk-'.getmypid());
    }

    #[After]
    protected function clean(): void
    {
        File::deleteDirectory(sys_get_temp_dir().'/rd-bulk-'.getmypid());
    }

    /** Kept until the test ends: the file disappears with the object. */
    private array $files = [];

    private function csv(string $body, string $name = 'projects.csv'): UploadedFile
    {
        return $this->files[] = UploadedFile::fake()->createWithContent($name, $body);
    }

    public function test_a_sheet_is_checked_first_and_then_creates_drafts_only(): void
    {
        $file = $this->csv("title_en,title_ar,country,type,published,year\nBlue Hall,القاعة الزرقا,eg,office,yes,2024\nBroken Row,,zz,office,,\n");
        $page = Livewire::test(ImportProjects::class)->fillForm(['file' => $file, 'update' => false])->call('check');
        $this->assertSame(['create', 'error'], array_column($page->get('plan'), 'action'));
        $this->assertSame(0, Project::count());

        $page->callAction(TestAction::make('apply')->schemaComponent('steps', 'content'));
        $p = Project::sole();
        $this->assertSame(['blue-hall', 'القاعة الزرقا', false, 'none', 2024], [$p->slug, $p->title_ar, $p->published, $p->permission(), $p->year]);
        $this->assertSame(['administrative'], $p->categories->pluck('slug')->all());
        $log = ImportLog::where('kind', 'projects')->sole();
        $this->assertSame([1, 1], [$log->created, $log->errors]);
        $this->assertNotNull(Backup::find($log->backup_file));
    }

    public function test_an_update_changes_filled_cells_only_and_keeps_the_page_live(): void
    {
        $p = $this->live($this->project('Blue Hall', ['year' => 2020]));
        $rows = app(ProjectImporter::class)->read($this->csv("slug,title_en,tagline_en,year\nblue-hall,,New line,\n")->getRealPath(), 'a.csv');
        $this->assertSame('skip', app(ProjectImporter::class)->plan($rows, false)[0]['action']);
        app(ProjectImporter::class)->apply($rows, true, 'a.csv');
        $p->refresh();
        $this->assertSame(['New line', 2020, 'Blue Hall', true], [$p->tagline_en, $p->year, $p->title_en, $p->published]);
    }

    public function test_the_template_reads_back_as_an_empty_import_and_json_works(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'rd').'.xlsx';
        app(ProjectImporter::class)->template($path);
        $this->assertSame([], app(ProjectImporter::class)->read($path, 't.xlsx'));

        $json = $this->csv(json_encode(['projects' => [['title_en' => 'Json Villa', 'country' => 'qa', 'type' => 'residential']]]), 'p.json');
        $rows = app(ProjectImporter::class)->read($json->getRealPath(), 'p.json');
        $this->assertSame('create', app(ProjectImporter::class)->plan($rows)[0]['action']);
    }

    public function test_a_file_that_is_not_a_table_gets_a_clear_answer(): void
    {
        Livewire::test(ImportProjects::class)->fillForm(['file' => $this->csv("\xFF\xFE\x00bad", 'x.csv')])->call('check')->assertNotified()->assertSet('plan', null);
        Livewire::test(ImportProjects::class)->fillForm(['file' => $this->csv('MZ', 'x.exe')])->call('check')->assertHasFormErrors(['file']);
    }

    public function test_photos_find_their_project_by_name_inside_a_zip(): void
    {
        $project = $this->project('Blue Hall', photos: 0);
        $zip = new ZipArchive;
        $path = tempnam(sys_get_temp_dir(), 'rd').'.zip';
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFile($this->jpeg(1700, 1000, 10), 'photos/blue-hall__02__executed.jpg');
        $zip->addFile($this->jpeg(2500, 1500, 60), 'photos/blue-hall__01__render__cover.jpg');
        $zip->addFile($this->jpeg(1700, 1000, 90), 'IMG_1.jpg');
        $zip->addFile($this->jpeg(900, 600, 130), 'blue-hall__03__executed.jpg');
        $zip->addFile($this->jpeg(1700, 1000, 160), 'other__01__render.jpg');
        $zip->addFromString('../../x.php', '<?php');
        $zip->close();

        $page = Livewire::test(BulkPhotosPage::class)->fillForm(['files' => [$this->drop($path, 'all.zip')], 'override' => false])->call('check')->assertHasNoFormErrors();
        $this->assertSame(['create' => 2, 'reject' => 3], array_count_values(array_column($page->get('plan'), 'action')));
        $this->assertSame(0, $project->photos()->count());
        $page->callAction(TestAction::make('apply')->schemaComponent('steps', 'content'));
        $this->assertSame([['render', 1], ['executed', 0]], $project->photos()->get()->map(fn ($p) => [$p->kind, (int) $p->is_cover])->all());

        Livewire::test(BulkPhotosPage::class)->fillForm(['files' => [$this->drop($path, 'all.zip')], 'override' => false])->call('check');
        $this->assertSame(2, $project->photos()->count(), 'sending the same ZIP again adds nothing');
    }

    public function test_a_csv_can_say_where_each_photo_goes(): void
    {
        $this->project('Blue Hall', photos: 0);
        $map = app(BulkPhotos::class)->mapping($this->csv("filename,project_slug,order,kind,is_cover,alt_en,alt_ar\nIMG_1.jpg,blue-hall,4,executed,yes,Hall,القاعة\n")->getRealPath());
        $plan = app(BulkPhotos::class)->plan([['name' => 'img_1.JPG', 'path' => $this->jpeg(2500, 1500)]], $map);
        $this->assertSame(['create', 4, true, 'القاعة'], [$plan[0]['action'], $plan[0]['order'], $plan[0]['cover'], $plan[0]['alt_ar']]);
    }

    /** @param array<string, string> $entries name inside the ZIP => path */
    private function zip(array $entries): string
    {
        $zip = new ZipArchive;
        $path = tempnam(sys_get_temp_dir(), 'rd').'.zip';
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        foreach ($entries as $name => $file) {
            $zip->addFile($file, $name);
        }
        $zip->close();

        return $path;
    }

    public function test_photos_with_the_same_name_in_different_folders_are_all_kept(): void
    {
        $blue = $this->project('Blue Hall', photos: 0);
        $red = $this->project('Red Hall', photos: 0);
        $zip = $this->zip(['blue/1.jpg' => $this->jpeg(1700, 1000, 11), 'red/1.jpg' => $this->jpeg(1700, 1000, 61), 'red/2.jpg' => $this->jpeg(1700, 1000, 99)]);
        $map = $this->csv("filename,project_slug,order,kind\nblue/1.jpg,blue-hall,1,render\nred\\1.jpg,red-hall,1,render\n2.jpg,red-hall,2,executed\n", 'map.csv');

        $page = Livewire::test(BulkPhotosPage::class)->fillForm(['files' => [$this->drop($zip, 'all.zip')], 'map' => $map, 'override' => false])->call('check')->assertHasNoFormErrors();
        $this->assertSame(['blue/1.jpg', 'red/1.jpg', 'red/2.jpg'], array_column($page->get('plan'), 'name'));
        $this->assertSame(['create' => 3], array_count_values(array_column($page->get('plan'), 'action')));
        $page->callAction(TestAction::make('apply')->schemaComponent('steps', 'content'));
        $this->assertSame([1, 2], [$blue->photos()->count(), $red->photos()->count()]);
    }

    public function test_a_name_in_the_csv_that_fits_two_photos_is_not_guessed(): void
    {
        $this->project('Blue Hall', photos: 0);
        $files = [['name' => 'a/1.jpg', 'path' => $this->jpeg(1700, 1000, 12)], ['name' => 'b/1.jpg', 'path' => $this->jpeg(1700, 1000, 62)]];
        $map = app(BulkPhotos::class)->mapping($this->csv("filename,project_slug,order,kind\n1.jpg,blue-hall,1,render\n")->getRealPath());
        $plan = app(BulkPhotos::class)->plan($files, $map);
        $this->assertSame(['reject', 'reject'], array_column($plan, 'action'));
        $this->assertSame(__('admin.bulk.two_fit', ['name' => '1.jpg']), $plan[0]['reason']);
        $this->assertNotSame('admin.bulk.two_fit', $plan[0]['reason']);
    }

    public function test_a_description_that_is_too_long_is_reported_in_the_check(): void
    {
        $this->project('Blue Hall', photos: 0);
        $map = app(BulkPhotos::class)->mapping($this->csv('filename,project_slug,order,kind,alt_en'."\n1.jpg,blue-hall,1,render,".str_repeat('a', 400)."\n")->getRealPath());
        $plan = app(BulkPhotos::class)->plan([['name' => '1.jpg', 'path' => $this->jpeg(1700, 1000, 13)]], $map);
        $this->assertSame('reject', $plan[0]['action']);
        $this->assertStringContainsString('300', $plan[0]['reason']);
    }

    public function test_a_json_file_with_lists_inside_the_cells_gets_a_clear_answer(): void
    {
        $file = $this->csv(json_encode([['title_en' => ['a', 'b'], 'type' => 'office', 'country' => 'eg'], 'x', ['title_en' => 'Fine', 'type' => 'office', 'country' => ['eg']]]), 'projects.json');
        $page = Livewire::test(ImportProjects::class)->fillForm(['file' => $file])->call('check');
        $this->assertNotContains('create', array_column($page->get('plan') ?? [], 'action'));
        $this->assertSame(0, Project::count());
    }

    public function test_a_photo_map_saved_by_excel_with_semicolons_is_read(): void
    {
        $map = app(BulkPhotos::class)->mapping($this->csv("filename;project_slug;order;kind;alt_en\n1.jpg;blue-hall;3;render;\"Hall, seen from the door\"\n")->getRealPath());
        $this->assertSame(['blue-hall', '3', 'Hall, seen from the door'], [$map['1.jpg']['project_slug'], $map['1.jpg']['order'], $map['1.jpg']['alt_en']]);
    }
}
