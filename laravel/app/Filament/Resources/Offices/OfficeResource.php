<?php

namespace App\Filament\Resources\Offices;

use App\Filament\Support\Ui;
use App\Models\Office;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class OfficeResource extends Resource
{
    protected static ?string $model = Office::class;

    protected static ?string $modelLabel = 'مكتب';

    protected static ?string $pluralModelLabel = 'المكاتب وبيانات التواصل';

    protected static string|\UnitEnum|null $navigationGroup = 'الموقع';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedMapPin;

    protected static ?int $navigationSort = 3;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('country')->label('الدولة')->options(Ui::options('redecor.countries', 'site.countries'))->required()->unique(ignoreRecord: true),
            Toggle::make('is_visible')->label('ظاهر على الموقع')->default(true)->inline(false),
            Ui::pair('address', 'العنوان', 400, long: true, rows: 3),
            TextInput::make('phone')->label('الهاتف')->tel()->maxLength(40)->dehydrateStateUsing(fn ($state) => (string) $state)->extraInputAttributes(['dir' => 'ltr']),
            TextInput::make('whatsapp')->label('WhatsApp')->tel()->maxLength(40)->dehydrateStateUsing(fn ($state) => (string) $state)->extraInputAttributes(['dir' => 'ltr'])->helperText('لو فاضي بيُستخدم رقم WhatsApp العام من الإعدادات.'),
            TextInput::make('email')->label('البريد')->email()->maxLength(200)->dehydrateStateUsing(fn ($state) => (string) $state)->extraInputAttributes(['dir' => 'ltr']),
            TextInput::make('maps_url')->label('رابط خرائط جوجل')->url()->startsWith('https://')->maxLength(500)->dehydrateStateUsing(fn ($state) => (string) $state)->extraInputAttributes(['dir' => 'ltr']),
            Ui::pair('hours', 'مواعيد العمل', 200),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table->reorderable('sort_order')->defaultSort('sort_order')->paginated(false)
            ->columns([
                TextColumn::make('country')->label('الدولة')->formatStateUsing(fn ($state) => __("site.countries.{$state}"))->weight('medium'),
                TextColumn::make('address_ar')->label('العنوان')->wrap()->state(fn (Office $r) => $r->address_ar ?: $r->address_en)->placeholder('ناقص')
                    ->description(fn (Office $r) => $r->is_visible && ! Office::visible()->whereKey($r)->exists() ? 'العنوان الإنجليزي ناقص، فالمكتب مش ظاهر.' : null),
                TextColumn::make('phone')->label('الهاتف')->extraAttributes(['class' => 'ltr']),
                TextColumn::make('email')->label('البريد'),
                IconColumn::make('is_visible')->label('ظاهر')->boolean()->alignCenter(),
            ])
            ->recordActions([EditAction::make()->modalWidth('3xl'), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageOffices::route('/')];
    }
}
