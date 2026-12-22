طلب جديد {{ $enquiry->reference }}

{{ $enquiry->name }} | {{ $enquiry->phone }} | {{ $enquiry->email }}
{{ __('site.form.services.'.$enquiry->service, [], 'ar') }} | {{ __('site.countries.'.$enquiry->country, [], 'ar') }}

{{ $enquiry->message }}

{{ url('/admin/enquiries/'.$enquiry->id) }}
