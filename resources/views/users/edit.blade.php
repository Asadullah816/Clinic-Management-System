@extends('layouts.app')

@section('title', 'Edit User')

@section('content')

    @php $isSelf = $user->id === auth()->id(); @endphp

    <div class="card shadow-sm">
        <div class="card-header bg-white py-3">
            <h5 class="mb-0">Edit User: {{ $user->name }}</h5>
        </div>

        <div class="card-body">
            <form method="POST" action="{{ route('users.update', $user) }}">
                @csrf
                @method('PUT')

                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label for="name" class="form-label">Name <span class="text-danger">*</span></label>
                        <input type="text" id="name" name="name" value="{{ old('name', $user->name) }}"
                            class="form-control @error('name') is-invalid @enderror" required>
                        @error('name')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="col-md-6 mb-3">
                        <label for="email" class="form-label">Email <span class="text-danger">*</span></label>
                        <input type="email" id="email" name="email" value="{{ old('email', $user->email) }}"
                            class="form-control @error('email') is-invalid @enderror" required>
                        @error('email')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>
                </div>

                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label for="password" class="form-label">Password</label>
                        <input type="password" id="password" name="password"
                            class="form-control @error('password') is-invalid @enderror">
                        <div class="form-text">Leave blank to keep the current password. Minimum 8 characters if changing.</div>
                        @error('password')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="col-md-6 mb-3">
                        <label for="role" class="form-label">Role <span class="text-danger">*</span></label>
                        @if ($isSelf)
                            <input type="hidden" name="role" value="{{ $user->role }}">
                        @endif
                        <select name="role" id="role" class="form-select @error('role') is-invalid @enderror"
                            {{ $isSelf ? 'disabled' : 'required' }}>
                            @foreach ($roles as $roleValue => $roleLabel)
                                <option value="{{ $roleValue }}"
                                    {{ old('role', $user->role) === $roleValue ? 'selected' : '' }}>
                                    {{ $roleLabel }}
                                </option>
                            @endforeach
                        </select>
                        @if ($isSelf)
                            <div class="form-text">You cannot change your own role.</div>
                        @endif
                        @error('role')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>
                </div>

                @if (! $isSelf)
                    @include('users._permissions', [
                        'allPermissions' => $allPermissions,
                        'rolePermissionDefaults' => $rolePermissionDefaults,
                        'selectedRole' => old('role', $user->role),
                        'isCustom' => (bool) old('custom_permissions_enabled', is_array($user->permissions)),
                        'selectedPermissions' => old('permissions', $user->effectivePermissions()),
                    ])
                @endif

                <div class="d-flex gap-2">
                    <button type="submit" class="btn btn-primary">
                        <i class="bi bi-check-lg me-1"></i> Update User
                    </button>
                    <a href="{{ route('users.index') }}" class="btn btn-outline-secondary">Cancel</a>
                </div>
            </form>
        </div>
    </div>

@endsection
