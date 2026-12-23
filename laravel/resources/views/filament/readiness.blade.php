<x-filament-panels::page>
    <div class="rd-tabs">
        @foreach (['todo' => 'ناقصها حاجة', 'gate' => 'من غير موافقة', 'all' => 'الكل'] as $key => $label)
            <button type="button" wire:click="$set('show', '{{ $key }}')" @class(['on' => $show === $key])>{{ $label }} <span>{{ $counts[$key] }}</span></button>
        @endforeach
    </div>

    <div class="rd-panel">
        <table class="rd-table">
            <thead><tr><th>العنصر</th><th>النوع</th><th>الصور</th><th>الموافقة</th><th>الاكتمال</th><th>الناقص</th><th>منشور</th></tr></thead>
            <tbody>
                @forelse ($rows as $row)
                    <tr wire:key="{{ $row['kind'].$row['id'] }}">
                        <td>@if ($row['url'])<a href="{{ $row['url'] }}">{{ $row['name_ar'] ?: $row['name'] }}</a>@else{{ $row['name_ar'] ?: $row['name'] }}@endif<small dir="ltr">{{ $row['name'] }}</small></td>
                        <td>{{ __("admin.{$row['kind']}") }}</td>
                        <td>@if ($row['kind'] === 'project'){{ $row['renders'] }} تصميم، {{ $row['executed'] }} تنفيذ@else{{ $row['photos'] ? 'اللوجو موجود' : 'من غير لوجو' }}@endif</td>
                        <td>{{ __("admin.permission.{$row['permission']}") }}</td>
                        <td>{{ $row['percent'] }}%</td>
                        <td>{{ implode('، ', array_map(fn ($m) => __("admin.missing.{$m}"), $row['missing'])) ?: 'كامل' }}</td>
                        <td>{{ $row['published'] ? 'نعم' : 'لا' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7">لا يوجد عناصر في القائمة دي.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <h2 class="rd-h2">حالة السيرفر</h2>
    <ul class="rd-checks">
        @foreach ($system as $key => $check)
            <li @class(['ok' => $check['ok']])>
                <x-filament::icon :icon="$check['ok'] ? \Filament\Support\Icons\Heroicon::CheckCircle : \Filament\Support\Icons\Heroicon::ExclamationTriangle" />
                <span>{{ __("admin.system.{$key}") }}<small>{{ $check['ok'] ? 'تمام' : ($key === 'virus_scan' ? 'غير مفعّل' : 'محتاج مراجعة') }}{{ $check['detail'] ? ': '.$check['detail'] : '' }}</small></span>
            </li>
        @endforeach
    </ul>
</x-filament-panels::page>
