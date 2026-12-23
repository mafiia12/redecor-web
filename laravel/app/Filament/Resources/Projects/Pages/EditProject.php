<?php

namespace App\Filament\Resources\Projects\Pages;

use App\Filament\Resources\Projects\ProjectResource;
use App\Filament\Support\Ui;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;

class EditProject extends EditRecord
{
    protected static string $resource = ProjectResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('preview')->label('معاينة')->icon(Heroicon::OutlinedEye)->color('gray')->url(fn () => '/admin/preview?to=/ar/projects/'.$this->getRecord()->slug)->openUrlInNewTab(),
            Ui::approvalAction('project'),
            Ui::publishAction(),
            DeleteAction::make()->modalDescription('المشروع وصوره هيتمسحوا نهائيًا. لو عايز تخفيه بس، استخدم "إخفاء من الموقع".'),
        ];
    }

    public function hasCombinedRelationManagerTabsWithContent(): bool
    {
        return true;
    }

    public function getContentTabLabel(): ?string
    {
        return 'المشروع';
    }
}
