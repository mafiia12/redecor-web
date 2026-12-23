<?php

namespace App\Filament\Resources\SiteImages\Pages;

use App\Filament\Resources\SiteImages\SiteImageResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageSiteImages extends ManageRecords
{
    protected static string $resource = SiteImageResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('إضافة'),
        ];
    }
}
