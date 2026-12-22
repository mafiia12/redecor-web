<x-filament-panels::page>
    <div class="rd-tabs">
        @foreach ([7 => 'آخر 7 أيام', 30 => 'آخر 30 يوم', 90 => 'آخر 90 يوم'] as $n => $label)
            <button type="button" wire:click="$set('days', {{ $n }})" @class(['on' => $days === $n])>{{ $label }}</button>
        @endforeach
    </div>

    <div class="rd-panel rd-pad">
        <p class="rd-note"><strong>{{ number_format($total) }}</strong> مشاهدة صفحة. العد من غير Cookies ومن غير أي بيانات عن الزوار.</p>
        <div class="rd-bars" dir="ltr" role="img" aria-label="المشاهدات في كل يوم">
            @foreach ($series as $d)
                <span style="height: {{ round(100 * $d['n'] / $max, 1) }}%" title="{{ $d['day'] }}: {{ $d['n'] }}"></span>
            @endforeach
        </div>
        <div class="rd-axis" dir="ltr"><span>{{ $series->first()['day'] }}</span><span>{{ $series->last()['day'] }}</span></div>
    </div>

    <div class="rd-two">
        <div class="rd-panel">
            <table class="rd-table">
                <thead><tr><th>الصفحة</th><th>المشاهدات</th></tr></thead>
                <tbody>
                    @forelse ($pages as $p)<tr><td dir="ltr">{{ $p->path }}</td><td>{{ number_format($p->n) }}</td></tr>@empty<tr><td colspan="2">لا توجد زيارات مسجلة.</td></tr>@endforelse
                </tbody>
            </table>
        </div>
        <div class="rd-panel">
            <table class="rd-table">
                <thead><tr><th>اللغة والحركات</th><th>العدد</th></tr></thead>
                <tbody>
                    @foreach (['ar' => 'النسخة العربية', 'en' => 'النسخة الإنجليزية'] as $l => $label)<tr><td>{{ $label }}</td><td>{{ number_format($langs[$l] ?? 0) }}</td></tr>@endforeach
                    @foreach ($events as $e)<tr><td>{{ __("admin.hit.{$e->name}") }}</td><td>{{ number_format($e->n) }}</td></tr>@endforeach
                </tbody>
            </table>
        </div>
    </div>
</x-filament-panels::page>
