@php
    $role = auth()->user()->role;
    $roleBadgeClass = match($role) {
        'admin' => 'bg-danger-subtle text-danger border border-danger-subtle',
        'accountant' => 'bg-warning-subtle text-warning-emphasis border border-warning-subtle',
        'receptionist' => 'bg-info-subtle text-info-emphasis border border-info-subtle',
        default => 'bg-secondary-subtle text-secondary-emphasis border border-secondary-subtle',
    };
    $initial = strtoupper(substr(auth()->user()->name, 0, 1));
@endphp

<nav class="navbar app-navbar sticky-top mb-3">
    <div class="container-fluid px-1 gap-2 flex-nowrap">

        {{-- Mobile Hamburger --}}
        <button class="btn btn-light btn-sm d-lg-none shadow-sm border d-inline-flex align-items-center justify-content-center flex-shrink-0" type="button" data-bs-toggle="offcanvas"
            data-bs-target="#mobileSidebar" aria-label="Open mobile menu" style="width: 38px; height: 38px; border-radius: 10px; background: #ffffff; color: #0284c7;">
            <i class="bi bi-list fs-4"></i>
        </button>

        {{-- Page Title --}}
        <div class="d-none d-sm-flex align-items-center flex-shrink-0">
            <span class="fs-5 fw-bold text-truncate" style="color: #0f172a; letter-spacing: -0.01em; max-width: 240px;">
                @yield('title', 'Dashboard')
            </span>
        </div>

        {{-- Global Auto-Sync Search Everywhere --}}
        <div class="position-relative flex-grow-1 mx-lg-3" style="max-width: 480px;" id="global-search-wrapper">
            <div class="input-group input-group-sm shadow-sm rounded-pill overflow-hidden border bg-white">
                <span class="input-group-text bg-white border-0 ps-3 text-primary">
                    <i class="bi bi-search" id="global-search-icon"></i>
                </span>
                <input type="text" id="global-search-input" class="form-control border-0 shadow-none ps-1"
                    placeholder="Search everywhere: patient, treatment, mobile, email..."
                    autocomplete="off" aria-label="Global search">
                <button type="button" id="global-search-clear" class="btn btn-link btn-sm text-muted border-0 px-2 d-none" title="Clear search">
                    <i class="bi bi-x-lg"></i>
                </button>
                <span class="input-group-text bg-light border-0 text-muted small d-none d-md-inline-flex pe-3" style="font-size: 0.7rem;">
                    Ctrl+K
                </span>
            </div>

            {{-- Live Results Dropdown --}}
            <div id="global-search-dropdown"
                class="position-absolute start-0 end-0 mt-2 bg-white border rounded-3 shadow-lg d-none"
                style="z-index: 1080; max-height: 72vh; overflow-y: auto;">
            </div>
        </div>

        {{-- Right Controls --}}
        <div class="ms-auto d-flex align-items-center gap-2 flex-shrink-0">
            {{-- User Chip --}}
            <div class="d-flex align-items-center gap-2 px-2 py-1 rounded-pill bg-light border">
                <div class="rounded-circle d-flex align-items-center justify-content-center text-white fw-bold shadow-sm"
                    style="width: 28px; height: 28px; font-size: 0.75rem; background: linear-gradient(135deg, #0284c7 0%, #0369a1 100%);">
                    {{ $initial }}
                </div>
                <div class="d-none d-md-block text-start lh-1 pe-1">
                    <span class="d-block fw-semibold text-dark small" style="font-size: 0.825rem;">{{ auth()->user()->name }}</span>
                    <span class="text-muted text-capitalize" style="font-size: 0.68rem;">{{ $role }}</span>
                </div>
                <span class="badge {{ $roleBadgeClass }} text-capitalize d-md-none" style="font-size: 0.65rem;">
                    {{ $role }}
                </span>
            </div>

            {{-- Logout Button --}}
            <form method="POST" action="{{ route('logout') }}" class="d-inline mb-0">
                @csrf
                <button type="submit" class="btn btn-sm btn-outline-danger d-flex align-items-center gap-1 py-1 px-2"
                    title="Log out">
                    <i class="bi bi-box-arrow-right"></i>
                    <span class="d-none d-sm-inline">Logout</span>
                </button>
            </form>
        </div>
    </div>
</nav>
