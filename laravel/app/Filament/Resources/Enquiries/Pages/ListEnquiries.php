<?php

namespace App\Filament\Resources\Enquiries\Pages;

use App\Filament\Resources\Enquiries\EnquiryResource;
use App\Filament\Support\Ui;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

class ListEnquiries extends ListRecords
{
    protected static string $resource = EnquiryResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('export')->label('تصدير')->icon(Heroicon::OutlinedArrowDownTray)->color('gray')
                ->schema([
                    Select::make('format')->label('الصيغة')->options(['xlsx' => 'Excel', 'csv' => 'CSV'])->default('xlsx')->required()->selectablePlaceholder(false),
                    Select::make('status')->label('الحالة')->options(Ui::options('redecor.enquiry.statuses', 'admin.status'))->placeholder('كل الحالات'),
                    DatePicker::make('from')->label('من'),
                    DatePicker::make('to')->label('إلى'),
                ])
                ->action(fn (array $data) => redirect()->route('filament.admin.export.enquiries', array_filter($data))),
        ];
    }
}
