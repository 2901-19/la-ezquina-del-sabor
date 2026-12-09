@extends('layouts.app')
@section('title', 'Permisos por rol')
@section('content')
<div class="page-head">
    <div>
        <div class="page-eyebrow">Sistema</div>
        <h1 class="page-title">Permisos por rol</h1>
        <p class="page-sub">Habilita o deshabilita cada acción para cada perfil de usuario</p>
    </div>
    <div class="head-actions">
        <a href="{{ route('sistema.usuarios.index') }}" class="btn-ghost-brand">
            <i class="bi bi-people-fill"></i> Usuarios
        </a>
    </div>
</div>

<ul class="nav nav-tabs permisos-tabs" role="tablist">
    @foreach ($roles as $rol)
        <li class="nav-item" role="presentation">
            <button class="nav-link {{ $loop->first ? 'active' : '' }}"
                    id="tab-rol-{{ $rol->id }}"
                    data-bs-toggle="tab"
                    data-bs-target="#panel-rol-{{ $rol->id }}"
                    type="button"
                    role="tab"
                    aria-controls="panel-rol-{{ $rol->id }}"
                    aria-selected="{{ $loop->first ? 'true' : 'false' }}">
                {{ $rol->nombre }}
                <span class="badge text-bg-light" style="margin-left:6px;">{{ $rol->permisos->count() }}</span>
            </button>
        </li>
    @endforeach
</ul>

<div class="tab-content" style="padding-top:20px;">
    @foreach ($roles as $rol)
        @php
            $asignados = $rol->permisos->pluck('id')->all();
            $esAdmin = $rol->nombre === 'Administrador';
        @endphp
        <div class="tab-pane fade {{ $loop->first ? 'show active' : '' }}"
             id="panel-rol-{{ $rol->id }}"
             role="tabpanel"
             aria-labelledby="tab-rol-{{ $rol->id }}">

            <form class="ajax-form" method="POST" action="{{ route('sistema.permisos.update', $rol) }}">
                @csrf
                @method('PUT')

                <div class="panel">
                    <div class="panel-head">
                        <div class="panel-title">{{ $rol->nombre }}</div>
                        <div class="panel-sub">{{ $rol->descripcion }}</div>
                    </div>
                    <div class="panel-body">
                        @foreach ($permisos as $modulo => $items)
                            <div class="permiso-modulo">
                                <div class="permiso-modulo-title">{{ $modulo }}</div>
                                @foreach ($items as $permiso)
                                    @php
                                        $bloqueado = $esAdmin && $permiso->codigo === 'gestionar_permisos';
                                    @endphp
                                    <div class="switch-row">
                                        <div>
                                            <div class="sw-name">{{ $permiso->descripcion }}</div>
                                            <div class="sw-desc">{{ $permiso->codigo }}</div>
                                        </div>
                                        <label class="switch">
                                            <input type="checkbox"
                                                   name="permisos[]"
                                                   value="{{ $permiso->id }}"
                                                   @checked(in_array($permiso->id, $asignados))
                                                   @disabled($bloqueado)>
                                            <span class="slider"></span>
                                        </label>
                                    </div>
                                @endforeach
                            </div>
                        @endforeach
                    </div>
                    <div class="panel-body" style="border-top:1px solid var(--border);">
                        <button type="submit" class="btn-primary-brand">
                            <i class="bi bi-check2"></i> Guardar permisos de {{ $rol->nombre }}
                        </button>
                        @if ($esAdmin)
                            <p class="help-text" style="margin-top:10px;">
                                El Administrador conserva siempre el permiso para configurar permisos.
                            </p>
                        @endif
                    </div>
                </div>
            </form>
        </div>
    @endforeach
</div>
@endsection
