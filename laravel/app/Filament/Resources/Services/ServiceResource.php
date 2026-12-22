<?php

namespace App\Filament\Resources\Services;

use App\Filament\Support\Ui;
use App\Models\Service;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ServiceResource extends Resource
{
    protected static ?string $model = Service::class;

    protected static ?string $modelLabel = 'خدمة';

    protected static ?string $pluralModelLabel = 'الخدمات';

    protected static string|\UnitEnum|null $navigationGroup = 'المحتوى';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedWrenchScrewdriver;

    protected static ?int $navigationSort = 3;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Ui::pair('name', 'اسم الخدمة', 120, required: true),
            Ui::pair('tagline', 'سطر تعريفي', 200),
            Ui::pair('body', 'وصف الخدمة', 3000, long: true),
            Ui::photo('image_id', 'الصورة الأساسية'),
            Ui::photo('hero_image_id', 'صورة رأس الصفحة (اختيارية)'),
            Repeater::make('sections')->defaultItems(0)->label('أقسام صفحة الخدمة')->addActionLabel('إضافة قسم')->collapsible()->collapsed()->columnSpanFull()->columns(2)
                ->itemLabel(fn (array $state) => $state['title_ar'] ?? null)->schema([
                    TextInput::make('title_ar')->label('العنوان عربي')->maxLength(160),
                    TextInput::make('title_en')->label('Title')->required()->maxLength(160)->extraInputAttributes(['dir' => 'ltr']),
                    Textarea::make('text_ar')->label('شرح عربي')->rows(2)->maxLength(600),
                    Textarea::make('text_en')->label('Text')->rows(2)->maxLength(600)->extraInputAttributes(['dir' => 'ltr']),
                    TextInput::make('anchor')->label('اسم الجزء في الرابط')->prefix('#')->required()->alphaDash()->maxLength(40)->extraInputAttributes(['dir' => 'ltr'])->helperText('جزء المشتريات والتوريد اسمه supply، والروابط القديمة بتحوّل عليه.'),
                    Repeater::make('items')->defaultItems(0)->label('البنود')->addActionLabel('إضافة بند')->collapsible()->collapsed()->columnSpanFull()->columns(2)
                        ->itemLabel(fn (array $state) => $state['title_ar'] ?? null)->schema([
                            TextInput::make('title_ar')->label('البند عربي')->maxLength(160),
                            TextInput::make('title_en')->label('Item')->required()->maxLength(160)->extraInputAttributes(['dir' => 'ltr']),
                            TextInput::make('text_ar')->label('الشرح عربي')->maxLength(400),
                            TextInput::make('text_en')->label('Text')->maxLength(400)->extraInputAttributes(['dir' => 'ltr']),
                        ]),
                ]),
            Ui::pair('seo_title', 'عنوان الصفحة في جوجل', 70),
            Ui::pair('seo_description', 'الوصف في جوجل', 300, long: true, rows: 3),
            TextInput::make('slug')->label('رابط الخدمة')->prefix('/services/')->required()->alphaDash()->maxLength(60)->unique(ignoreRecord: true)->extraInputAttributes(['dir' => 'ltr']),
            Toggle::make('is_visible')->label('ظاهرة على الموقع')->default(true)->inline(false),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table->reorderable('sort_order')->defaultSort('sort_order')->paginated(false)
            ->modifyQueryUsing(fn (Builder $query) => $query->with('image')->withCount('projects'))
            ->columns([
                Ui::thumb(fn (Service $r) => $r->image, 96, 64),
                TextColumn::make('name_ar')->label('الخدمة')->description(fn (Service $r) => $r->name_en)->weight('medium'),
                TextColumn::make('projects_count')->label('المشاريع')->alignCenter(),
                IconColumn::make('is_visible')->label('ظاهرة')->boolean()->alignCenter(),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListServices::route('/'), 'create' => Pages\CreateService::route('/create'), 'edit' => Pages\EditService::route('/{record}/edit')];
    }
}
