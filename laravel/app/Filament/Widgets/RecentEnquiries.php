<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\Enquiries\EnquiryResource;
use App\Models\Enquiry;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

class RecentEnquiries extends TableWidget
{
    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return auth()->user()->isAdmin();
    }

    public function table(Table $table): Table
    {
        return $table->heading('آخر الطلبات المفتوحة')->paginated(false)
            ->query(Enquiry::query()->with('assignee')->whereIn('status', Enquiry::OPEN)->latest('id')->limit(8))
            ->emptyStateHeading('لا توجد طلبات مفتوحة')
            ->recordUrl(fn (Enquiry $record) => EnquiryResource::getUrl('view', ['record' => $record]))
            ->columns([
                TextColumn::make('created_at')->label('التاريخ')->dateTime('Y-m-d H:i')->extraAttributes(['class' => 'ltr']),
                TextColumn::make('name')->label('الاسم')->description(fn (Enquiry $r) => $r->company),
                TextColumn::make('service')->label('الخدمة')->formatStateUsing(fn ($state) => __("site.form.services.{$state}")),
                TextColumn::make('status')->label('الحالة')->badge()->formatStateUsing(fn ($state) => __("admin.status.{$state}"))->color(fn ($state) => EnquiryResource::color($state)),
                TextColumn::make('next_follow_up')->label('المتابعة')->date('Y-m-d')->color(fn (Enquiry $r) => $r->isOverdue() ? 'danger' : null),
            ]);
    }
}
