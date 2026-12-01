{{-- Expects: $patient (null on create, model on edit) --}}

<div class="mb-3">
    <label class="form-label fw-semibold">Personal Information</label>
    <div class="row">
        <div class="col-md-6 mb-3">
            <label for="first_name" class="form-label">First Name <span class="text-danger">*</span></label>
            <input type="text" id="first_name" name="first_name"
                value="{{ old('first_name', $patient->first_name ?? '') }}"
                class="form-control @error('first_name') is-invalid @enderror" required>
            @error('first_name')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>
        <div class="col-md-6 mb-3">
            <label for="last_name" class="form-label">Last Name <span class="text-danger">*</span></label>
            <input type="text" id="last_name" name="last_name"
                value="{{ old('last_name', $patient->last_name ?? '') }}"
                class="form-control @error('last_name') is-invalid @enderror" required>
            @error('last_name')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>
        <div class="col-md-4 mb-3">
            <label for="gender" class="form-label">Gender <span class="text-danger">*</span></label>
            <select name="gender" id="gender" class="form-select @error('gender') is-invalid @enderror" required>
                <option value="">-- Select --</option>
                @foreach (['male', 'female', 'other'] as $gender)
                    <option value="{{ $gender }}"
                        {{ old('gender', $patient->gender ?? '') === $gender ? 'selected' : '' }}>
                        {{ ucfirst($gender) }}
                    </option>
                @endforeach
            </select>
            @error('gender')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>
        <div class="col-md-4 mb-3">
            <label for="age" class="form-label">Age (Years)</label>
            <input type="number" id="age" name="age" min="0" max="150"
                value="{{ old('age', $patient?->display_age) }}"
                class="form-control @error('age') is-invalid @enderror"
                placeholder="e.g. 28">
            <div class="form-text small" id="age_dob_hint">
                @if (old('age', $patient?->display_age) !== null && old('age', $patient?->display_age) !== '')
                    Est. birth year: {{ now()->subYears((int) old('age', $patient?->display_age))->year }} (auto-calculated)
                @else
                    Date of birth will be auto-calculated from age.
                @endif
            </div>
            @error('age')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
            @error('date_of_birth')
                <div class="invalid-feedback d-block">{{ $message }}</div>
            @enderror
        </div>
        <script>
            document.addEventListener('DOMContentLoaded', function () {
                const ageInput = document.getElementById('age');
                const hintEl = document.getElementById('age_dob_hint');
                if (!ageInput || !hintEl) {
                    return;
                }
                const updateHint = function () {
                    const val = parseInt(ageInput.value, 10);
                    if (!isNaN(val) && val >= 0 && val <= 150) {
                        const birthYear = new Date().getFullYear() - val;
                        hintEl.textContent = 'Est. birth year: ' + birthYear + ' (auto-calculated)';
                    } else {
                        hintEl.textContent = 'Date of birth will be auto-calculated from age.';
                    }
                };
                ageInput.addEventListener('input', updateHint);
            });
        </script>
        <div class="col-md-4 mb-3">
            <label for="occupation" class="form-label">Occupation</label>
            <input type="text" id="occupation" name="occupation"
                value="{{ old('occupation', $patient->occupation ?? '') }}"
                class="form-control @error('occupation') is-invalid @enderror">
            @error('occupation')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>
    </div>
</div>

<div class="mb-3">
    <label class="form-label fw-semibold">Contact Information</label>
    <div class="row">
        <div class="col-md-4 mb-3">
            <label for="phone" class="form-label">Phone <span class="text-danger">*</span></label>
            <input type="text" id="phone" name="phone" value="{{ old('phone', $patient->phone ?? '') }}"
                class="form-control @error('phone') is-invalid @enderror" required>
            @error('phone')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>
        <div class="col-md-4 mb-3">
            <label for="email" class="form-label">Email</label>
            <input type="email" id="email" name="email" value="{{ old('email', $patient->email ?? '') }}"
                class="form-control @error('email') is-invalid @enderror">
            @error('email')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>
        <div class="col-md-4 mb-3">
            <label for="emergency_contact" class="form-label">Emergency Contact</label>
            <input type="text" id="emergency_contact" name="emergency_contact"
                value="{{ old('emergency_contact', $patient->emergency_contact ?? '') }}"
                class="form-control @error('emergency_contact') is-invalid @enderror">
            @error('emergency_contact')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>
        <div class="col-12 mb-3">
            <label for="address" class="form-label">Address</label>
            <textarea id="address" name="address" rows="2" class="form-control @error('address') is-invalid @enderror">{{ old('address', $patient->address ?? '') }}</textarea>
            @error('address')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>
    </div>
</div>

<div class="mb-3">
    <label class="form-label fw-semibold">Medical Information</label>
    <div class="row">
        <div class="col-md-4 mb-3">
            <label for="skin_type" class="form-label">Dental Condition / Notes</label>
            <input type="text" id="skin_type" name="skin_type"
                value="{{ old('skin_type', $patient->skin_type ?? '') }}"
                class="form-control @error('skin_type') is-invalid @enderror"
                placeholder="e.g. Sensitivity, Gingivitis, Normal">
            @error('skin_type')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>
        <div class="col-md-4 mb-3">
            <label for="assigned_doctor_id" class="form-label">Assigned Doctor</label>
            @if (auth()->user()->isDoctor())
                <input type="hidden" name="assigned_doctor_id" value="{{ auth()->id() }}">
                <input type="text" class="form-control bg-light" value="{{ auth()->user()->name }} (You)" readonly>
            @else
                <select name="assigned_doctor_id" id="assigned_doctor_id" class="form-select @error('assigned_doctor_id') is-invalid @enderror">
                    <option value="">-- General / Any Doctor --</option>
                    @if (isset($doctors))
                        @foreach ($doctors as $doc)
                            <option value="{{ $doc->id }}"
                                {{ (string) old('assigned_doctor_id', $patient->assigned_doctor_id ?? '') === (string) $doc->id ? 'selected' : '' }}>
                                {{ $doc->name }} ({{ $doc->role === 'admin' ? 'Super Admin / Lead' : 'Doctor' }})
                            </option>
                        @endforeach
                    @endif
                </select>
            @endif
            @error('assigned_doctor_id')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>
        <div class="col-md-4 mb-3">
            <label for="referred_by" class="form-label">Referred By</label>
            <input type="text" id="referred_by" name="referred_by"
                value="{{ old('referred_by', $patient->referred_by ?? '') }}"
                class="form-control @error('referred_by') is-invalid @enderror">
            @error('referred_by')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>
        <div class="col-md-4 mb-3">
            <label for="status" class="form-label">Status <span class="text-danger">*</span></label>
            <select name="status" id="status" class="form-select @error('status') is-invalid @enderror"
                required>
                <option value="active"
                    {{ old('status', $patient->status ?? 'active') === 'active' ? 'selected' : '' }}>Active</option>
                <option value="inactive"
                    {{ old('status', $patient->status ?? 'active') === 'inactive' ? 'selected' : '' }}>Inactive
                </option>
            </select>
            @error('status')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>
        <div class="col-md-6 mb-3">
            <label for="allergies" class="form-label">Allergies</label>
            <textarea id="allergies" name="allergies" rows="2"
                class="form-control @error('allergies') is-invalid @enderror">{{ old('allergies', $patient->allergies ?? '') }}</textarea>
            @error('allergies')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>
        <div class="col-md-6 mb-3">
            <label for="medical_notes" class="form-label">Medical Notes</label>
            <textarea id="medical_notes" name="medical_notes" rows="2"
                class="form-control @error('medical_notes') is-invalid @enderror">{{ old('medical_notes', $patient->medical_notes ?? '') }}</textarea>
            @error('medical_notes')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>
    </div>
</div>
