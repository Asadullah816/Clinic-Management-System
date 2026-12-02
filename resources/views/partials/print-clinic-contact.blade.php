@php
    $clinicPhone = \App\Models\Setting::get('phone', '03489030035');
    $clinicCell = \App\Models\Setting::get('cell_no');
    $clinicWhatsapp = \App\Models\Setting::get('whatsapp_number');
    $contactParts = array_filter([
        $clinicPhone ? 'Ph: '.$clinicPhone : null,
        $clinicCell ? 'Cell: '.$clinicCell : null,
        $clinicWhatsapp ? 'WhatsApp: '.$clinicWhatsapp : null,
    ]);
@endphp
@if (! empty($contactParts))
    <div class="{{ $class ?? 'text-muted small' }}" @if (! empty($style)) style="{{ $style }}" @endif>
        {{ implode(' | ', $contactParts) }}
    </div>
@endif
