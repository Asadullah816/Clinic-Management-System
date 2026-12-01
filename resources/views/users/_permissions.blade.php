{{-- Expects: $allPermissions, $rolePermissionDefaults, $selectedPermissions (array), $isCustom (bool), $selectedRole (string|null) --}}
@php
    $groupedPermissions = collect($allPermissions)->groupBy('group');
    $selectedPermissions = $selectedPermissions ?? [];
    $isCustom = $isCustom ?? false;
    $isAdminRole = ($selectedRole ?? '') === \App\Models\User::ROLE_ADMIN;
@endphp

<input type="hidden" name="permissions_form_present" value="1">

<div class="card bg-light border mb-3" id="user-permissions-card" style="{{ $isAdminRole ? 'display:none;' : '' }}">
    <div class="card-header bg-white py-2 d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div class="form-check form-switch mb-0">
            <input class="form-check-input" type="checkbox" role="switch" id="custom_permissions_enabled"
                name="custom_permissions_enabled" value="1" {{ $isCustom ? 'checked' : '' }}>
            <label class="form-check-label fw-semibold text-dark" for="custom_permissions_enabled">
                Customize Individual Permissions (Checkboxes)
            </label>
        </div>
        <div class="d-flex align-items-center gap-2">
            <span class="small text-muted" id="permissions-mode-hint">
                {{ $isCustom ? 'Custom checkboxes override the role defaults below.' : 'Currently inheriting permissions from selected role.' }}
            </span>
            <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none" id="js-load-role-defaults"
                style="{{ $isCustom ? '' : 'display:none;' }}">
                Load Role Defaults
            </button>
        </div>
    </div>

    <div class="card-body py-3" id="user-permissions-grid">
        <div class="row g-3">
            @foreach ($groupedPermissions as $groupName => $items)
                <div class="col-md-6 col-lg-4">
                    <div class="bg-white border rounded-3 p-3 h-100">
                        <div class="fw-bold small text-uppercase text-primary mb-2 pb-1 border-bottom">
                            {{ $groupName }}
                        </div>
                        @foreach ($items as $permKey => $permMeta)
                            @php
                                $checked = in_array($permKey, $selectedPermissions, true);
                                $inputId = 'user_perm_' . str_replace('.', '_', $permKey);
                            @endphp
                            <div class="form-check mb-2">
                                <input class="form-check-input js-user-perm-checkbox" type="checkbox"
                                    name="permissions[]" value="{{ $permKey }}" id="{{ $inputId }}"
                                    {{ $checked ? 'checked' : '' }}
                                    {{ $isCustom ? '' : 'disabled' }}>
                                <label class="form-check-label small" for="{{ $inputId }}">
                                    <span class="fw-semibold text-dark d-block lh-sm">{{ $permMeta['label'] }}</span>
                                    <span class="text-muted" style="font-size: 0.72rem;">{{ $permMeta['description'] }}</span>
                                </label>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endforeach
        </div>
    </div>
</div>

<script>
    document.addEventListener('DOMContentLoaded', function () {
        const roleSelect = document.getElementById('role');
        const customToggle = document.getElementById('custom_permissions_enabled');
        const card = document.getElementById('user-permissions-card');
        const modeHint = document.getElementById('permissions-mode-hint');
        const loadDefaultsBtn = document.getElementById('js-load-role-defaults');
        const checkboxes = Array.from(document.querySelectorAll('.js-user-perm-checkbox'));
        const roleDefaults = @json($rolePermissionDefaults);

        if (!roleSelect || !customToggle || !card) {
            return;
        }

        function applyRoleDefaults(roleVal) {
            const perms = roleDefaults[roleVal] || [];
            checkboxes.forEach(function (cb) {
                cb.checked = perms.includes(cb.value);
            });
        }

        function syncState() {
            const roleVal = roleSelect.value;
            if (roleVal === 'admin') {
                card.style.display = 'none';
                return;
            }
            card.style.display = '';

            const isCustom = customToggle.checked;
            checkboxes.forEach(function (cb) {
                cb.disabled = !isCustom;
            });
            if (loadDefaultsBtn) {
                loadDefaultsBtn.style.display = isCustom ? '' : 'none';
            }
            if (modeHint) {
                modeHint.textContent = isCustom
                    ? 'Custom checkboxes override the role defaults below.'
                    : 'Currently inheriting permissions from selected role.';
            }
            if (!isCustom) {
                applyRoleDefaults(roleVal);
            }
        }

        customToggle.addEventListener('change', syncState);
        roleSelect.addEventListener('change', function () {
            if (!customToggle.checked) {
                applyRoleDefaults(roleSelect.value);
            }
            syncState();
        });
        if (loadDefaultsBtn) {
            loadDefaultsBtn.addEventListener('click', function () {
                applyRoleDefaults(roleSelect.value);
            });
        }

        syncState();
    });
</script>
