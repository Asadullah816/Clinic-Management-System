<div class="d-none d-print-block text-center mb-3 pb-2 border-bottom">
    <h4 class="mb-0 fw-bold text-primary">{{ \App\Models\Setting::get('clinic_name', config('app.name', 'Dr Badshah Afsar')) }}</h4>
    @if ($address = \App\Models\Setting::get('address'))
        <div class="text-muted small">{{ $address }}</div>
    @endif
    @include('partials.print-clinic-contact')
</div>
