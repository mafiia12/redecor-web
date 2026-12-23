<?php

namespace App\Filament\Resources\Redirects;

use App\Models\Redirect;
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

class RedirectResource extends Resource
{
    protected static ?string $model = Redirect::class;

    protected static ?string $modelLabel = 'تحويل';

    protected static ?string $pluralModelLabel = 'تحويل الروابط القديمة';

    protected static string|\UnitEnum|null $navigationGroup = 'الموقع';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowUturnLeft;

    protected static ?int $navigationSort = 5;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('from_path')->label('الرابط القديم')->placeholder('/old-page')->required()->maxLength(190)->startsWith('/')->unique(ignoreRecord: true)->notIn(['/', '/admin', '/ar'])->extraInputAttributes(['dir' => 'ltr']),
            TextInput::make('to_path')->label('الرابط الجديد')->placeholder('/projects')->required()->maxLength(500)->extraInputAttributes(['dir' => 'ltr'])
                ->rule(fn ($get) => function (string $attribute, $value, \Closure $fail) use ($get) {
                    if (! preg_match('#^(/(?!/)|https://)#', (string) $value)) {
                        $fail(__('admin.redirect_target'));
                    } elseif (Redirect::clean((string) $value) === Redirect::clean((string) $get('from_path')) && str_starts_with($value, '/')) {
                        $fail(__('admin.redirect_loop'));
                    }
                }),
            Select::make('code')->label('النوع')->options([301 => 'دائم (301)', 302 => 'مؤقت (302)'])->default(301)->required()->selectablePlaceholder(false),
            Toggle::make('is_active')->label('شغال')->default(true)->inline(false),
            TextInput::make('note')->label('ملاحظة')->maxLength(200)->dehydrateStateUsing(fn ($state) => (string) $state)->columnSpanFull(),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('from_path')->paginated([50, 100])
            ->columns([
                TextColumn::make('from_path')->label('من')->searchable()->extraAttributes(['class' => 'ltr']),
                TextColumn::make('to_path')->label('إلى')->searchable()->extraAttributes(['class' => 'ltr']),
                TextColumn::make('code')->label('النوع')->badge()->color('gray'),
                TextColumn::make('hits')->label('مرات الاستخدام')->alignCenter()->sortable(),
                IconColumn::make('is_active')->label('شغال')->boolean()->alignCenter(),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageRedirects::route('/')];
    }
}
