@extends('layouts.app')
@section('title', 'Configuración')
@section('page_title', 'Configuración General')
@section('content')
<div style="max-width:700px;">
    {{-- Datos del negocio --}}
    <form class="ajax-form" method="POST" action="{{ route('sistema.configuracion.datos-negocio') }}" style="margin-bottom:20px;">
        @csrf
        @method('PUT')
        <div class="panel">
            <div class="panel-head"><div class="panel-title">Datos del negocio</div></div>
            <div class="panel-body">
                <div style="margin-bottom:16px;">
                    <label class="form-label-brand" for="nombre_negocio">Nombre del negocio <span style="color:var(--danger)">*</span></label>
                    <input type="text" id="nombre_negocio" name="nombre_negocio" class="form-control input-brand" value="{{ $configs['nombre_negocio'] ?? '' }}" required>
                </div>
                <div style="margin-bottom:16px;">
                    <label class="form-label-brand" for="telefono_negocio">Teléfono</label>
                    <input type="text" id="telefono_negocio" name="telefono_negocio" class="form-control input-brand" value="{{ $configs['telefono_negocio'] ?? '' }}">
                </div>
                <div style="margin-bottom:16px;">
                    <label class="form-label-brand" for="direccion_negocio">Dirección</label>
                    <input type="text" id="direccion_negocio" name="direccion_negocio" class="form-control input-brand" value="{{ $configs['direccion_negocio'] ?? '' }}">
                </div>
                <button type="submit" class="btn-primary-brand">Guardar datos del negocio</button>
            </div>
        </div>
    </form>

    {{-- Tasa BCV --}}
    <form class="ajax-form" method="POST" action="{{ route('sistema.configuracion.tasa') }}" style="margin-bottom:20px;">
        @csrf
        @method('PUT')
        <div class="panel" id="tasa">
            <div class="panel-head"><div class="panel-title">Tasa de cambio</div></div>
            <div class="panel-body">
                <div class="config-tasa-row">
                    <div class="config-tasa-field">
                        <label class="form-label-brand" for="tasa_bcv">Tasa BCV (Bs/USD) <span style="color:var(--danger)">*</span></label>
                        <input type="number" id="tasa_bcv" name="tasa_bcv" class="form-control input-brand" value="{{ $configs['tasa_bcv'] ?? config('negocio.tasa_bcv_fallback') }}" step="0.01" min="0" required>
                    </div>
                    <button type="submit" class="btn-primary-brand">Actualizar</button>
                </div>
                @if (! empty($configs['tasa_bcv_actualizada_en']))
                    <p class="help-text">Última actualización: {{ \Illuminate\Support\Carbon::parse($configs['tasa_bcv_actualizada_en'])->format('d/m/Y H:i') }}</p>
                @endif
            </div>
        </div>
    </form>

    {{-- Impresora --}}
    <form class="ajax-form" method="POST" action="{{ route('sistema.configuracion.impresora') }}" style="margin-bottom:20px;">
        @csrf
        @method('PUT')
        <div class="panel" id="impresora">
            <div class="panel-head">
                <div class="panel-title">Impresora</div>
                @can('permiso', 'configurar')
                    <a href="{{ route('sistema.impresora') }}" class="btn-ghost-brand btn-sm">
                        <i class="bi bi-list-check"></i> Cola y pruebas
                    </a>
                @endcan
            </div>
            <div class="panel-body">
                <div class="filter-selects">
                    <div style="margin-bottom:16px;">
                        <label class="form-label-brand" for="impresora_tipo">Canal de impresión</label>
                        <select name="impresora_tipo" id="impresora_tipo" class="form-select select-brand">
                            @foreach (['ninguna' => 'Sin impresora (solo pantalla)', 'compartida' => 'Impresora de Windows (compartida)', 'serie' => 'Puerto serie (COM / rfcomm)', 'red' => 'Impresora de red (TCP 9100)'] as $valor => $etiqueta)
                                <option value="{{ $valor }}" {{ ($configs['impresora_tipo'] ?? 'ninguna') === $valor ? 'selected' : '' }}>{{ $etiqueta }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div style="margin-bottom:16px;">
                        <label class="form-label-brand" for="ancho_papel">Ancho del papel</label>
                        <select name="ancho_papel" id="ancho_papel" class="form-select select-brand">
                            <option value="80" {{ ($configs['ancho_papel'] ?? '58') === '80' ? 'selected' : '' }}>80 mm (42 caracteres)</option>
                            <option value="58" {{ ($configs['ancho_papel'] ?? '58') === '58' ? 'selected' : '' }}>58 mm (32 caracteres)</option>
                        </select>
                    </div>
                </div>

                <div class="canal-canales" data-canal="compartida">
                    <div class="filter-selects">
                        <div style="margin-bottom:16px;">
                            <label class="form-label-brand" for="impresora_nombre">Nombre de la impresora compartida</label>
                            <input type="text" id="impresora_nombre" name="impresora_nombre" class="form-control input-brand"
                                placeholder="MPT-II" value="{{ $configs['impresora_nombre'] ?? '' }}">
                        </div>
                        <div style="margin-bottom:16px;">
                            <label class="form-label-brand" for="impresora_equipo">Equipo (opcional)</label>
                            <input type="text" id="impresora_equipo" name="impresora_equipo" class="form-control input-brand"
                                placeholder="localhost" value="{{ $configs['impresora_equipo'] ?? '' }}">
                        </div>
                    </div>
                    <p class="help-text">
                        Instala la impresora en Windows con el driver <code>Generic / Text Only</code> y
                        compártela con un nombre corto, sin espacios. PHP copia el ticket al recurso
                        <code>\\localhost\Nombre</code>: no hace falta Chrome ni emparejamientos.
                    </p>
                </div>

                <div class="canal-canales" data-canal="serie">
                    <div style="margin-bottom:16px;">
                        <label class="form-label-brand" for="impresora_puerto">Puerto serie</label>
                        <input type="text" id="impresora_puerto" name="impresora_puerto" class="form-control input-brand"
                            placeholder="COM3 o /dev/rfcomm0" value="{{ $configs['impresora_puerto'] ?? '' }}">
                    </div>
                    <p class="help-text">
                        Para la <strong>MPT-II por Bluetooth</strong>: empareja (PIN <code>0000</code>) y crea el
                        puerto COM saliente. Por USB, el puerto que muestre el Administrador de dispositivos.
                    </p>
                </div>

                <div class="canal-canales" data-canal="red">
                    <div class="filter-selects">
                        <div style="margin-bottom:16px;">
                            <label class="form-label-brand" for="impresora_host">IP de la impresora</label>
                            <input type="text" id="impresora_host" name="impresora_host" class="form-control input-brand"
                                placeholder="192.168.1.100" value="{{ $configs['impresora_host'] ?? '' }}">
                        </div>
                        <div style="margin-bottom:16px;">
                            <label class="form-label-brand" for="impresora_puerto_red">Puerto raw</label>
                            <input type="number" id="impresora_puerto_red" name="impresora_puerto_red" class="form-control input-brand"
                                value="{{ $configs['impresora_puerto_red'] ?? '9100' }}">
                        </div>
                    </div>
                </div>

                <a href="{{ route('sistema.configuracion.ticket-prueba') }}" target="_blank" class="btn-cancel">
                    <i class="bi bi-printer"></i> Ver ticket de prueba
                </a>
                <a href="{{ route('sistema.backup') }}" class="btn-cancel" style="margin-left:8px;">
                    <i class="bi bi-download"></i> Descargar respaldo
                </a>

                <div style="margin-top:16px;">
                    <button type="submit" class="btn-primary-brand">Guardar impresora</button>
                </div>
            </div>
        </div>
    </form>

    {{-- Parámetros de precios --}}
    <form class="ajax-form" method="POST" action="{{ route('sistema.configuracion.precios') }}" style="margin-bottom:20px;">
        @csrf
        @method('PUT')
        <div class="panel">
            <div class="panel-head"><div class="panel-title">Parámetros de precios</div></div>
            <div class="panel-body">
                <div style="margin-bottom:16px;">
                    <label class="form-label-brand" for="margen_default">Margen de ganancia default (%) <span style="color:var(--danger)">*</span></label>
                    <input type="number" id="margen_default" name="margen_default" class="form-control input-brand"
                        value="{{ isset($configs['params_precios']) ? json_decode($configs['params_precios'], true)['margen_default'] ?? 30 : 30 }}"
                        min="0" max="100" step="0.01" required>
                </div>
                <button type="submit" class="btn-primary-brand">Guardar precios</button>
            </div>
        </div>
    </form>

    {{-- Puntos de fidelización --}}
    <form class="ajax-form" method="POST" action="{{ route('sistema.configuracion.puntos') }}" style="margin-bottom:20px;">
        @csrf
        @method('PUT')
        <div class="panel">
            <div class="panel-head"><div class="panel-title">Puntos de fidelización</div></div>
            <div class="panel-body">
                <div class="field-2col">
                    <div>
                        <label class="form-label-brand" for="regla_puntos">Puntos por cada 1 USD</label>
                        <input type="number" id="regla_puntos" name="regla_puntos" class="form-control input-brand"
                            value="{{ (int) ($configs['regla_puntos'] ?? 1) }}" min="0" step="1" required>
                    </div>
                    <div>
                        <label class="form-label-brand" for="puntos_valor_usd">Valor de 1 punto (USD)</label>
                        <input type="number" id="puntos_valor_usd" name="puntos_valor_usd" class="form-control input-brand"
                            value="{{ $configs['puntos_valor_usd'] ?? '0.10' }}" min="0" step="0.01" required>
                    </div>
                </div>
                <div class="kpi-meta" style="margin:12px 0 16px;">
                    El cliente acumula puntos al pagar y los canjea por descuento en Clientes → Tarjetas.
                </div>
                <button type="submit" class="btn-primary-brand">Guardar puntos</button>
            </div>
        </div>
    </form>
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const selector = document.getElementById('impresora_tipo');
    const canales = document.querySelectorAll('.canal-canales');

    if (!selector) return;

    function pintarCanal() {
        canales.forEach(function (bloque) {
            bloque.style.display = bloque.dataset.canal === selector.value ? '' : 'none';
        });
    }

    selector.addEventListener('change', pintarCanal);
    pintarCanal();
});
</script>
@endpush
