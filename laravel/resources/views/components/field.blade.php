@props(['name', 'label', 'type' => 'text', 'required' => false, 'error' => '', 'hint' => ''])
<div class="field">
    <label for="f-{{ $name }}">{{ $label }} @if ($required)<span class="req" aria-hidden="true">*</span>@else<small>{{ copy_text('form.optional') }}</small>@endif</label>
    <input id="f-{{ $name }}" name="{{ $name }}" type="{{ $type }}" value="{{ old_text($name) }}" @if ($required) required @endif @if ($error) aria-invalid="true" @endif aria-describedby="e-{{ $name }}" {{ $attributes }}>
    <p class="err" id="e-{{ $name }}">{{ $error }}</p>
</div>
