{{-- Plain text: nothing here is read as HTML, so nothing is escaped. --}}
طلب جديد {!! $enquiry->reference !!}

{!! $enquiry->name !!} | {!! $enquiry->phone !!} | {!! $enquiry->email !!}
{!! __('site.form.services.'.$enquiry->service, [], 'ar') !!} | {!! __('site.countries.'.$enquiry->country, [], 'ar') !!}

{!! $enquiry->message !!}

{!! panel_url('enquiries/'.$enquiry->id) !!}
