<?php

namespace App\Filament\Pages;

use App\Filament\Pages\Concerns\ChecksThenApplies;
use App\Filament\Support\Ui;
use App\Services\BulkPhotos;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Toggle;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\File;
use Illuminate\Support\HtmlString;

/** @property-read Schema $form */
class BulkPhotosPage extends Page
{
    use ChecksThenApplies;

    protected static ?string $title = 'رفع صور بالجملة';

    protected static string|\UnitEnum|null $navigationGroup = 'إدخال بالجملة';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static ?int $navigationSort = 2;

    protected static ?string $slug = 'bulk-photos';

    public function form(Schema $schema): Schema
    {
        $reset = fn () => $this->plan = null;

        return $schema->statePath('data')->components([
            FileUpload::make('files')->label('الصور أو ملفات ZIP')->multiple()->required()->storeFiles(false)->maxFiles(200)->maxSize($max = Ui::uploadLimit(204800))->live()->afterStateUpdated($reset)
                ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp', 'application/zip', 'application/x-zip-compressed'])
                ->helperText(new HtmlString('أكبر ملف '.Ui::megabytes($max).'، والأكبر من كدا قسّمه على كذا ZIP. اسم الصورة بيحدد مكانها: <code dir="ltr">project-slug__01__render.jpg</code> أو <code dir="ltr">project-slug__02__executed__cover.jpg</code>. لو الأسماء مختلفة، استخدم ملف الـCSV. ولو نفس الاسم متكرر جوه الـZIP، اكتب معاه اسم الفولدر: <code dir="ltr">villa/1.jpg</code>.')),
            FileUpload::make('map')->label('ملف CSV بأماكن الصور (اختياري)')->storeFiles(false)->maxSize(2048)->acceptedFileTypes(['text/csv', 'text/plain', 'application/vnd.ms-excel'])->live()->afterStateUpdated($reset),
            Toggle::make('override')->label('اقبل الصور الأقل من مقاس الجودة')->helperText('القبول بيتسجل باسمك على كل صورة.')->live()->afterStateUpdated($reset),
        ]);
    }

    protected function work(array $data, bool $apply): array
    {
        $photos = app(BulkPhotos::class);
        $dir = storage_path('app/private/bulk/'.bin2hex(random_bytes(8)));
        try {
            $uploads = [];
            foreach ($data['files'] as $file) {
                $uploads[] = ['name' => $file->getClientOriginalName(), 'path' => $file->getRealPath()];
            }
            $files = $photos->expand($uploads, $dir);
            $plan = $photos->plan($files, $photos->mapping(($data['map'] ?? null)?->getRealPath()), (bool) $data['override']);
            if ($apply) {
                $plan = $photos->apply($plan, implode(', ', array_column($uploads, 'name')), (bool) $data['override']);
            }

            return array_map(fn ($r) => [
                'name' => $r['file'], 'target' => trim($r['project'].' '.($r['kind'] ? '('.__("admin.kind.{$r['kind']}").')' : '')), 'action' => $r['action'],
                'notes' => array_filter([$r['reason'], ...($r['action'] === 'create' ? array_map(fn ($w) => __("admin.quality.{$w}"), $r['warnings']) : [])]),
            ], $plan);
        } finally {
            File::deleteDirectory($dir);
        }
    }

    protected function getHeaderActions(): array
    {
        return [Action::make('map')->label('نموذج CSV')->icon(Heroicon::OutlinedArrowDownTray)->color('gray')->url(route('filament.admin.export.photo-map'))];
    }
}
