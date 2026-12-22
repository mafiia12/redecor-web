<?php

namespace App\Filament\Resources\AuditLogs;

use App\Models\AuditLog;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class AuditLogResource extends Resource
{
    protected static ?string $model = AuditLog::class;

    protected static ?string $modelLabel = 'سطر';

    protected static ?string $pluralModelLabel = 'سجل التغييرات';

    protected static string|\UnitEnum|null $navigationGroup = 'النظام';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static ?int $navigationSort = 3;

    public static function table(Table $table): Table
    {
        return $table->defaultSort('id', 'desc')->paginated([50, 100])
            ->columns([
                TextColumn::make('created_at')->label('الوقت')->dateTime('Y-m-d H:i')->extraAttributes(['class' => 'ltr']),
                TextColumn::make('user_email')->label('مين')->searchable(),
                TextColumn::make('action')->label('عمل إيه')->badge()->color('gray')->searchable(),
                TextColumn::make('entity')->label('على')->formatStateUsing(fn (AuditLog $r) => trim($r->entity.' '.($r->entity_id ? '#'.$r->entity_id : '')))->searchable(),
                TextColumn::make('changes')->label('التفاصيل')->state(fn (AuditLog $r) => $r->changes ? json_encode($r->changes, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : '')->limit(120)->tooltip(fn (AuditLog $r) => $r->changes ? mb_strimwidth(json_encode($r->changes, JSON_UNESCAPED_UNICODE), 0, 900, '…') : null)->wrap()->extraAttributes(['class' => 'ltr']),
            ])
            ->filters([
                SelectFilter::make('entity')->label('على')->options(fn () => AuditLog::query()->distinct()->orderBy('entity')->pluck('entity', 'entity')->all()),
                SelectFilter::make('action')->label('نوع الحركة')->options(fn () => AuditLog::query()->distinct()->orderBy('action')->pluck('action', 'action')->all()),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageAuditLogs::route('/')];
    }
}
