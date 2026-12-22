<!doctype html>
<html lang="ar" dir="rtl">
<body style="margin:0;background:#f3f3f1;font-family:Tahoma,Arial,sans-serif;color:#26282b">
<div style="max-width:560px;margin:0 auto;padding:24px;font-size:15px;line-height:1.7">
    @foreach (['طلبات آخر 24 ساعة' => $new, 'متابعات متأخرة' => $overdue] as $title => $rows)
        @if ($rows->isNotEmpty())
            <h2 style="font-size:18px;margin:20px 0 8px">{{ $title }} ({{ $rows->count() }})</h2>
            @foreach ($rows as $e)
                <p style="background:#fff;padding:12px 14px;margin:0 0 6px"><a href="{{ url('/admin/enquiries/'.$e->id) }}" style="color:#26282b">{{ $e->reference }}</a> {{ $e->name }}، {{ __('site.form.services.'.$e->service, [], 'ar') }}@if ($e->next_follow_up)، متابعة {{ $e->next_follow_up->format('Y-m-d') }}@endif</p>
            @endforeach
        @endif
    @endforeach
</div>
</body>
</html>
