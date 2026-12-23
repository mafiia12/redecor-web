<?php

namespace App\Filament\Resources\Categories;

use App\Filament\Support\Ui;
use App\Models\Category;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class CategoryResource extends Resource
{
    protected static ?string $model = Category::class;

    protected static ?string $modelLabel = 'قسم';

    protected static ?string $pluralModelLabel = 'أقسام المشاريع';

    protected static string|\UnitEnum|null $navigationGroup = 'المحتوى';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedSquares2x2;

    protected static ?int $navigationSort = 2;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Ui::pair('name', 'اسم القسم', 120, required: true),
            Ui::pair('intro', 'سطر تحت العنوان', 600, long: true, rows: 3),
            Ui::photo('image_id', 'صورة الخانة')->columnSpanFull(),
            TextInput::make('slug')->label('رابط القسم')->prefix('/projects/category/')->required()->alphaDash()->maxLength(60)->unique(ignoreRecord: true)->extraInputAttributes(['dir' => 'ltr']),
            Toggle::make('is_visible')->label('ظاهر على الموقع')->default(true)->inline(false),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->reorderable('sort_order')->defaultSort('sort_order')->paginated(false)
            ->modifyQueryUsing(fn (Builder $query) => $query->with('image')->withCount('projects'))
            ->columns([
                Ui::thumb(fn (Category $r) => $r->image, 72, 72),
                TextColumn::make('name_ar')->label('القسم')->description(fn (Category $r) => $r->name_en)->weight('medium'),
                TextColumn::make('projects_count')->label('المشاريع')->alignCenter(),
                IconColumn::make('is_visible')->label('ظاهر')->boolean()->alignCenter(),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()->hidden(fn (Category $record) => $record->projects_count > 0)]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageCategories::route('/')];
    }
}
