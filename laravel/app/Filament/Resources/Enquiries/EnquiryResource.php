<?php

namespace App\Filament\Resources\Enquiries;

use App\Filament\Support\Ui;
use App\Models\Enquiry;
use App\Models\EnquiryAttachment;
use App\Models\EnquiryEvent;
use App\Models\User;
use Filament\Forms\Components\DatePicker;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Number;

class EnquiryResource extends Resource
{
    protected static ?string $model = Enquiry::class;

    protected static ?string $modelLabel = 'طلب';

    protected static ?string $pluralModelLabel = 'طلبات العملاء';

    protected static string|\UnitEnum|null $navigationGroup = 'الشغل اليومي';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedInboxArrowDown;

    protected static ?int $navigationSort = 1;

    public static function getNavigationBadge(): ?string
    {
        return ((string) Enquiry::where('status', 'new')->count()) ?: null;
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('id', 'desc')->paginated([25, 50, 100])->modifyQueryUsing(fn (Builder $query) => $query->with('assignee')->withCount('attachments'))
            ->emptyStateHeading('لا توجد طلبات')->emptyStateDescription('أي طلب من نموذج "ابدأ مشروعك" هيظهر هنا.')
            ->recordUrl(fn (Enquiry $record) => self::getUrl('view', ['record' => $record]))
            ->columns([
                TextColumn::make('created_at')->label('التاريخ')->dateTime('Y-m-d H:i')->extraAttributes(['class' => 'ltr'])->description(fn (Enquiry $r) => $r->reference)->sortable(),
                TextColumn::make('name')->label('الاسم')->searchable(['name', 'company', 'phone', 'email', 'reference', 'message'])->description(fn (Enquiry $r) => $r->company)->weight('medium'),
                TextColumn::make('service')->label('الخدمة')->formatStateUsing(fn ($state) => __("site.form.services.{$state}"))->description(fn (Enquiry $r) => __("site.countries.{$r->country}")),
                TextColumn::make('status')->label('الحالة')->badge()->formatStateUsing(fn ($state) => __("admin.status.{$state}"))->color(fn ($state) => self::color($state)),
                TextColumn::make('assignee.name')->label('المسؤول')->placeholder('لا أحد'),
                TextColumn::make('next_follow_up')->label('المتابعة')->date('Y-m-d')->sortable()->color(fn (Enquiry $r) => $r->isOverdue() ? 'danger' : null)->description(fn (Enquiry $r) => $r->isOverdue() ? 'متأخرة' : null),
                TextColumn::make('attachments_count')->label('ملفات')->alignCenter(),
                TextColumn::make('notify_status')->label('البريد')->formatStateUsing(fn ($state) => __("admin.notify.{$state}"))->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')->label('الحالة')->options(Ui::options('redecor.enquiry.statuses', 'admin.status'))->multiple(),
                SelectFilter::make('service')->label('الخدمة')->options(Ui::options('redecor.enquiry.services', 'site.form.services')),
                SelectFilter::make('country')->label('الدولة')->options(Ui::options('redecor.countries', 'site.countries')),
                SelectFilter::make('assigned_to_id')->label('المسؤول')->options(fn () => User::where('is_active', true)->pluck('name', 'id')),
                Filter::make('overdue')->label('متابعة متأخرة')->query(fn (Builder $query) => $query->overdue())->toggle(),
                Filter::make('dates')->schema([DatePicker::make('from')->label('من'), DatePicker::make('to')->label('إلى')])->query(fn (Builder $query, array $data) => $query
                    ->when($data['from'] ?? null, fn ($q, $d) => $q->whereDate('created_at', '>=', $d))->when($data['to'] ?? null, fn ($q, $d) => $q->whereDate('created_at', '<=', $d))),
            ]);
    }

    public static function color(string $status): string
    {
        return ['new' => 'info', 'contacted' => 'warning', 'quoted' => 'primary', 'won' => 'success', 'lost' => 'gray', 'spam' => 'danger'][$status] ?? 'gray';
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            Section::make('الطلب')->columnSpan(2)->columns(2)->schema([
                TextEntry::make('name')->label('الاسم'),
                TextEntry::make('company')->label('الشركة')->placeholder('لم تُكتب'),
                TextEntry::make('phone')->label('الهاتف')->copyable()->url(fn (Enquiry $r) => 'tel:'.preg_replace('/[^\d+]/', '', $r->phone))->extraAttributes(['class' => 'ltr']),
                TextEntry::make('email')->label('البريد')->copyable()->placeholder('لم يُكتب')->url(fn (Enquiry $r) => $r->email ? 'mailto:'.$r->email : null),
                TextEntry::make('contact_method')->label('وسيلة الرد')->formatStateUsing(fn ($state) => __("site.form.methods.{$state}")),
                TextEntry::make('country')->label('الدولة')->formatStateUsing(fn ($state) => __("site.countries.{$state}")),
                TextEntry::make('service')->label('الخدمة')->formatStateUsing(fn ($state) => __("site.form.services.{$state}")),
                TextEntry::make('project_type')->label('نوع المشروع')->formatStateUsing(fn ($state) => __("site.types.{$state}"))->placeholder('لم يُحدد'),
                TextEntry::make('area_m2')->label('المساحة')->suffix(' م²')->placeholder('لم تُحدد'),
                TextEntry::make('source_page')->label('الصفحة')->extraAttributes(['class' => 'ltr'])->placeholder('غير معروفة'),
                TextEntry::make('message')->label('الرسالة')->columnSpanFull()->placeholder('من غير رسالة')->extraAttributes(['style' => 'white-space:pre-line']),
            ]),
            Section::make('المتابعة')->columnSpan(1)->schema([
                TextEntry::make('reference')->label('المرجع')->copyable(),
                TextEntry::make('created_at')->label('وصل')->dateTime('Y-m-d H:i')->extraAttributes(['class' => 'ltr']),
                TextEntry::make('status')->label('الحالة')->badge()->formatStateUsing(fn ($state) => __("admin.status.{$state}"))->color(fn ($state) => self::color($state)),
                TextEntry::make('assignee.name')->label('المسؤول')->placeholder('لا أحد'),
                TextEntry::make('next_follow_up')->label('المتابعة القادمة')->date('Y-m-d')->placeholder('لم تُحدد')->color(fn (Enquiry $r) => $r->isOverdue() ? 'danger' : null),
                TextEntry::make('notify_status')->label('إشعار البريد')->formatStateUsing(fn (Enquiry $r, $state) => __("admin.notify.{$state}").($r->notify_error ? " ({$r->notify_error})" : '')),
            ]),
            Section::make('المرفقات')->columnSpanFull()->visible(fn (Enquiry $r) => $r->attachments->isNotEmpty())->schema([
                RepeatableEntry::make('attachments')->hiddenLabel()->columns(4)->schema([
                    TextEntry::make('original_name')->label('الملف')->url(fn (EnquiryAttachment $r) => route('filament.admin.files.attachment', $r))->icon(Heroicon::OutlinedArrowDownTray),
                    TextEntry::make('detected_type')->label('النوع')->formatStateUsing(fn ($state) => strtoupper($state)),
                    TextEntry::make('size')->label('الحجم')->formatStateUsing(fn ($state) => Number::fileSize($state, 1))->extraAttributes(['class' => 'ltr']),
                    TextEntry::make('scan_status')->label('الفحص')->formatStateUsing(fn ($state) => __("admin.scan.{$state}")),
                ]),
            ]),
            Section::make('السجل')->columnSpanFull()->schema([
                RepeatableEntry::make('events')->hiddenLabel()->placeholder('لا توجد حركات بعد')->columns(4)->schema([
                    TextEntry::make('created_at')->label('الوقت')->dateTime('Y-m-d H:i')->extraAttributes(['class' => 'ltr']),
                    TextEntry::make('user_email')->label('مين'),
                    TextEntry::make('kind')->label('الحركة')->formatStateUsing(fn ($state) => __("admin.event.{$state}")),
                    TextEntry::make('summary')->label('التفاصيل')->state(fn (EnquiryEvent $r) => trim(implode(' ← ', array_filter([
                        $r->kind === 'status' ? __("admin.status.{$r->from_value}") : $r->from_value, $r->kind === 'status' ? __("admin.status.{$r->to_value}") : $r->to_value,
                    ]))."\n".$r->note))->extraAttributes(['style' => 'white-space:pre-line']),
                ]),
            ]),
        ]);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListEnquiries::route('/'), 'view' => Pages\ViewEnquiry::route('/{record}')];
    }
}
