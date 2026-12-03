{{-- Expects: $allPermissions, $rolePermissionDefaults, $selectedPermissions (array), $isCustom (bool), $selectedRole (string|null) --}}
@php
    $groupedPermissions = collect($allPermissions)->groupBy('group', true);
    $selectedPermissions = $selectedPermissions ?? [];
    $isCustom = $isCustom ?? false;
    $isAdminRole = ($selectedRole ?? '') === \App\Models\User::ROLE_ADMIN;
@endphp

<input type="hidden" name="permissions_form_present" value="1">

<div class="card bg-light border mb-3" id="user-permissions-card" style="{{ $isAdminRole ? 'display:none;' : '' }}">
    <div class="card-header bg-white py-2 d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div>
            <div class="fw-semibold text-dark">
                <i class="bi bi-shield-check text-primary me-1"></i> Module Permissions (Checkboxes)
                <span class="badge bg-primary-subtle text-primary border border-primary-subtle ms-2" id="assigned-perm-count">
                    {{ count($selectedPermissions) }} assigned
                </span>
                <span class="badge bg-info-subtle text-info-emphasis border border-info-subtle ms-1 {{ $isCustom ? '' : 'd-none' }}" id="custom-perm-badge">
                    Custom
                </span>
            </div>
            <div class="small text-muted mt-1" id="assigned-perm-summary">
                @php
                    $assignedLabels = collect($selectedPermissions)->map(fn ($k) => $allPermissions[$k]['label'] ?? $k)->all();
                @endphp
                {{ empty($assignedLabels) ? 'No permissions assigned.' : 'Assigned: ' . implode(', ', $assignedLabels) }}
            </div>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-3">
            <div class="form-check mb-0">
                <input class="form-check-input" type="checkbox" name="apply_to_role" value="1" id="apply_to_role">
                <label class="form-check-label small fw-semibold text-secondary" for="apply_to_role">
                    Also update Role matrix
                </label>
            </div>
            <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2" id="js-toggle-all-user-perms">
                Toggle All
            </button>
            <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none" id="js-load-role-defaults">
                Reset to Role Defaults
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
                                    {{ $checked ? 'checked' : '' }} style="cursor: pointer;">
                                <label class="form-check-label small" for="{{ $inputId }}" style="cursor: pointer;">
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
        const card = document.getElementById('user-permissions-card');
        const customBadge = document.getElementById('custom-perm-badge');
        const countBadge = document.getElementById('assigned-perm-count');
        const summaryEl = document.getElementById('assigned-perm-summary');
        const loadDefaultsBtn = document.getElementById('js-load-role-defaults');
        const toggleAllBtn = document.getElementById('js-toggle-all-user-perms');
        const checkboxes = Array.from(document.querySelectorAll('.js-user-perm-checkbox'));
        const roleDefaults = @json($rolePermissionDefaults);
        const permissionLabels = @json(collect($allPermissions)->mapWithKeys(fn ($meta, $k) => [$k => $meta['label']])->all());

        if (!roleSelect || !card) {
            return;
        }

        function updateCustomBadge() {
            const current = checkboxes.filter(cb => cb.checked).map(cb => cb.value).sort();
            if (countBadge) {
                countBadge.textContent = current.length + ' assigned';
            }
            if (summaryEl) {
                const labels = current.map(k => permissionLabels[k] || k);
                summaryEl.textContent = labels.length ? ('Assigned: ' + labels.join(', ')) : 'No permissions assigned.';
            }
            if (!customBadge) return;
            const defaults = (roleDefaults[roleSelect.value] || []).slice().sort();
            const differs = JSON.stringify(defaults) !== JSON.stringify(current);
            customBadge.classList.toggle('d-none', !differs);
        }

        function applyRoleDefaults(roleVal) {
            const perms = roleDefaults[roleVal] || [];
            checkboxes.forEach(function (cb) {
                cb.checked = perms.includes(cb.value);
            });
            updateCustomBadge();
        }

        function syncVisibility() {
            const roleVal = roleSelect.value;
            card.style.display = (roleVal === 'admin') ? 'none' : '';
            updateCustomBadge();
        }

        roleSelect.addEventListener('change', function () {
            applyRoleDefaults(roleSelect.value);
            syncVisibility();
        });

        checkboxes.forEach(function (cb) {
            cb.addEventListener('change', updateCustomBadge);
        });

        if (loadDefaultsBtn) {
            loadDefaultsBtn.addEventListener('click', function () {
                applyRoleDefaults(roleSelect.value);
            });
        }

        if (toggleAllBtn) {
            toggleAllBtn.addEventListener('click', function () {
                const allChecked = checkboxes.length > 0 && checkboxes.every(cb => cb.checked);
                checkboxes.forEach(cb => { cb.checked = !allChecked; });
                updateCustomBadge();
            });
        }

        syncVisibility();
    });
</script>
