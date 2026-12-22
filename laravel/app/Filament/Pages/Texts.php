<?php

namespace App\Filament\Pages;

use App\Models\CopyOverride;
use App\Support\Copy;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\LengthAwarePaginator;

/** Every fixed sentence on the site, in both languages. A text nobody changed keeps its original wording. */
class Texts extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $title = 'نصوص الموقع';

    protected static string|\UnitEnum|null $navigationGroup = 'الموقع';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedLanguage;

    protected static ?int $navigationSort = 1;

    protected static ?string $slug = 'texts';

    private const PAGES = [
        'brand' => 'الهوية', 'skip' => 'قارئ الشاشة', 'nav' => 'المنيو', 'home' => 'الرئيسية', 'how' => 'طريقة العمل', 'plan' => 'ابدأ مشروعك', 'projects' => 'المشاريع', 'project' => 'صفحة المشروع',
        'lightbox' => 'معرض الصور', 'stages' => 'حالات المشروع', 'types' => 'أنواع المشاريع', 'countries' => 'الدول', 'services' => 'الخدمات', 'clients' => 'العملاء', 'about' => 'من نحن',
        'contact' => 'تواصل معنا', 'form' => 'نموذج الطلب', 'whatsapp' => 'رسائل WhatsApp', 'footer' => 'الفوتر', 'privacy' => 'الخصوصية', 'errors' => 'صفحات الخطأ', 'preview' => 'شريط المعاينة',
    ];

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    public function table(Table $table): Table
    {
        return $table->searchable()->paginated([25, 50, 100])
            ->records(function (?string $search, array $filters, int $page, int $recordsPerPage): LengthAwarePaginator {
                $saved = CopyOverride::all()->keyBy('key');
                $rows = collect(Copy::editable())
                    ->map(fn ($d, $k) => ['key' => $k, 'ar' => $saved[$k]->value_ar ?? '' ?: $d['ar'], 'en' => $saved[$k]->value_en ?? '' ?: $d['en'], 'default_ar' => $d['ar'], 'default_en' => $d['en'], 'changed' => $saved->has($k)])
                    ->when($filters['page']['value'] ?? null, fn ($c, $p) => $c->filter(fn ($r) => str($r['key'])->before('.')->is($p)))
                    ->when($filters['changed']['value'] ?? null, fn ($c) => $c->where('changed', true))
                    ->when(filled($search), fn ($c) => $c->filter(fn ($r) => mb_stripos($r['ar'].' '.$r['en'].' '.$r['key'], $search) !== false));

                return new LengthAwarePaginator($rows->forPage($page, $recordsPerPage), $rows->count(), $recordsPerPage, $page);
            })
            ->columns([
                TextColumn::make('page')->label('الصفحة')->state(fn (array $record) => self::pageName($record['key']))->badge()->color('gray'),
                TextColumn::make('ar')->label('عربي')->wrap()->limit(180),
                TextColumn::make('en')->label('English')->wrap()->limit(180)->extraAttributes(['class' => 'ltr']),
                IconColumn::make('changed')->label('متعدل')->boolean()->alignCenter(),
            ])
            ->filters([
                SelectFilter::make('page')->label('الصفحة')->options(fn () => collect(array_keys(Copy::editable()))->map(fn ($k) => str($k)->before('.')->toString())->unique()->mapWithKeys(fn ($p) => [$p => self::pageName($p)])->all()),
                SelectFilter::make('changed')->label('الحالة')->options([1 => 'المتعدل بس']),
            ])
            ->recordActions([
                Action::make('edit')->label('تعديل')->icon(Heroicon::OutlinedPencilSquare)->visible(fn () => auth()->user()->canEdit())
                    ->modalHeading('تعديل النص')->fillForm(fn (array $record) => ['ar' => $record['ar'], 'en' => $record['en']])
                    ->schema([
                        Textarea::make('ar')->label('عربي')->autosize()->maxLength(4000)->helperText(fn (array $record) => self::holders($record['default_ar'])),
                        Textarea::make('en')->label('English')->autosize()->maxLength(4000)->extraInputAttributes(['dir' => 'ltr']),
                    ])
                    ->action(function (array $record, array $data) {
                        // The original wording is not stored, so later improvements to it still arrive.
                        $ar = trim((string) $data['ar']) === $record['default_ar'] ? '' : trim((string) $data['ar']);
                        $en = trim((string) $data['en']) === $record['default_en'] ? '' : trim((string) $data['en']);
                        $row = CopyOverride::firstOrNew(['key' => $record['key']]);
                        if ($ar === '' && $en === '') {
                            $row->exists && $row->delete();
                        } else {
                            $row->fill(['value_ar' => $ar, 'value_en' => $en])->save();
                        }
                        Notification::make()->success()->title('اتحفظ.')->send();
                    }),
                Action::make('reset')->label('رجّع الأصلي')->color('gray')->requiresConfirmation()->visible(fn (array $record) => $record['changed'] && auth()->user()->canEdit())
                    ->action(fn (array $record) => CopyOverride::where('key', $record['key'])->first()?->delete()),
            ]);
    }

    public function getTableRecordKey(Model|array $record): string
    {
        return $record['key'];
    }

    private static function pageName(string $key): string
    {
        $first = str($key)->before('.')->toString();

        return self::PAGES[$first] ?? $first;
    }

    private static function holders(string $text): ?string
    {
        return preg_match_all('/:[a-z_]+/', $text, $m) ? 'سيب الكلمات دي زي ما هي، بتتبدل تلقائيًا: '.implode('، ', array_unique($m[0])) : null;
    }
}
