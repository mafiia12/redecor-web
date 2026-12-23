<?php

namespace App\Filament\Pages;

use App\Filament\Support\Ui;
use App\Models\AuditLog;
use App\Services\Backup;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Support\Number;

class Backups extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $title = 'النسخ الاحتياطية';

    protected static string|\UnitEnum|null $navigationGroup = 'النظام';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedArchiveBox;

    protected static ?int $navigationSort = 2;

    protected static ?string $slug = 'backups';

    public static function canAccess(): bool
    {
        return auth()->user()?->isAdmin() ?? false;
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    public function table(Table $table): Table
    {
        return $table->paginated(false)
            ->description('نسخة تلقائية كل ليلة الساعة 02:30، ونسخة قبل أي استيراد. النسخ محفوظة على نفس السيرفر، فنزّل نسخة كاملة عندك كل فترة.')
            ->emptyStateHeading('لا توجد نسخ')
            ->records(fn () => collect(Backup::all())->keyBy('name')->all())
            ->columns([
                TextColumn::make('time')->label('الوقت')->formatStateUsing(fn (int $state) => now()->createFromTimestamp($state)->setTimezone(config('app.timezone'))->format('Y-m-d H:i')),
                TextColumn::make('name')->label('الملف')->extraAttributes(['class' => 'ltr']),
                TextColumn::make('type')->label('فيها')->state(fn (array $record) => str_ends_with($record['name'], '.zip') ? 'قاعدة البيانات والصور والمرفقات' : 'قاعدة البيانات بس'),
                TextColumn::make('size')->label('الحجم')->formatStateUsing(fn (int $state) => Number::fileSize($state, 1))->extraAttributes(['class' => 'ltr']),
            ])
            ->recordActions([
                Action::make('download')->label('تنزيل')->icon(Heroicon::OutlinedArrowDownTray)->url(fn (array $record) => route('filament.admin.files.backup', $record['name'])),
                Action::make('restore')->label('استرجاع')->icon(Heroicon::OutlinedArrowUturnLeft)->color('danger')
                    ->modalDescription('كل محتوى الموقع هيرجع لحالة النسخة دي، والتعديلات اللي بعدها هتختفي. الموافقات كمان بترجع زي ما كانت، فلو عميل سحب موافقته بعد النسخة دي، اسحبها تاني. بناخد نسخة من الوضع الحالي الأول عشان تقدر ترجع.')
                    ->schema([TextInput::make('confirm')->label('اكتب كلمة: استرجاع')->required()->in(['استرجاع'])->validationMessages(['in' => 'اكتب كلمة استرجاع بالظبط.'])])
                    ->action(fn (array $record) => Ui::attempt(function () use ($record) {
                        $path = Backup::find($record['name']) ?? throw new \RuntimeException('النسخة دي مش موجودة.');
                        app(Backup::class)->restore($path);
                        AuditLog::record('restore', 'Backup', ['file' => $record['name']]);
                    }, 'رجعت النسخة. لو طلب منك دخول تاني، ادخل بحسابك.')),
            ])
            ->headerActions([
                Action::make('database')->label('نسخة من قاعدة البيانات')->color('gray')->action(fn () => $this->backUp('database')),
                Action::make('full')->label('نسخة كاملة بالصور')->requiresConfirmation()->modalDescription('ممكن تاخد دقيقة أو أكتر حسب عدد الصور.')->action(fn () => $this->backUp('full')),
            ]);
    }

    private function backUp(string $kind): void
    {
        Ui::attempt(function () use ($kind) {
            $path = app(Backup::class)->{$kind}();
            AuditLog::record('backup', 'Backup', ['file' => basename($path)]);
        }, 'النسخة جاهزة.');
    }
}
