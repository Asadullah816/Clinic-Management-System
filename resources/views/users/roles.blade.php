@extends('layouts.app')

@section('title', 'Roles & Permissions')

@section('content')

    @php
        $groupedPermissions = collect($permissions)->groupBy('group', true);
    @endphp

    <div class="card shadow-sm">
        <div class="card-header bg-white py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>
                <h5 class="mb-0 fw-bold"><i class="bi bi-shield-lock me-2 text-primary"></i>Roles &amp; Permissions</h5>
                <div class="text-muted small">
                    Assign module permissions dynamically using checkboxes. Changes take effect immediately for all users of each role.
                </div>
            </div>
            <form method="POST" action="{{ route('users.roles.update') }}" class="d-inline"
                onsubmit="return confirm('Reset all roles back to default clinic permissions?');">
                @csrf
                @method('PUT')
                <input type="hidden" name="reset_defaults" value="1">
                <button type="submit" class="btn btn-outline-secondary btn-sm">
                    <i class="bi bi-arrow-counterclockwise me-1"></i> Reset to Defaults
                </button>
            </form>
        </div>

        <div class="card-body">
            <form method="POST" action="{{ route('users.roles.update') }}" id="roles-permissions-form">
                @csrf
                @method('PUT')

                <div class="alert alert-info border-0 py-2 px-3 small d-flex align-items-center mb-3">
                    <i class="bi bi-info-circle-fill me-2 fs-5"></i>
                    <div>
                        <strong>Super Admin</strong> always retains full access to every module. Checking or unchecking permissions below updates all users assigned to each role (while Doctors always remain scoped to their own patients).
                    </div>
                </div>

                <div class="table-responsive">
                    <table class="table table-bordered align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th class="text-start" style="min-width: 260px;">Module / Permission</th>
                                @foreach ($roles as $roleKey => $roleLabel)
                                    <th class="text-center" style="min-width: 135px;">
                                        <div class="fw-bold text-dark">{{ $roleLabel }}</div>
                                        @if ($roleKey !== \App\Models\User::ROLE_ADMIN)
                                            <div class="mt-1">
                                                <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none js-toggle-role-col"
                                                    data-role="{{ $roleKey }}" style="font-size: 0.72rem;">
                                                    Toggle All
                                                </button>
                                            </div>
                                        @else
                                            <span class="badge bg-danger-subtle text-danger mt-1" style="font-size: 0.65rem;">Full Access</span>
                                        @endif
                                    </th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($groupedPermissions as $groupName => $items)
                                <tr class="table-secondary bg-opacity-25">
                                    <td colspan="{{ count($roles) + 1 }}" class="fw-bold small text-uppercase text-secondary py-2">
                                        {{ $groupName }}
                                    </td>
                                </tr>
                                @foreach ($items as $permKey => $permMeta)
                                    <tr>
                                        <td class="text-start">
                                            <div class="fw-semibold text-dark">{{ $permMeta['label'] }}</div>
                                            <div class="text-muted small">{{ $permMeta['description'] }}</div>
                                        </td>
                                        @foreach ($roles as $roleKey => $roleLabel)
                                            @php
                                                $isAdminCol = $roleKey === \App\Models\User::ROLE_ADMIN;
                                                $isChecked = $isAdminCol || in_array($permKey, $rolePermissions[$roleKey] ?? [], true);
                                            @endphp
                                            <td class="text-center">
                                                <div class="form-check d-inline-flex justify-content-center m-0">
                                                    @if ($isAdminCol)
                                                        <input type="checkbox" class="form-check-input" checked disabled
                                                            title="Administrator always has full permissions"
                                                            style="width: 1.2rem; height: 1.2rem;">
                                                    @else
                                                        <input type="checkbox"
                                                            class="form-check-input js-role-checkbox role-col-{{ $roleKey }}"
                                                            name="permissions[{{ $roleKey }}][]"
                                                            value="{{ $permKey }}"
                                                            id="perm_{{ $roleKey }}_{{ str_replace('.', '_', $permKey) }}"
                                                            {{ $isChecked ? 'checked' : '' }}
                                                            style="width: 1.2rem; height: 1.2rem; cursor: pointer;">
                                                    @endif
                                                </div>
                                            </td>
                                        @endforeach
                                    </tr>
                                @endforeach
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="d-flex justify-content-between align-items-center mt-4 pt-3 border-top">
                    <span class="text-muted small">
                        <i class="bi bi-check2-square me-1"></i> Checked boxes grant access to navigation menus, backend routes, and user accounts of that role.
                    </span>
                    <button type="submit" class="btn btn-primary px-4">
                        <i class="bi bi-check-lg me-1"></i> Save Permissions
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            document.querySelectorAll('.js-toggle-role-col').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    const role = btn.getAttribute('data-role');
                    const boxes = Array.from(document.querySelectorAll('.role-col-' + role));
                    const allChecked = boxes.length > 0 && boxes.every(function (cb) { return cb.checked; });
                    boxes.forEach(function (cb) {
                        cb.checked = !allChecked;
                    });
                });
            });
        });
    </script>

@endsection
