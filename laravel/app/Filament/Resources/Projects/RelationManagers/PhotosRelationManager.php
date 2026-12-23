<?php

namespace App\Filament\Resources\Projects\RelationManagers;

use App\Filament\Support\Ui;
use App\Models\AuditLog;
use App\Models\ProjectImage;
use App\Services\ImageStore;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Forms\Components\ViewField;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use RuntimeException;
use Throwable;

class PhotosRelationManager extends RelationManager
{
    protected static string $relationship = 'photos';

    protected static ?string $title = 'الصور';

    private static function kinds(): ToggleButtons
    {
        return ToggleButtons::make('kind')->label('نوع الصورة')->options(['render' => __('admin.kind.render'), 'executed' => __('admin.kind.executed')])->inline()->required()
            ->helperText('كل صورة لازم تتحدد. الزائر بيشوف التصميم والتنفيذ في قسمين منفصلين.');
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            self::kinds()->columnSpanFull(),
            ViewField::make('focal')->label('نقطة التركيز')->view('filament.focal-point')->dehydrated(false)->columnSpanFull()->helperText('دوس على أهم مكان في الصورة. لما الصورة تتقص على شاشة أصغر، المكان ده بيفضل ظاهر.'),
            Hidden::make('focal_x'), Hidden::make('focal_y'),
            Ui::pair('alt', 'وصف الصورة (لجوجل وللمكفوفين)', 300),
            Ui::pair('caption', 'تعليق يظهر مع الصورة', 300),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table->reorderable('sort_order')->defaultSort('sort_order')->paginated([50, 100])->modifyQueryUsing(fn ($query) => $query->with('image'))
            ->emptyStateHeading('لا توجد صور')->emptyStateDescription('ضيف صور التصميم والتنفيذ من الزرار اللي فوق.')
            ->columns([
                Ui::thumb(fn (ProjectImage $r) => $r->image, 132, 88),
                TextColumn::make('kind')->label('النوع')->badge()->formatStateUsing(fn ($state) => __("admin.kind.{$state}"))->color(fn ($state) => $state === 'render' ? 'info' : 'success'),
                IconColumn::make('is_cover')->label('الغلاف')->boolean()->alignCenter(),
                TextColumn::make('alt_ar')->label('الوصف')->description(fn (ProjectImage $r) => $r->alt_en)->wrap()->placeholder('ناقص'),
                TextColumn::make('size')->label('المقاس')->state(fn (ProjectImage $r) => $r->image->width.' × '.$r->image->height)
                    ->description(fn (ProjectImage $r) => $r->quality_warnings ? implode('، ', array_map(fn ($c) => __("admin.quality.{$c}"), explode(',', $r->quality_warnings))) : null),
            ])
            ->headerActions([
                Action::make('add')->label('إضافة صور')->icon(Heroicon::OutlinedPhoto)->visible(fn () => auth()->user()->canEdit())
                    ->schema([
                        FileUpload::make('files')->label('الصور')->multiple()->required()->storeFiles(false)->maxFiles(30)->image()->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])->maxSize(Ui::uploadLimit(config('redecor.image.max_upload_kb')))->reorderable()->panelLayout('grid'),
                        self::kinds(),
                        Ui::pair('alt', 'وصف الصور', 300),
                        Toggle::make('override')->label('اقبل الصور الأقل من مقاس الجودة')->helperText('المطلوب: عرض 1600 بكسل للصور و2400 للغلاف. القبول بيتسجل باسمك.'),
                    ])
                    ->action(fn (array $data) => $this->addPhotos($data)),
            ])
            ->recordActions([
                Action::make('cover')->label('خليها الغلاف')->icon(Heroicon::OutlinedStar)->iconButton()->tooltip('خليها الغلاف')->authorize('update')->hidden(fn (ProjectImage $r) => $r->is_cover)
                    ->action(function (ProjectImage $record) {
                        $record->project->photos()->update(['is_cover' => false]);
                        $record->update(['is_cover' => true]);
                    }),
                EditAction::make()->modalWidth('3xl'),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('render')->label('علّمها تصميم')->authorize(fn () => auth()->user()->canEdit())->action(fn (Collection $records) => $records->each->update(['kind' => 'render']))->deselectRecordsAfterCompletion(),
                    BulkAction::make('executed')->label('علّمها تنفيذ')->authorize(fn () => auth()->user()->canEdit())->action(fn (Collection $records) => $records->each->update(['kind' => 'executed']))->deselectRecordsAfterCompletion(),
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    private function addPhotos(array $data): void
    {
        $project = $this->getOwnerRecord();
        $store = app(ImageStore::class);
        $order = (int) $project->photos()->max('sort_order');
        $added = 0;
        $refused = [];
        foreach ($data['files'] as $file) {
            /** @var TemporaryUploadedFile $file */
            $name = $file->getClientOriginalName();
            try {
                $cover = ! $project->photos()->exists();
                [$w, $h] = getimagesize($file->getRealPath()) ?: [0, 0];
                $warnings = $w ? $store->qualityWarnings($w, $h, $cover) : [];
                if ($warnings && ! $data['override']) {
                    $refused[] = $name.': '.implode('، ', array_map(fn ($c) => __("admin.quality.{$c}"), $warnings));

                    continue;
                }
                $image = $store->fromUpload($file);
                if ($project->photos()->where('image_id', $image->id)->exists()) {
                    $refused[] = $name.': '.__('admin.bulk.already');

                    continue;
                }
                $project->photos()->create([
                    'image_id' => $image->id, 'kind' => $data['kind'], 'is_cover' => $cover, 'sort_order' => $order += 10,
                    'alt_ar' => $data['alt_ar'], 'alt_en' => $data['alt_en'], 'quality_warnings' => $warnings ? implode(',', $warnings) : null,
                    'quality_override_by' => $warnings ? auth()->user()->email : null, 'quality_override_at' => $warnings ? now() : null,
                ]);
                $added++;
            } catch (Throwable $e) {
                report($e);
                $refused[] = $name.': '.($e::class === RuntimeException::class ? $e->getMessage() : __('admin.image_broken'));
            }
        }
        if ($added) {
            AuditLog::record('photos-added', 'ProjectImage', ['project_id' => $project->id, 'added' => $added]);
        }
        Notification::make()->title("اتضاف {$added} صورة")->body(implode("\n", $refused) ?: null)->status($refused ? 'warning' : 'success')->persistent()->send();
    }
}
