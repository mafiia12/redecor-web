<?php

namespace App\Filament\Resources\PreviewLinks;

use App\Models\PreviewLink;
use Filament\Actions\Action;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class PreviewLinkResource extends Resource
{
    protected static ?string $model = PreviewLink::class;

    protected static ?string $modelLabel = 'رابط';

    protected static ?string $pluralModelLabel = 'روابط المعاينة';

    protected static string|\UnitEnum|null $navigationGroup = 'الموقع';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedLink;

    protected static ?int $navigationSort = 6;

    public static function table(Table $table): Table
    {
        return $table->defaultSort('id', 'desc')->paginated([25])
            ->description('الرابط بيوري الموقع بالمحتوى غير المنشور من غير حساب. ابعته لصاحب الشركة أو المصمم بس.')
            ->emptyStateHeading('لا توجد روابط')
            ->columns([
                TextColumn::make('label')->label('لمين')->weight('medium'),
                TextColumn::make('state')->label('الحالة')->badge()->state(fn (PreviewLink $r) => $r->usable() ? 'شغال' : ($r->revoked_at ? 'موقوف' : 'انتهى'))->color(fn ($state) => $state === 'شغال' ? 'success' : 'gray'),
                TextColumn::make('expires_at')->label('ينتهي')->dateTime('Y-m-d H:i')->extraAttributes(['class' => 'ltr']),
                TextColumn::make('last_used_at')->label('آخر استخدام')->since()->placeholder('لم يُستخدم'),
                TextColumn::make('created_by')->label('عمله'),
            ])
            ->recordActions([
                Action::make('revoke')->label('إيقاف')->color('danger')->authorize('update')->requiresConfirmation()->visible(fn (PreviewLink $record) => $record->usable() !== null)->action(fn (PreviewLink $record) => $record->update(['revoked_at' => now()])),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManagePreviewLinks::route('/')];
    }
}
