<?php

namespace App\Filament\Resources\SiteImages;

use App\Filament\Support\Ui;
use App\Models\SiteImage;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\ViewField;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class SiteImageResource extends Resource
{
    protected static ?string $model = SiteImage::class;

    protected static ?string $modelLabel = 'صورة';

    protected static ?string $pluralModelLabel = 'صور الموقع';

    protected static string|\UnitEnum|null $navigationGroup = 'الموقع';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedPhoto;

    protected static ?int $navigationSort = 2;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('slot')->label('المكان')->options(config('redecor.slots'))->required()->unique(ignoreRecord: true)->disabledOn('edit')->columnSpanFull(),
            Ui::photo('image_id', 'الصورة')->required()->columnSpanFull(),
            ViewField::make('focal')->label('نقطة التركيز')->view('filament.focal-point')->dehydrated(false)->hiddenOn('create')->columnSpanFull(),
            Hidden::make('focal_x'), Hidden::make('focal_y'),
            Ui::pair('alt', 'وصف الصورة', 300),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->paginated(false)->modifyQueryUsing(fn (Builder $query) => $query->with('image'))
            ->description('أي صورة هنا من مشروع مش منشور بتفضل مخفية عن الزوار، ومكانها بيظهر بديل مناسب.')
            ->columns([
                Ui::thumb(fn (SiteImage $r) => $r->image, 132, 88),
                TextColumn::make('slot')->label('المكان')->formatStateUsing(fn ($state) => config("redecor.slots.{$state}", $state))->wrap()->weight('medium'),
                TextColumn::make('alt_ar')->label('الوصف')->description(fn (SiteImage $r) => $r->alt_en)->wrap()->placeholder('ناقص'),
                TextColumn::make('size')->label('المقاس')->state(fn (SiteImage $r) => $r->image->width.' × '.$r->image->height),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageSiteImages::route('/')];
    }
}
