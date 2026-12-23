<?php

namespace App\Filament\Pages;

use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;

class Analytics extends Page
{
    protected static ?string $title = 'زيارات الموقع';

    protected static string|\UnitEnum|null $navigationGroup = 'الشغل اليومي';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static ?int $navigationSort = 4;

    protected static ?string $slug = 'analytics';

    protected string $view = 'filament.analytics';

    public int $days = 30;

    protected function getViewData(): array
    {
        $days = in_array($this->days, [7, 30, 90], true) ? $this->days : 30;
        $from = today()->subDays($days - 1);
        $rows = DB::table('analytics_daily')->where('day', '>=', $from->toDateString());
        $views = (clone $rows)->where('name', 'pageview');
        $byDay = (clone $views)->selectRaw('day, sum(count) as n')->groupBy('day')->pluck('n', 'day');
        $series = collect(range(0, $days - 1))->map(fn ($i) => $from->copy()->addDays($i)->toDateString())->map(fn ($d) => ['day' => $d, 'n' => (int) ($byDay[$d] ?? 0)]);

        return [
            'series' => $series, 'max' => max(1, $series->max('n')), 'total' => $series->sum('n'),
            'pages' => (clone $views)->selectRaw('path, sum(count) as n')->groupBy('path')->orderByDesc('n')->limit(15)->get(),
            'langs' => (clone $views)->selectRaw('lang, sum(count) as n')->groupBy('lang')->pluck('n', 'lang'),
            'events' => (clone $rows)->where('name', '!=', 'pageview')->selectRaw('name, sum(count) as n')->groupBy('name')->orderByDesc('n')->get(),
        ];
    }
}
