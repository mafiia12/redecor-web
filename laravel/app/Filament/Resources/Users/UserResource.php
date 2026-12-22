<?php

namespace App\Filament\Resources\Users;

use App\Models\User;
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
use Illuminate\Validation\Rules\Password;

class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static ?string $modelLabel = 'مستخدم';

    protected static ?string $pluralModelLabel = 'المستخدمون';

    protected static string|\UnitEnum|null $navigationGroup = 'النظام';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static ?int $navigationSort = 1;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label('الاسم')->required()->maxLength(120),
            TextInput::make('email')->label('البريد')->email()->required()->maxLength(200)->unique(ignoreRecord: true)->extraInputAttributes(['dir' => 'ltr'])->dehydrateStateUsing(fn ($state) => mb_strtolower(trim((string) $state))),
            Select::make('role')->label('الصلاحية')->options(collect(User::ROLES)->mapWithKeys(fn ($r) => [$r => __("admin.role.{$r}")]))->required()->default('viewer')->selectablePlaceholder(false)
                ->disabled(fn (?User $record) => $record?->id === auth()->id()),
            Toggle::make('is_active')->label('الحساب شغال')->default(true)->inline(false)->disabled(fn (?User $record) => $record?->id === auth()->id()),
            TextInput::make('password')->label('كلمة السر')->password()->revealable()->autocomplete('new-password')->rule(Password::default())->required(fn (string $operation) => $operation === 'create')
                ->dehydrated(fn ($state) => filled($state))->columnSpanFull()->helperText('12 حرف أو أكتر، حروف مع أرقام أو رموز. تغييرها بيقفل كل الأجهزة المفتوحة للمستخدم.'),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('name')->paginated([25])
            ->columns([
                TextColumn::make('name')->label('الاسم')->description(fn (User $r) => $r->email)->searchable(['name', 'email'])->weight('medium'),
                TextColumn::make('role')->label('الصلاحية')->formatStateUsing(fn ($state) => __("admin.role.{$state}")),
                IconColumn::make('is_active')->label('شغال')->boolean()->alignCenter(),
                TextColumn::make('last_login_at')->label('آخر دخول')->since()->placeholder('لم يدخل'),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageUsers::route('/')];
    }
}
