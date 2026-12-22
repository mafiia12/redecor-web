<?php

namespace App\Filament\Resources\Services\Pages;

use App\Filament\Resources\Services\ServiceResource;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;

class EditService extends EditRecord
{
    protected static string $resource = ServiceResource::class;

    protected function getHeaderActions(): array
    {
        return [Action::make('open')->label('افتح الصفحة')->icon(Heroicon::OutlinedEye)->color('gray')->url(fn () => $this->getRecord()->url('ar'))->openUrlInNewTab(), DeleteAction::make()];
    }
}
