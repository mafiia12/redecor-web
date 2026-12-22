<?php

namespace App\Filament\Pages;

use App\Filament\Pages\Concerns\ChecksThenApplies;
use App\Services\ProjectImporter;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use RuntimeException;

/** @property-read Schema $form */
class ImportProjects extends Page
{
    use ChecksThenApplies;

    protected static ?string $title = 'استيراد مشاريع من Excel';

    protected static string|\UnitEnum|null $navigationGroup = 'إدخال بالجملة';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedTableCells;

    protected static ?int $navigationSort = 1;

    protected static ?string $slug = 'import-projects';

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            FileUpload::make('file')->label('الملف')->required()->storeFiles(false)->maxSize(10240)->helperText('xlsx أو csv (UTF-8) أو json. المشاريع الجديدة بتدخل مسودات، والاستيراد عمره ما بينشر.')->live()->afterStateUpdated(fn () => $this->plan = null)
                ->rule(fn () => fn ($attribute, $value, $fail) => $value instanceof TemporaryUploadedFile && ! in_array(strtolower($value->getClientOriginalExtension()), ['xlsx', 'csv', 'json'], true) ? $fail('الملف لازم يكون xlsx أو csv أو json.') : null),
            Toggle::make('update')->label('حدّث المشاريع الموجودة')->helperText('الخانات المكتوبة بس هي اللي بتتغير، والفاضية بتتساب زي ما هي.')->live()->afterStateUpdated(fn () => $this->plan = null),
        ]);
    }

    protected function work(array $data, bool $apply): array
    {
        $importer = app(ProjectImporter::class);
        /** @var TemporaryUploadedFile $file */
        $file = $data['file'];
        $rows = $importer->read($file->getRealPath(), $file->getClientOriginalName());
        if ($rows === []) {
            throw new RuntimeException('الملف فاضي. نزّل النموذج واملا الصفوف تحت العناوين.');
        }
        $plan = $apply ? $importer->apply($rows, (bool) $data['update'], $file->getClientOriginalName())['plan'] : $importer->plan($rows, (bool) $data['update']);

        return array_map(fn ($r) => ['name' => 'صف '.$r['row'], 'target' => $r['title'] ?: $r['slug'], 'action' => $r['action'], 'notes' => [...$r['errors'], ...$r['notes']]], $plan);
    }

    protected function getHeaderActions(): array
    {
        return [Action::make('template')->label('تنزيل النموذج')->icon(Heroicon::OutlinedArrowDownTray)->color('gray')->url(route('filament.admin.export.template'))];
    }
}
