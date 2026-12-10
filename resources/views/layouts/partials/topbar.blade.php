<header class="topbar">
    <div class="topbar-left">
        <button class="btn-jornada" id="hamburger" type="button" onclick="toggleSidebar()">
            <i class="bi bi-list"></i>
        </button>
        <div class="topbar-date" id="todayDate"></div>
    </div>

    @hasSection('page_title')
        <div class="topbar-titles">
            <h1 class="topbar-title">@yield('page_title')</h1>
        </div>
    @endif

    <div class="topbar-right">
        @yield('page_actions')

        @can('permiso', 'configurar')
        <a href="{{ route('sistema.configuracion') }}#tasa" class="tasa-chip" title="Actualizar tasa" style="text-decoration:none;">
            <span class="tasa-label">BCV</span>
            <span id="tasaBcv">{{ $tasaBcv ?? config('negocio.tasa_bcv_fallback') }}</span>
            <i class="bi bi-pencil-square"></i>
        </a>
        @else
        <div class="tasa-chip">
            <span class="tasa-label">BCV</span>
            <span id="tasaBcv">{{ $tasaBcv ?? config('negocio.tasa_bcv_fallback') }}</span>
        </div>
        @endcan

        <div class="work-status open">
            <span class="dot"></span>
            Jornada Abierta
        </div>

        <form action="{{ route('logout') }}" method="POST" style="display:inline">
            @csrf
            <button type="submit" class="icon-btn" title="Cerrar sesión">
                <i class="bi bi-box-arrow-right"></i>
            </button>
        </form>
    </div>
</header>

@hasSection('page_tabs')
    <div class="module-tabs">
        @yield('page_tabs')
    </div>
@endif
