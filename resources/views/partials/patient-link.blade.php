@if ($patient && ! $patient->trashed())
    <a href="{{ route('patients.show', $patient) }}" class="{{ $class ?? 'text-decoration-none' }}">
        {{ $patient->full_name }}
    </a>
@elseif ($patient)
    <span class="text-muted">
        {{ $patient->full_name }}
        <span class="badge bg-secondary-subtle text-secondary border ms-1" style="font-size: 0.65rem;">Deleted</span>
    </span>
@else
    <span class="text-muted fst-italic">Deleted Patient</span>
@endif
