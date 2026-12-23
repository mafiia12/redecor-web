<?php

namespace App\Filament\Resources\PreviewLinks\Pages;

use App\Filament\Resources\PreviewLinks\PreviewLinkResource;
use App\Models\PreviewLink;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;

class ManagePreviewLinks extends ManageRecords
{
    protected static string $resource = PreviewLinkResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('issue')->label('رابط جديد')->visible(fn () => auth()->user()->canEdit())
                ->schema([
                    TextInput::make('label')->label('لمين')->placeholder('الشيف ديزاينر')->required()->maxLength(120),
                    Select::make('days')->label('المدة')->options([3 => '3 أيام', 7 => 'أسبوع', 30 => 'شهر'])->default(7)->required()->selectablePlaceholder(false),
                ])
                ->action(function (array $data) {
                    [, $url] = PreviewLink::issue($data['label'], (int) $data['days']);
                    Notification::make()->success()->title('انسخ الرابط دلوقتي، مش هيظهر تاني')->body($url)->persistent()->send();
                }),
        ];
    }
}
