<?php

namespace App\Filament\Pages;

use App\Filament\Widgets\Overview;
use App\Filament\Widgets\RecentEnquiries;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Support\Icons\Heroicon;

class Dashboard extends BaseDashboard
{
    protected static ?string $title = 'الرئيسية';

    protected static ?string $navigationLabel = 'الرئيسية';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedHome;

    public function getWidgets(): array
    {
        return [Overview::class, RecentEnquiries::class];
    }

    public function getColumns(): int|array
    {
        return 1;
    }
}
