<!doctype html>
<html lang="ar" dir="rtl">
<body style="margin:0;background:#f3f3f1;font-family:Tahoma,Arial,sans-serif;color:#26282b">
<div style="max-width:560px;margin:0 auto;padding:24px">
    <h1 style="font-size:20px;margin:0 0 16px">طلب جديد {{ $enquiry->reference }}</h1>
    <table role="presentation" style="width:100%;background:#fff;border-collapse:collapse;font-size:15px">
        @foreach ([
            'الاسم' => $enquiry->name, 'الشركة' => $enquiry->company, 'الهاتف' => $enquiry->phone, 'البريد' => $enquiry->email,
            'وسيلة الرد' => __('site.form.methods.'.$enquiry->contact_method, [], 'ar'),
            'الدولة' => __('site.countries.'.$enquiry->country, [], 'ar'),
            'الخدمة' => __('site.form.services.'.$enquiry->service, [], 'ar'),
            'نوع المشروع' => $enquiry->project_type ? __('site.types.'.$enquiry->project_type, [], 'ar') : '',
            'المساحة' => $enquiry->area_m2 ? $enquiry->area_m2.' م²' : '',
            'المرفقات' => $enquiry->attachments->count() ?: '',
        ] as $label => $value)
            @if ($value !== '' && $value !== null)
                <tr><td style="padding:10px 14px;border-bottom:1px solid #e6e6e2;color:#66686b;white-space:nowrap">{{ $label }}</td><td style="padding:10px 14px;border-bottom:1px solid #e6e6e2">{{ $value }}</td></tr>
            @endif
        @endforeach
    </table>
    @if ($enquiry->message)
        <p style="background:#fff;padding:14px;white-space:pre-line;font-size:15px;line-height:1.7">{{ $enquiry->message }}</p>
    @endif
    <p><a href="{{ url('/admin/enquiries/'.$enquiry->id) }}" style="display:inline-block;background:#26282b;color:#fff;text-decoration:none;padding:12px 20px">افتح الطلب في لوحة التحكم</a></p>
    <p style="color:#66686b;font-size:13px">الملفات المرفقة لا تُرسل بالبريد. افتحها من لوحة التحكم.</p>
</div>
</body>
</html>
