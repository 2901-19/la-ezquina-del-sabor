@php
    $tabActiva = $tab ?? 'pedidos';
    $estado = $estado ?? request()->query('estado', '');
@endphp
<nav class="nav nav-tabs permisos-tabs" aria-label="Secciones de comandas">
    <a href="{{ route('comandas.index') }}" class="nav-link {{ $tabActiva === 'nuevo' ? 'active' : '' }}">
        <i class="bi bi-plus-lg"></i> Nuevo
    </a>
    <a href="{{ route('comandas.pedidos') }}" class="nav-link {{ $tabActiva === 'pedidos' ? 'active' : '' }}">
        <i class="bi bi-journal-text"></i> Pedidos
    </a>
    <a href="{{ route('cocina.index') }}" class="nav-link {{ $tabActiva === 'cocina' ? 'active' : '' }}">
        <i class="bi bi-chef-hat"></i> Cocina
    </a>
    <a href="{{ route('comandas.pedidos', ['estado' => 'cerrada']) }}" class="nav-link {{ $tabActiva === 'historial' ? 'active' : '' }}">
        <i class="bi bi-receipt"></i> Historial
    </a>
</nav>
