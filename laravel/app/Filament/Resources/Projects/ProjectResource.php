<?php

namespace App\Filament\Resources\Projects;

use App\Filament\RelationManagers\ApprovalsRelationManager;
use App\Filament\Resources\Projects\Pages\CreateProject;
use App\Filament\Resources\Projects\Pages\EditProject;
use App\Filament\Resources\Projects\Pages\ListProjects;
use App\Filament\Resources\Projects\RelationManagers\PhotosRelationManager;
use App\Filament\Support\Ui;
use App\Models\Project;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ProjectResource extends Resource
{
    protected static ?string $model = Project::class;

    protected static ?string $modelLabel = 'مشروع';

    protected static ?string $pluralModelLabel = 'المشاريع';

    protected static ?string $recordTitleAttribute = 'title_ar';

    protected static string|\UnitEnum|null $navigationGroup = 'المحتوى';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingOffice2;

    protected static ?int $navigationSort = 1;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['photos.image', 'categories']);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Tabs::make()->columnSpanFull()->persistTabInQueryString()->tabs([
                Tab::make('الأساسيات')->icon(Heroicon::OutlinedIdentification)->columns(2)->schema([
                    Ui::pair('title', 'اسم المشروع', required: true),
                    Select::make('categories')->label('القسم على الموقع')->relationship('categories', 'name_ar')->multiple()->preload()->required()->helperText('المشروع ممكن يظهر في أكتر من قسم من غير ما يتكرر.'),
                    Select::make('type')->label('نوع المشروع')->options(Ui::options('redecor.types', 'site.types'))->required(),
                    Select::make('services')->label('الخدمات')->relationship('services', 'name_ar')->multiple()->preload(),
                    Select::make('country')->label('الدولة')->options(Ui::options('redecor.countries', 'site.countries'))->required(),
                    Ui::pair('city', 'المدينة أو المكان', 100),
                    Ui::pair('scope', 'نطاق العمل', 300),
                    Select::make('client_id')->label('العميل')->relationship('client', 'name')->searchable()->preload()->helperText('الاسم بيظهر في صفحة المشروع لو العميل منشور.'),
                    TextInput::make('client_name')->label('اسم العميل كنص')->maxLength(200)->dehydrateStateUsing(fn ($state) => (string) $state)->helperText('بيُستخدم لو مفيش عميل محدد فوق.'),
                    TextInput::make('year')->label('السنة')->integer()->minValue(1990)->maxValue(now()->year + 5)->helperText('سيبها فاضية لو مش مؤكدة، ومش هتظهر.'),
                    TextInput::make('area_m2')->label('المساحة م²')->numeric()->minValue(1),
                    Select::make('stage')->label('الحالة')->options(Ui::options('redecor.stages', 'site.stages'))->helperText('بس لو مؤكدة.'),
                    TextInput::make('slug')->label('رابط المشروع')->prefix('/projects/')->maxLength(120)->alphaDash()->unique(ignoreRecord: true)->extraInputAttributes(['dir' => 'ltr'])->helperText('لو فاضي بيتعمل من الاسم الإنجليزي. تغييره بعد النشر بيكسر الروابط القديمة، فاعمل تحويل ليه.'),
                    Toggle::make('featured')->label('الأولوية لصورة رأس الرئيسية')->helperText('غلاف المشروع بيظهر فوق في الرئيسية، من غير اسمه، لو مفيش صورة متحددة ليها في "صور الموقع".'),
                    Toggle::make('is_test')->label('مشروع تجريبي (لا يظهر أبدًا)'),
                ]),
                Tab::make('القصة')->icon(Heroicon::OutlinedDocumentText)->schema([
                    Ui::pair('tagline', 'السطر التعريفي', 300),
                    Ui::pair('story', 'قصة المشروع (سطر يبدأ بـ ## بيبقى عنوان)', 6000, long: true, rows: 7),
                    Ui::pair('details', 'تفاصيل إضافية (سطر زي: المدة: 5 شهور، بيظهر في جدول البيانات)', 6000, long: true),
                    Ui::pair('summary', 'وصف قصير', 1000, long: true, rows: 3),
                    Repeater::make('highlights')->defaultItems(0)->label('ما قدّمناه')->addActionLabel('إضافة نقطة')->maxItems(8)->reorderable()->collapsible()->columns(2)
                        ->itemLabel(fn (array $state) => $state['title_ar'] ?? null)->schema([
                            TextInput::make('title_ar')->label('العنوان عربي')->maxLength(120),
                            TextInput::make('title_en')->label('Title')->maxLength(120)->required()->extraInputAttributes(['dir' => 'ltr']),
                            TextInput::make('text_ar')->label('الشرح عربي')->maxLength(300),
                            TextInput::make('text_en')->label('Text')->maxLength(300)->extraInputAttributes(['dir' => 'ltr']),
                        ]),
                ]),
                Tab::make('جوجل والمشاركة')->icon(Heroicon::OutlinedMagnifyingGlass)->schema([
                    Ui::pair('seo_title', 'عنوان الصفحة في جوجل', 70),
                    Ui::pair('seo_description', 'الوصف في جوجل', 300, long: true, rows: 3),
                ]),
                Tab::make('ملاحظات داخلية')->icon(Heroicon::OutlinedLockClosed)->schema([
                    Textarea::make('internal_note')->label('ملاحظة للفريق فقط')->rows(5)->maxLength(2000)->helperText('لا تظهر على الموقع.'),
                ]),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->reorderable('sort_order')->defaultSort('sort_order')->paginated([25, 50, 100])->defaultPaginationPageOption(25)
            ->columns([
                Ui::thumb(fn (Project $r) => $r->cover()?->image, 96, 64),
                TextColumn::make('title_ar')->label('المشروع')->searchable(['title_en', 'title_ar', 'slug'])->description(fn (Project $r) => $r->title_en)->wrap()->weight('medium')->extraCellAttributes(['style' => 'min-width:190px']),
                TextColumn::make('categories.name_ar')->label('القسم')->badge()->color('gray'),
                TextColumn::make('type')->label('النوع')->formatStateUsing(fn ($state) => __("site.types.{$state}"))->description(fn (Project $r) => $r->place())->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('photos_count')->label('الصور')->counts('photos')->alignCenter(),
                TextColumn::make('completeness')->label('الاكتمال')->state(fn (Project $r) => $r->completeness()['percent'].'%')->tooltip(fn (Project $r) => implode('، ', array_map(fn ($m) => __("admin.missing.{$m}"), $r->completeness()['missing'])) ?: 'كامل')->alignCenter(),
                TextColumn::make('publish_permission')->label('الموافقة')->badge()->formatStateUsing(fn ($state) => __("admin.permission.{$state}"))->color(fn ($state) => Ui::permissionColor($state)),
                IconColumn::make('featured')->label('صورة الرئيسية')->boolean()->alignCenter()->toggleable(),
                IconColumn::make('published')->label('منشور')->boolean()->alignCenter(),
            ])
            ->filters([
                TernaryFilter::make('published')->label('منشور'),
                SelectFilter::make('publish_permission')->label('الموافقة')->options(['none' => __('admin.permission.none')] + Ui::options('redecor.approval_statuses', 'admin.permission')),
                SelectFilter::make('categories')->label('القسم')->relationship('categories', 'name_ar'),
                SelectFilter::make('type')->label('النوع')->options(Ui::options('redecor.types', 'site.types')),
                SelectFilter::make('country')->label('الدولة')->options(Ui::options('redecor.countries', 'site.countries')),
            ])
            ->recordActions([
                EditAction::make()->iconButton()->tooltip('تعديل'),
                Ui::publishAction()->iconButton()->tooltip(fn (Project $record) => $record->published ? 'إخفاء' : 'نشر'),
                Action::make('preview')->label('معاينة')->iconButton()->icon(Heroicon::OutlinedEye)->color('gray')->tooltip('معاينة')->url(fn (Project $record) => '/admin/preview?to=/ar/projects/'.$record->slug)->openUrlInNewTab(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([Ui::bulkApproval('project'), Ui::bulkPublish(true), Ui::bulkPublish(false), DeleteBulkAction::make()]),
            ]);
    }

    public static function getRelations(): array
    {
        return [PhotosRelationManager::class, ApprovalsRelationManager::class];
    }

    public static function getPages(): array
    {
        return ['index' => ListProjects::route('/'), 'create' => CreateProject::route('/create'), 'edit' => EditProject::route('/{record}/edit')];
    }
}
