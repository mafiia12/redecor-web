<?php

namespace App\Filament\Resources\Clients;

use App\Filament\RelationManagers\ApprovalsRelationManager;
use App\Filament\Support\Ui;
use App\Models\Client;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ClientResource extends Resource
{
    protected static ?string $model = Client::class;

    protected static ?string $modelLabel = 'عميل';

    protected static ?string $pluralModelLabel = 'العملاء';

    protected static string|\UnitEnum|null $navigationGroup = 'المحتوى';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingStorefront;

    protected static ?int $navigationSort = 4;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name_ar')->label('الاسم عربي')->maxLength(200)->dehydrateStateUsing(fn ($state) => trim((string) $state)),
            TextInput::make('name')->label('Name')->required()->maxLength(200)->extraInputAttributes(['dir' => 'ltr']),
            Ui::photo('logo_image_id', 'اللوجو')->maxSize(5120)->helperText('الأفضل PNG بخلفية شفافة أو بيضا، عرض 480 بكسل أو أكتر.')->columnSpanFull(),
            TextInput::make('url')->label('موقع العميل')->url()->startsWith(['https://', 'http://'])->maxLength(300)->dehydrateStateUsing(fn ($state) => (string) $state)->extraInputAttributes(['dir' => 'ltr'])->columnSpanFull(),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table->reorderable('sort_order')->defaultSort('sort_order')->paginated([50, 100])
            ->modifyQueryUsing(fn (Builder $query) => $query->with('logo'))
            ->columns([
                Ui::thumb(fn (Client $r) => $r->logo, 96, 64)->extraImgAttributes(['style' => 'object-fit:contain;background:#fff;padding:6px']),
                TextColumn::make('name')->label('العميل')->searchable(['name', 'name_ar'])->description(fn (Client $r) => $r->name_ar)->weight('medium'),
                TextColumn::make('logo_permission')->label('تصريح اللوجو')->badge()->formatStateUsing(fn ($state) => __("admin.permission.{$state}"))->color(fn ($state) => Ui::permissionColor($state)),
                IconColumn::make('published')->label('منشور')->boolean()->alignCenter(),
            ])
            ->filters([
                TernaryFilter::make('published')->label('منشور'),
                SelectFilter::make('logo_permission')->label('تصريح اللوجو')->options(['none' => __('admin.permission.none')] + Ui::options('redecor.approval_statuses', 'admin.permission')),
            ])
            ->recordActions([EditAction::make(), Ui::publishAction()->iconButton()])
            ->toolbarActions([BulkActionGroup::make([Ui::bulkApproval('client'), Ui::bulkPublish(true), Ui::bulkPublish(false), DeleteBulkAction::make()])]);
    }

    public static function getRelations(): array
    {
        return [ApprovalsRelationManager::class];
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListClients::route('/'), 'create' => Pages\CreateClient::route('/create'), 'edit' => Pages\EditClient::route('/{record}/edit')];
    }
}
