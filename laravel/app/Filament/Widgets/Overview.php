<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\ReadinessPage;
use App\Filament\Resources\Clients\ClientResource;
use App\Filament\Resources\Enquiries\EnquiryResource;
use App\Filament\Resources\Projects\ProjectResource;
use App\Models\Client;
use App\Models\Enquiry;
use App\Models\Project;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class Overview extends StatsOverviewWidget
{
    protected ?string $pollingInterval = null;

    protected function getStats(): array
    {
        $projects = Project::where('is_test', false);
        $live = (clone $projects)->where('published', true)->count();
        $stats = [
            Stat::make('مشاريع منشورة', $live.' من '.$projects->count())->description('بدون موافقة: '.(clone $projects)->where('publish_permission', '!=', 'approved')->count())->url(ProjectResource::getUrl()),
            Stat::make('لوجوهات عملاء منشورة', Client::where('published', true)->count().' من '.Client::count())->description('بدون تصريح: '.Client::where('logo_permission', '!=', 'approved')->count())->url(ClientResource::getUrl()),
        ];
        if (auth()->user()->isAdmin()) {
            $overdue = Enquiry::overdue()->count();
            $stats[] = Stat::make('طلبات جديدة', Enquiry::where('status', 'new')->count())->description('مفتوحة: '.Enquiry::whereIn('status', Enquiry::OPEN)->count())->url(EnquiryResource::getUrl());
            $stats[] = Stat::make('متابعات متأخرة', $overdue)->color($overdue ? 'danger' : 'gray')->description($overdue ? 'محتاجة رد' : 'لا يوجد تأخير')->url(EnquiryResource::getUrl(parameters: ['filters' => ['overdue' => ['isActive' => true]]]));
        } else {
            $stats[] = Stat::make('جاهزية الموقع', 'شوف الناقص')->description('مشاريع ولوجوهات ناقصها بيانات أو صور')->url(ReadinessPage::getUrl());
        }

        return $stats;
    }
}
