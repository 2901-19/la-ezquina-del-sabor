@extends('layouts.app')
@section('title', 'Impresora')
@section('page_title', 'Impresora')
@section('content')

<div class="row g-3 mb-4">
    <div class="col-sm-6 col-lg">
        <div class="card-kpi {{ $canal['operativo'] ? 'accent' : '' }}">
            <div class="kpi-label"><i class="bi bi-printer"></i> Canal de impresión</div>
            <div class="kpi-value" style="font-size:22px;">{{ $canal['etiqueta'] }}</div>
            <div class="kpi-meta"><span class="kpi-bs">{{ $canal['descripcion'] }}</span></div>
        </div>
    </div>
    <div class="col-sm-6 col-lg">
        <div class="card-kpi">
            <div class="kpi-label"><i class="bi bi-exclamation-triangle"></i> Pendientes</div>
            <div class="kpi-value"><span id="kpiPendientes">{{ $pendientes }}</span> <span class="unit">papeles</span></div>
            <div class="kpi-meta" id="kpiPendientesMeta">{{ $pendientes > 0 ? 'Cocina no los tiene todavía' : 'Nada esperando la impresora' }}</div>
        </div>
    </div>
    <div class="col-sm-6 col-lg">
        <div class="card-kpi">
            <div class="kpi-label"><i class="bi bi-check2-circle"></i> Impresas hoy</div>
            <div class="kpi-value"><span id="kpiImpresas">{{ $impresasHoy }}</span> <span class="unit">de <span id="kpiTotal">{{ $totalHoy }}</span></span></div>
            <div class="kpi-meta">Trabajos registrados hoy en la cola</div>
        </div>
    </div>
</div>

<div class="panel mb-4">
    <div class="panel-head">
        <div class="panel-title">Estado del canal</div>
        <div class="d-flex gap-2 flex-wrap">
            <button type="button" class="btn-ghost-brand" id="btnPrueba">
                <i class="bi bi-file-earmark-text"></i> Ticket de prueba
            </button>
            <button type="button" class="btn-primary-brand" id="btnTodas" @disabled($pendientes === 0)>
                <i class="bi bi-printer-fill"></i> Imprimir todas
                <span class="count">({{ $pendientes }})</span>
            </button>
        </div>
    </div>
    <div class="panel-body">
        @if (! $canal['operativo'])
            <div class="impresora-aviso">
                <i class="bi bi-plug"></i>
                <div>
                    No hay canal de impresión: los tickets se encolarán y quedarán
                    <strong>pendientes</strong> hasta que se defina la impresora.
                    <a href="{{ route('sistema.configuracion') }}#impresora">Configurar impresora</a>.
                </div>
            </div>
        @else
            <div class="impresora-aviso ok">
                <i class="bi bi-check-circle"></i>
                <div>
                    Los tickets se envían a <strong>{{ $canal['descripcion'] }}</strong> en el mismo momento
                    de crear la comanda o cobrar. Si el papel no sale, la fila queda aquí con el motivo.
                </div>
            </div>
        @endif
    </div>
</div>

<div class="filter-card">
    <div class="filter-selects">
        <select id="impPreset" class="select-brand" aria-label="Vista de la cola">
            <option value="pendientes">Pendientes del día</option>
            <option value="historial">Historial completo</option>
        </select>
        <select id="impTipo" class="select-brand" aria-label="Tipo de ticket">
            <option value="">Todos los tickets</option>
            @foreach (\App\Models\Impresion::TIPOS as $tipo)
                <option value="{{ $tipo }}">{{ ucfirst($tipo) }}</option>
            @endforeach
        </select>
        <select id="impEstado" class="select-brand" aria-label="Estado">
            <option value="">Cualquier estado</option>
            @foreach (\App\Models\Impresion::ESTADOS as $estado)
                <option value="{{ $estado }}">{{ ucfirst($estado) }}</option>
            @endforeach
        </select>
        <input type="date" id="impDesde" class="input-brand" aria-label="Desde">
        <input type="date" id="impHasta" class="input-brand" aria-label="Hasta">
    </div>
</div>

<div class="table-panel">
    <table class="table display" id="tablaImpresiones" style="width:100%">
        <thead>
            <tr>
                <th>Creado</th>
                <th>Tipo</th>
                <th>Comanda</th>
                <th>Documento</th>
                <th>Estado</th>
                <th>Intentos</th>
                <th>Canal</th>
                <th>Usuario</th>
                <th>Acciones</th>
            </tr>
        </thead>
    </table>
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const ESTADOS = @json(\App\Models\Impresion::ESTADOS);
    const REINTENTAR = (id) => '{{ url('/impresiones') }}/' + id + '/reintentar';
    const CANCELAR = (id) => '{{ url('/impresiones') }}/' + id + '/cancelar';
    const REIMPRIMIR = (id) => '{{ url('/comandas') }}/' + id + '/reimprimir';
    const PRUEBA = '{{ route('sistema.impresora.prueba') }}';
    const TODAS = '{{ route('impresiones.imprimir-todas') }}';
    const token = document.querySelector('meta[name="csrf-token"]');

    function enviar(url, cuerpo) {
        return fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': token ? token.getAttribute('content') : '',
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: JSON.stringify(cuerpo || {}),
        }).then(function (res) {
            return res.json().catch(function () { return {}; }).then(function (body) {
                return { ok: res.ok, status: res.status, body: body };
            });
        });
    }

    function badge(estado) {
        if (ESTADOS.indexOf(estado) < 0) return '';
        return '<span class="badge-estado ' + estado + '"><span class="dot"></span>' + estado + '</span>';
    }

    // Los filtros van en `ajax.data` (no en `preXhr`): el primer draw se dispara
    // dentro de la inicialización y un handler registrado después ya no lo toma.
    function filtrosDeTabla(d) {
        d.pendientes = document.getElementById('impPreset').value === 'pendientes' ? 1 : 0;
        d.tipo = document.getElementById('impTipo').value;
        d.estado = document.getElementById('impEstado').value;
        d.desde = document.getElementById('impDesde').value;
        d.hasta = document.getElementById('impHasta').value;

        return d;
    }

    const tabla = initDataTable('tablaImpresiones', {
        url: '{{ route('sistema.impresora.data') }}',
        data: filtrosDeTabla
    }, [
        {data: 'created_at', name: 'created_at'},
        {data: 'tipo', name: 'tipo'},
        {data: 'comanda', name: 'comanda_id', orderable: false},
        {data: 'detalle', name: 'detalle', orderable: false, searchable: true},
        {data: 'estado', name: 'estado', render: badge},
        {data: 'intentos', name: 'intentos'},
        {data: 'transporte', name: 'transporte'},
        {data: 'usuario_nombre', name: 'usuario_id', orderable: false, searchable: false},
        {data: 'acciones', name: 'acciones', orderable: false, searchable: false}
    ]);

    if (! tabla) return;

    const filtros = ['impPreset', 'impTipo', 'impEstado', 'impDesde', 'impHasta'];

    filtros.forEach(function (id) {
        document.getElementById(id).addEventListener('change', function () { tabla.ajax.reload(); });
    });

    function recargarCola() {
        tabla.ajax.reload(null, false);

        fetch('{{ route('sistema.impresora.estado') }}', {
            credentials: 'same-origin',
            headers: {'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest'},
        }).then(function (r) { return r.json(); }).then(function (j) {
            document.getElementById('kpiPendientes').textContent = j.pendientes;
            document.getElementById('kpiImpresas').textContent = j.impresasHoy;
            document.getElementById('kpiTotal').textContent = j.totalHoy;
            document.getElementById('kpiPendientesMeta').textContent = j.pendientes > 0
                ? 'Cocina no los tiene todavía'
                : 'Nada esperando la impresora';

            const boton = document.getElementById('btnTodas');
            boton.querySelector('.count').textContent = '(' + j.pendientes + ')';
            boton.disabled = j.pendientes === 0;
        }).catch(function () {});
    }

    document.getElementById('btnPrueba').addEventListener('click', function () {
        const boton = this;
        boton.disabled = true;

        enviar(PRUEBA).then(function (r) {
            boton.disabled = false;
            const estado = (r.body.data && r.body.data.impresion && r.body.data.impresion.estado) || 'error';

            window.Swal.fire({
                icon: estado === 'impresa' ? 'success' : (estado === 'pendiente' ? 'info' : 'error'),
                title: estado === 'impresa' ? 'Ticket de prueba impreso'
                    : (estado === 'pendiente' ? 'Ticket encolado, sin canal' : 'No se pudo imprimir'),
                text: r.body.message || (r.body.errors ? Object.values(r.body.errors).flat().join(' ') : 'Respuesta inesperada.'),
            });
            recargarCola();
        });
    });

    document.getElementById('btnTodas').addEventListener('click', function () {
        const boton = this;
        boton.disabled = true;

        enviar(TODAS).then(function (r) {
            window.Swal.fire({
                icon: r.body.success ? 'success' : 'warning',
                title: r.body.success ? 'Cola vaciada' : 'Terminó con avisos',
                text: r.body.message || '',
            });
            recargarCola();
        });
    });

    document.addEventListener('click', function (evento) {
        const boton = evento.target.closest('[data-act]');
        if (! boton) return;

        const url = boton.dataset.act === 'reintentar' ? REINTENTAR(boton.dataset.id)
            : boton.dataset.act === 'cancelar-impresion' ? CANCELAR(boton.dataset.id)
            : boton.dataset.act === 'reimprimir-fila' ? REIMPRIMIR(boton.dataset.id) : null;

        if (! url) return;

        boton.disabled = true;

        enviar(url).then(function (r) {
            const impresion = r.body.data && r.body.data.impresion;
            const ok = r.ok && r.body.success;
            const motivo = (r.body.errors && Object.values(r.body.errors).flat().join(' ')) || r.body.message || '';

            const estado = impresion ? impresion.estado : null;
            const titulos = {
                impresa: 'Salió por la impresora',
                pendiente: 'Encolado: sin canal de impresión',
                error: 'Sigue sin poder imprimir',
                cancelada: 'Trabajo cancelado',
                rezagado: 'De una jornada cerrada',
            };

            window.Swal.fire({
                icon: ! ok ? 'error' : (! estado || estado === 'impresa' ? 'success' : 'warning'),
                title: ! ok ? 'No se pudo' : (titulos[estado] || 'Listo'),
                text: motivo,
                timer: ok ? 1800 : undefined,
                showConfirmButton: ! ok,
            });

            recargarCola();
        });
    });
});
</script>
@endpush
