<?php

namespace App\Filament\Resources\Enquiries\Pages;

use App\Filament\Resources\Enquiries\EnquiryResource;
use App\Filament\Support\Ui;
use App\Models\Enquiry;
use App\Models\User;
use App\Services\EnquiryMailer;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;

class ViewEnquiry extends ViewRecord
{
    protected static string $resource = EnquiryResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('status')->label('تغيير الحالة')->icon(Heroicon::OutlinedFlag)->authorize('update')
                ->fillForm(fn (Enquiry $record) => ['status' => $record->status])
                ->schema([
                    Select::make('status')->label('الحالة')->options(Ui::options('redecor.enquiry.statuses', 'admin.status'))->required()->selectablePlaceholder(false),
                    Textarea::make('note')->label('ملاحظة')->rows(3)->maxLength(2000),
                ])
                ->action(fn (Enquiry $record, array $data) => $record->moveTo($data['status'], (string) $data['note'])),
            Action::make('assign')->label('المسؤول')->icon(Heroicon::OutlinedUser)->color('gray')->authorize('update')
                ->fillForm(fn (Enquiry $record) => ['user' => $record->assigned_to_id])
                ->schema([Select::make('user')->label('المسؤول')->options(fn () => User::where('is_active', true)->pluck('name', 'id'))->placeholder('لا أحد')])
                ->action(fn (Enquiry $record, array $data) => $record->assignTo($data['user'] ? User::find($data['user']) : null)),
            Action::make('followUp')->label('موعد متابعة')->icon(Heroicon::OutlinedCalendarDays)->color('gray')->authorize('update')
                ->fillForm(fn (Enquiry $record) => ['date' => $record->next_follow_up?->toDateString()])
                ->schema([DatePicker::make('date')->label('التاريخ')->helperText('سيبه فاضي لإلغاء المتابعة.')])
                ->action(fn (Enquiry $record, array $data) => $record->followUpOn($data['date'])),
            Action::make('note')->label('ملاحظة')->icon(Heroicon::OutlinedPencilSquare)->color('gray')->authorize('update')
                ->schema([Textarea::make('note')->label('ملاحظة')->required()->rows(4)->maxLength(4000)])
                ->action(fn (Enquiry $record, array $data) => $record->log('note', note: $data['note'])),
            Action::make('whatsapp')->label('WhatsApp')->icon(Heroicon::OutlinedChatBubbleLeftRight)->color('gray')->url(fn (Enquiry $record) => 'https://wa.me/'.preg_replace('/^0(?=1\d{9}$)/', '20', preg_replace('/^(\+|00)|\D/', '', $record->phone)))->openUrlInNewTab(),
            Action::make('resend')->label('إعادة إرسال الإشعار')->icon(Heroicon::OutlinedEnvelope)->color('gray')->authorize('update')->visible(fn (Enquiry $record) => $record->notify_status !== 'sent')
                ->action(fn (Enquiry $record) => app(EnquiryMailer::class)->send($record)
                    ? Notification::make()->success()->title('اتبعت.')->send()
                    : Notification::make()->danger()->title('لم يُرسل. راجع إعدادات البريد في ملف .env.')->send()),
            DeleteAction::make()->modalDescription('الطلب ومرفقاته هيتمسحوا نهائيًا. استخدمها لو صاحب الطلب طلب مسح بياناته.'),
        ];
    }
}
