<?php

namespace App\Filament\Pages;

use App\Filament\Resources\Clients\ClientResource;
use App\Filament\Resources\Projects\ProjectResource;
use App\Services\Readiness;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

class ReadinessPage extends Page
{
    protected static ?string $title = 'جاهزية الموقع';

    protected static string|\UnitEnum|null $navigationGroup = 'الشغل اليومي';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedCheckBadge;

    protected static ?int $navigationSort = 3;

    protected static ?string $slug = 'readiness';

    protected string $view = 'filament.readiness';

    /** all, todo or gate */
    public string $show = 'todo';

    protected function getViewData(): array
    {
        $rows = collect(Readiness::rows());
        $canEdit = auth()->user()->canEdit();

        return [
            'system' => Readiness::system(),
            'counts' => ['all' => $rows->count(), 'todo' => $rows->where('ready', false)->count(), 'gate' => $rows->where('permission', '!=', 'approved')->count()],
            'rows' => $rows->when($this->show === 'todo', fn ($c) => $c->where('ready', false))->when($this->show === 'gate', fn ($c) => $c->where('permission', '!=', 'approved'))
                ->map(fn ($r) => $r + ['url' => ! $canEdit ? null : ($r['kind'] === 'project' ? ProjectResource::class : ClientResource::class)::getUrl('edit', ['record' => $r['id']])]),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('xlsx')->label('تصدير Excel')->icon(Heroicon::OutlinedArrowDownTray)->color('gray')->url(route('filament.admin.export.readiness', 'xlsx')),
            Action::make('csv')->label('CSV')->color('gray')->url(route('filament.admin.export.readiness', 'csv')),
        ];
    }
}
