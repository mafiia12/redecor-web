<?php

namespace App\Filament\Resources\TeamMembers;

use App\Filament\Support\Ui;
use App\Models\TeamMember;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class TeamMemberResource extends Resource
{
    protected static ?string $model = TeamMember::class;

    protected static ?string $modelLabel = 'عضو';

    protected static ?string $pluralModelLabel = 'فريق الإدارة';

    protected static string|\UnitEnum|null $navigationGroup = 'المحتوى';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static ?int $navigationSort = 6;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Ui::pair('name', 'الاسم', 120, required: true),
            Ui::pair('title', 'الوظيفة', 160),
            Ui::photo('image_id', 'الصورة (اختيارية)')->columnSpanFull(),
            Toggle::make('is_visible')->label('ظاهر على الموقع')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->reorderable('sort_order')->defaultSort('sort_order')->paginated(false)
            ->columns([
                TextColumn::make('name_ar')->label('الاسم')->description(fn (TeamMember $r) => $r->name_en)->weight('medium'),
                TextColumn::make('title_ar')->label('الوظيفة')->description(fn (TeamMember $r) => $r->title_en),
                IconColumn::make('is_visible')->label('ظاهر')->boolean()->alignCenter(),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageTeamMembers::route('/')];
    }
}
