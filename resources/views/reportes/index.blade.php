@extends('layouts.app')
@section('title', 'Reportes')
@section('content')
<div class="page-head">
    <div>
        <div class="page-eyebrow">Sistema</div>
        <h1 class="page-title">Reportes</h1>
        <p class="page-sub">Ventas, productos, mermas, créditos e inventario</p>
    </div>
</div>

<div class="filter-card">
    <div class="filter-selects">
        <input type="date" id="repDesde" class="input-brand" aria-label="Desde">
        <input type="date" id="repHasta" class="input-brand" aria-label="Hasta">
        <button class="btn-primary-brand" id="repAplicar"><i class="bi bi-search"></i> Aplicar</button>
    </div>
    <div class="filter-selects">
        <a class="btn-cancel" id="repExcel" href="#"><i class="bi bi-file-earmark-excel"></i> Excel</a>
        <a class="btn-cancel" id="repPdf" href="#"><i class="bi bi-file-earmark-pdf"></i> PDF</a>
    </div>
</div>

<ul class="nav nav-tabs mb-3" role="tablist">
    <li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#repVentas" data-reporte="ventas" type="button">Ventas</button></li>
    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#repProductos" data-reporte="productos" type="button">Productos</button></li>
    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#repMermas" data-reporte="mermas" type="button">Mermas</button></li>
    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#repCreditos" data-reporte="creditos" type="button">Créditos</button></li>
    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#repInventario" data-reporte="inventario" type="button">Inventario</button></li>
</ul>

<div class="tab-content">
    <div class="tab-pane fade show active" id="repVentas">
        <div class="row g-3 mb-3" id="ventasKpis"></div>
        <div class="table-panel">
            <table class="table table-sm">
                <thead><tr><th>Fecha</th><th class="col-num">Comandas</th><th class="col-num">Total USD</th></tr></thead>
                <tbody id="ventasBody"></tbody>
            </table>
        </div>
    </div>

    <div class="tab-pane fade" id="repProductos">
        <div class="table-panel mb-3">
            <table class="table table-sm">
                <thead><tr><th>Producto</th><th class="col-num">Cantidad</th><th class="col-num">Total USD</th></tr></thead>
                <tbody id="productosBody"></tbody>
            </table>
        </div>
        <div class="table-panel">
            <table class="table table-sm">
                <thead><tr><th>Cliente frecuente</th><th class="col-num">Compras</th><th class="col-num">Total USD</th></tr></thead>
                <tbody id="clientesBody"></tbody>
            </table>
        </div>
    </div>

    <div class="tab-pane fade" id="repMermas">
        <div class="row g-3 mb-3" id="mermasKpis"></div>
        <div class="table-panel mb-3">
            <table class="table table-sm">
                <thead><tr><th>Materia prima</th><th class="col-num">Cantidad</th><th class="col-num">Costo USD</th></tr></thead>
                <tbody id="mermasBody"></tbody>
            </table>
        </div>
        <div class="table-panel">
            <table class="table table-sm">
                <thead><tr><th>Fecha</th><th class="col-num">Cantidad</th><th class="col-num">Costo USD</th></tr></thead>
                <tbody id="mermasDiasBody"></tbody>
            </table>
        </div>
    </div>

    <div class="tab-pane fade" id="repCreditos">
        <div class="row g-3 mb-3" id="creditosKpis"></div>
        <div class="table-panel">
            <table class="table table-sm">
                <thead><tr><th>Fecha</th><th>Cliente</th><th class="col-num">Monto</th><th class="col-num">Abonado</th><th class="col-num">Saldo</th><th>Estado</th></tr></thead>
                <tbody id="creditosBody"></tbody>
            </table>
        </div>
    </div>

    <div class="tab-pane fade" id="repInventario">
        <div class="table-panel">
            <table class="table table-sm">
                <thead><tr><th>Materia prima</th><th class="col-num">Stock</th><th class="col-num">Mínimo</th><th class="col-num">Costo</th><th class="col-num">Valor USD</th><th>Estado</th></tr></thead>
                <tbody id="inventarioBody"></tbody>
            </table>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const fmt = (v) => '$ ' + Number(v || 0).toFixed(2).replace('.', ',');
    const hoy = new Date();
    const hace30 = new Date(); hace30.setDate(hace30.getDate() - 30);
    const iso = (d) => d.toISOString().substring(0, 10);

    const desde = document.getElementById('repDesde');
    const hasta = document.getElementById('repHasta');
    desde.value = iso(hace30);
    hasta.value = iso(hoy);

    let reporteActual = 'ventas';

    function query() {
        return '?desde=' + desde.value + '&hasta=' + hasta.value;
    }

    function actualizarExport() {
        document.getElementById('repExcel').href = '/reportes/exportar/' + reporteActual + query() + '&formato=excel';
        document.getElementById('repPdf').href = '/reportes/exportar/' + reporteActual + query() + '&formato=pdf';
    }

    const filas = (body, html, cols) => {
        document.getElementById(body).innerHTML = html || `<tr><td colspan="${cols}" class="text-muted">Sin datos en el período.</td></tr>`;
    };

    async function cargarVentas() {
        const res = await fetch('/reportes/ventas' + query(), {headers: {'Accept': 'application/json'}});
        const {data, comparacion} = await res.json();

        document.getElementById('ventasKpis').innerHTML = `
            <div class="col-md-3"><div class="card-kpi accent"><div class="kpi-label">Ventas</div><div class="kpi-value">${fmt(data.total_usd)}</div><div class="kpi-meta">${data.comandas} comandas</div></div></div>
            <div class="col-md-3"><div class="card-kpi"><div class="kpi-label">Promedio por comanda</div><div class="kpi-value">${fmt(data.promedio_usd)}</div></div></div>
            <div class="col-md-3"><div class="card-kpi"><div class="kpi-label">Variación ventas</div><div class="kpi-value" style="color:${comparacion.ventas_usd.variacion_pct >= 0 ? 'var(--success)' : 'var(--danger)'}">${comparacion.ventas_usd.variacion_pct}%</div><div class="kpi-meta">vs período anterior</div></div></div>
            <div class="col-md-3"><div class="card-kpi"><div class="kpi-label">Comandas</div><div class="kpi-value">${comparacion.comandas.actual}</div><div class="kpi-meta">Antes: ${comparacion.comandas.anterior}</div></div></div>`;

        filas('ventasBody', data.dias.map(d => `<tr><td>${d.fecha}</td><td class="col-num">${d.cantidad}</td><td class="col-num">${fmt(d.total)}</td></tr>`).join(''), 3);
    }

    async function cargarProductos() {
        const res = await fetch('/reportes/productos' + query(), {headers: {'Accept': 'application/json'}});
        const {data, clientes} = await res.json();

        filas('productosBody', data.map(p => `<tr><td>${p.producto}</td><td class="col-num">${p.cantidad}</td><td class="col-num">${fmt(p.total_usd)}</td></tr>`).join(''), 3);
        filas('clientesBody', clientes.map(c => `<tr><td>${c.cliente}</td><td class="col-num">${c.compras}</td><td class="col-num">${fmt(c.total_usd)}</td></tr>`).join(''), 3);
    }

    async function cargarMermas() {
        const res = await fetch('/reportes/mermas' + query(), {headers: {'Accept': 'application/json'}});
        const {data} = await res.json();

        document.getElementById('mermasKpis').innerHTML = `
            <div class="col-md-3"><div class="card-kpi"><div class="kpi-label">Costo total</div><div class="kpi-value">${fmt(data.total_costo)}</div></div></div>
            <div class="col-md-3"><div class="card-kpi"><div class="kpi-label">Cantidad</div><div class="kpi-value">${data.total_cantidad}</div></div></div>`;

        filas('mermasBody', data.materias.map(m => `<tr><td>${m.nombre}</td><td class="col-num">${m.cantidad}</td><td class="col-num">${fmt(m.costo)}</td></tr>`).join(''), 3);
        filas('mermasDiasBody', data.dias.map(d => `<tr><td>${d.fecha}</td><td class="col-num">${d.cantidad}</td><td class="col-num">${fmt(d.costo)}</td></tr>`).join(''), 3);
    }

    async function cargarCreditos() {
        const res = await fetch('/reportes/creditos' + query(), {headers: {'Accept': 'application/json'}});
        const {data} = await res.json();

        document.getElementById('creditosKpis').innerHTML = `
            <div class="col-md-4"><div class="card-kpi"><div class="kpi-label">Otorgado</div><div class="kpi-value">${fmt(data.total_otorgado)}</div></div></div>
            <div class="col-md-4"><div class="card-kpi"><div class="kpi-label">Abonado</div><div class="kpi-value">${fmt(data.total_abonado)}</div></div></div>
            <div class="col-md-4"><div class="card-kpi"><div class="kpi-label">Pendiente</div><div class="kpi-value">${fmt(data.total_pendiente)}</div></div></div>`;

        filas('creditosBody', data.otorgados.map(c => `<tr><td>${c.fecha}</td><td>${c.cliente}</td><td class="col-num">${fmt(c.monto)}</td><td class="col-num">${fmt(c.abonado)}</td><td class="col-num">${fmt(c.saldo)}</td><td>${c.estado}</td></tr>`).join(''), 6);
    }

    async function cargarInventario() {
        const res = await fetch('/reportes/inventario', {headers: {'Accept': 'application/json'}});
        const {data} = await res.json();

        filas('inventarioBody', data.map(i => `<tr><td>${i.materia}</td><td class="col-num">${i.stock}</td><td class="col-num">${i.minimo}</td><td class="col-num">${fmt(i.costo_unitario)}</td><td class="col-num">${fmt(i.valor_usd)}</td><td><span class="stock ${i.estado}">${i.estado}</span></td></tr>`).join(''), 6);
    }

    const cargadores = {ventas: cargarVentas, productos: cargarProductos, mermas: cargarMermas, creditos: cargarCreditos, inventario: cargarInventario};

    function cargar(nombre) {
        reporteActual = nombre;
        actualizarExport();
        cargadores[nombre]?.();
    }

    document.querySelectorAll('[data-reporte]').forEach(btn => {
        btn.addEventListener('click', () => cargar(btn.dataset.reporte));
    });

    document.getElementById('repAplicar')?.addEventListener('click', () => cargar(reporteActual));

    cargar('ventas');
});
</script>
@endpush
