<?php

namespace App\Filament\Resources\Documents;

use App\Models\SiteDocument;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Number;

class DocumentResource extends Resource
{
    protected static ?string $model = SiteDocument::class;

    protected static ?string $modelLabel = 'مستند';

    protected static ?string $pluralModelLabel = 'مستندات للتحميل';

    protected static string|\UnitEnum|null $navigationGroup = 'الموقع';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentArrowDown;

    protected static ?int $navigationSort = 4;

    public static function table(Table $table): Table
    {
        return $table->paginated(false)
            ->emptyStateHeading('لا توجد مستندات')->emptyStateDescription('ارفع ملف الشركة PDF، ولما تنشره هيظهر رابط التحميل في الفوتر وصفحة من نحن.')
            ->columns([
                TextColumn::make('slot')->label('المستند')->formatStateUsing(fn ($state) => config("redecor.document_slots.{$state}", $state))->weight('medium'),
                TextColumn::make('filename')->label('اسم الملف')->url(fn (SiteDocument $r) => route('filament.admin.files.document', $r)),
                TextColumn::make('size')->label('الحجم')->formatStateUsing(fn ($state) => Number::fileSize($state, 1))->extraAttributes(['class' => 'ltr']),
                IconColumn::make('published')->label('منشور')->boolean()->alignCenter(),
            ])
            ->recordActions([
                Action::make('toggle')->label(fn (SiteDocument $record) => $record->published ? 'إخفاء' : 'نشر')->authorize('update')->requiresConfirmation()->action(fn (SiteDocument $record) => $record->update(['published' => ! $record->published])),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageDocuments::route('/')];
    }
}
