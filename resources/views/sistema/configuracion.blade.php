@extends('layouts.app')
@section('title', 'Configuración')
@section('page_title', 'Configuración General')
@section('content')
<form id="formConfig" class="ajax-form" method="POST" action="{{ route('sistema.configuracion.update') }}" style="max-width:700px;">
    @csrf

    {{-- Datos del negocio --}}
    <div class="panel" style="margin-bottom:20px;">
        <div class="panel-head"><div class="panel-title">Datos del negocio</div></div>
        <div class="panel-body">
            <div style="margin-bottom:16px;">
                <label class="form-label-brand">Nombre del negocio <span style="color:var(--danger)">*</span></label>
                <input type="text" name="nombre_negocio" class="form-control input-brand" value="{{ $configs['nombre_negocio'] ?? '' }}" required>
            </div>
            <div style="margin-bottom:16px;">
                <label class="form-label-brand">Teléfono</label>
                <input type="text" name="telefono_negocio" class="form-control input-brand" value="{{ $configs['telefono_negocio'] ?? '' }}">
            </div>
            <div style="margin-bottom:16px;">
                <label class="form-label-brand">Dirección</label>
                <input type="text" name="direccion_negocio" class="form-control input-brand" value="{{ $configs['direccion_negocio'] ?? '' }}">
            </div>
            <div style="margin-bottom:16px;">
                <label class="form-label-brand">Ruta del logo</label>
                <input type="text" name="logo_path" class="form-control input-brand" value="{{ $configs['logo_path'] ?? '' }}">
            </div>
        </div>
    </div>

    {{-- Tasa BCV --}}
    <div class="panel" id="tasa" style="margin-bottom:20px;">
        <div class="panel-head"><div class="panel-title">Tasa de cambio</div></div>
        <div class="panel-body">
            <div style="margin-bottom:16px;">
                <label class="form-label-brand">Tasa BCV (Bs/USD) <span style="color:var(--danger)">*</span></label>
                <input type="number" name="tasa_bcv" class="form-control input-brand" value="{{ $configs['tasa_bcv'] ?? config('negocio.tasa_bcv_fallback') }}" step="0.01" min="0" required>
                @if (! empty($configs['tasa_bcv_actualizada_en']))
                    <p class="help-text">Última actualización: {{ \Illuminate\Support\Carbon::parse($configs['tasa_bcv_actualizada_en'])->format('d/m/Y H:i') }}</p>
                @endif
            </div>
        </div>
    </div>

    {{-- Impresora --}}
    <div class="panel" style="margin-bottom:20px;">
        <div class="panel-head"><div class="panel-title">Impresora</div></div>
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

            <div style="margin-bottom:16px;">
                <label class="form-label-brand" for="impresora_activa">Autoimprimir al abrir el ticket (navegador)</label>
                <select name="impresora_activa" id="impresora_activa" class="form-select select-brand">
                    <option value="0" {{ ($configs['impresora_activa'] ?? '0') === '0' ? 'selected' : '' }}>Desactivada</option>
                    <option value="1" {{ ($configs['impresora_activa'] ?? '0') === '1' ? 'selected' : '' }}>Activada</option>
                </select>
            </div>

            <a href="{{ route('sistema.configuracion.ticket-prueba') }}" target="_blank" class="btn-cancel">
                <i class="bi bi-printer"></i> Ver ticket de prueba
            </a>
            <a href="{{ route('sistema.backup') }}" class="btn-cancel" style="margin-left:8px;">
                <i class="bi bi-download"></i> Descargar respaldo
            </a>
        </div>
    </div>


    {{-- Respaldo: imprimir desde este navegador --}}
    <div class="panel" style="margin-bottom:20px;">
        <div class="panel-head"><div class="panel-title">Respaldo: imprimir desde este navegador</div></div>
        <div class="panel-body">
            <p class="help-text" id="btEstado" style="margin-bottom:12px;">Comprobando…</p>
            <div class="filter-selects">
                <button type="button" class="btn-primary-brand" id="btConectar">
                    <i class="bi bi-bluetooth"></i> Conectar Bluetooth (BLE)
                </button>
                <button type="button" class="btn-primary-brand" id="btConectarSerial">
                    <i class="bi bi-usb-serial"></i> Conectar puerto serie
                </button>
                <button type="button" class="btn-cancel" id="btProbar">
                    <i class="bi bi-printer"></i> Imprimir prueba
                </button>
                <button type="button" class="btn-cancel" id="btDesconectar">Desconectar</button>
            </div>
            <p class="help-text" style="margin-top:12px;">
                Requiere Chrome o Edge en el equipo de caja, con el sistema abierto en
                <code>localhost</code> o HTTPS. Para la <strong>MPT-II</strong> (Bluetooth
                clásico, PIN 0000): empareja la impresora en el sistema operativo y pulsa
                <strong>Conectar puerto serie</strong>; en Linux usa
                <code>sudo rfcomm bind 0 DC:0D:51:80:ED:B1</code>, en Windows elige el
                puerto COM que crea el emparejamiento. El botón BLE es para impresoras que
                exponen Bluetooth Low Energy. Si no hay impresora conectada se usa la
                impresión del navegador.
            </p>
        </div>
    </div>

    {{-- Puntos --}}
    <div class="panel" style="margin-bottom:20px;">
        <div class="panel-head"><div class="panel-title">Regla de puntos</div></div>
        <div class="panel-body">
            <div style="margin-bottom:16px;">
                <label class="form-label-brand">Puntos por cada $1 USD (ej. 1 = 1 punto por dólar) <span style="color:var(--danger)">*</span></label>
                <input type="number" name="regla_puntos" class="form-control input-brand" value="{{ $configs['regla_puntos'] ?? '1' }}" min="0" required>
            </div>
            <div style="margin-bottom:16px;">
                <label class="form-label-brand">Valor de cada punto (USD) <span style="color:var(--danger)">*</span></label>
                <input type="number" name="puntos_valor_usd" class="form-control input-brand" value="{{ $configs['puntos_valor_usd'] ?? '0.10' }}" step="0.01" min="0" required>
            </div>
        </div>
    </div>

    {{-- Parámetros de precios --}}
    <div class="panel" style="margin-bottom:20px;">
        <div class="panel-head"><div class="panel-title">Parámetros de precios</div></div>
        <div class="panel-body">
            <div style="margin-bottom:16px;">
                <label class="form-label-brand">Margen de ganancia default (%)</label>
                <input type="number" name="margen_default" class="form-control input-brand"
                    value="{{ isset($configs['params_precios']) ? json_decode($configs['params_precios'], true)['margen_default'] ?? 30 : 30 }}"
                    min="0" max="100" step="0.01" required>
            </div>
        </div>
    </div>

    <button type="submit" class="btn-primary-brand">Guardar configuración</button>
</form>
@endsection

@push('scripts')
@vite('resources/js/impresora.js')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const selector = document.getElementById('impresora_tipo');
    const canales = document.querySelectorAll('.canal-canales');

    function pintarCanal() {
        canales.forEach(function (bloque) {
            bloque.style.display = bloque.dataset.canal === selector.value ? '' : 'none';
        });
    }

    selector.addEventListener('change', pintarCanal);
    pintarCanal();

    const estadoEl = document.getElementById('btEstado');
    if (!estadoEl) return;

    const pruebaUrl = '{{ route('sistema.configuracion.ticket-prueba') }}';

    const pintar = function (evento) {
        const estado = evento?.detail || window.ImpresoraBT.estado();

        if (!estado.disponible) {
            estadoEl.textContent = 'Impresión directa no disponible: usa Chrome o Edge con localhost o HTTPS.';
            return;
        }

        if (estado.conectado) {
            estadoEl.textContent = 'Conectada: ' + (estado.nombre || 'impresora');
        } else if (estado.nombre) {
            estadoEl.textContent = 'Guardada: ' + estado.nombre + ' (sin conexión). Pulsa Conectar.';
        } else {
            estadoEl.textContent = 'Sin impresora conectada.';
        }
    };

    window.addEventListener('impresora:estado', pintar);
    pintar();

    document.getElementById('btConectar').addEventListener('click', async function () {
        this.disabled = true;
        try {
            await window.ImpresoraBT.conectarBluetooth();
            showToast('Impresora conectada.', 'success');
        } catch (error) {
            showToast(error.message, 'error');
        } finally {
            this.disabled = false;
            pintar();
        }
    });

    document.getElementById('btConectarSerial').addEventListener('click', async function () {
        this.disabled = true;
        try {
            await window.ImpresoraBT.conectarSerial();
            showToast('Impresora conectada.', 'success');
        } catch (error) {
            showToast(error.message, 'error');
        } finally {
            this.disabled = false;
            pintar();
        }
    });

    document.getElementById('btProbar').addEventListener('click', async function () {
        try {
            await window.ImpresoraBT.imprimirUrl(pruebaUrl);
            showToast('Ticket enviado a la impresora.', 'success');
        } catch (error) {
            showToast(error.message, 'error');
        }
    });

    document.getElementById('btDesconectar').addEventListener('click', function () {
        window.ImpresoraBT.desconectar();
        pintar();
    });
});
</script>
@endpush
