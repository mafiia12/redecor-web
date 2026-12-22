<?php

namespace App\Filament\Resources\ImportLogs;

use App\Models\ImportLog;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class ImportLogResource extends Resource
{
    protected static ?string $model = ImportLog::class;

    protected static ?string $modelLabel = 'عملية';

    protected static ?string $pluralModelLabel = 'سجل الاستيراد';

    protected static string|\UnitEnum|null $navigationGroup = 'إدخال بالجملة';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedClock;

    protected static ?int $navigationSort = 3;

    public static function table(Table $table): Table
    {
        return $table->defaultSort('id', 'desc')->paginated([25])->emptyStateHeading('لا توجد عمليات')
            ->columns([
                TextColumn::make('created_at')->label('الوقت')->dateTime('Y-m-d H:i')->extraAttributes(['class' => 'ltr']),
                TextColumn::make('kind')->label('النوع')->formatStateUsing(fn ($state) => ['projects' => 'مشاريع', 'images' => 'صور', 'legacy' => 'الموقع القديم', 'content-pack' => 'حزمة المحتوى'][$state] ?? $state),
                TextColumn::make('filename')->label('الملف')->wrap(),
                TextColumn::make('created')->label('جديد')->alignCenter(),
                TextColumn::make('updated')->label('تحديث')->alignCenter(),
                TextColumn::make('skipped')->label('بدون تغيير')->alignCenter(),
                TextColumn::make('errors')->label('أخطاء')->alignCenter(),
                TextColumn::make('user_email')->label('مين'),
                TextColumn::make('backup_file')->label('النسخة قبلها')->toggleable(isToggledHiddenByDefault: true),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageImportLogs::route('/')];
    }
}
