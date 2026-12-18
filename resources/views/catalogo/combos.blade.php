@extends('layouts.app')
@section('title', 'Combos - Catálogo')
@section('page_title', 'Combos')
@section('page_actions')
<a href="{{ route('catalogo.productos.index') }}" class="btn-ghost-brand"><i class="bi bi-box-seam"></i> Productos</a>
<button class="btn-primary-brand" data-bs-toggle="modal" data-bs-target="#modalCombo"><i class="bi bi-plus-lg"></i> Nuevo combo</button>
@endsection
@section('content')
<div class="filter-card">
    <div class="search-box">
        <input type="text" id="buscar" placeholder="Buscar combo…" class="input-brand" aria-label="Buscar combo" />
    </div>
</div>

<div class="table-panel">
    <table class="table display" id="tablaCombos" style="width:100%">
        <thead>
            <tr>
                <th>Nombre</th>
                <th class="col-num">Componentes</th>
                <th class="col-num">Descuento</th>
                <th class="col-num">Precio USD</th>
                <th class="col-num">Precio Bs</th>
                <th>Estado</th>
                <th style="text-align:right">Acciones</th>
            </tr>
        </thead>
    </table>
</div>

<div class="modal fade" id="modalCombo" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl">
        <div class="modal-content modal-surface">
            <form id="formCombo" class="ajax-form" method="POST" action="{{ route('catalogo.combos.store') }}">
                @csrf
                <input type="hidden" name="_method" value="POST">
                <div class="modal-header modal-header-brand">
                    <h5 class="modal-title">Nuevo combo</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="form-grid">
                        <div>
                            <div class="panel" style="margin-bottom:20px;">
                                <div class="panel-head"><div class="panel-title">Datos del combo</div></div>
                                <div class="panel-body">
                                    <div class="field">
                                        <label class="label">Nombre <span class="req">*</span></label>
                                        <input type="text" name="nombre" id="fComboNombre" class="input-brand" required minlength="2" maxlength="255" placeholder="Ej. Combo Esquina">
                                    </div>
                                    <div class="field">
                                        <label class="label">Descuento del combo <span class="req">*</span></label>
                                        <div class="filter-selects">
                                            <select name="tipo_descuento" id="fComboTipoDescuento" class="select-brand">
                                                <option value="porcentaje">Porcentaje (%)</option>
                                                <option value="monto">Monto fijo (USD)</option>
                                            </select>
                                            <div class="input-money">
                                                <span class="pre" id="fComboValorPrefijo">%</span>
                                                <input type="number" name="valor_descuento" id="fComboValorDescuento" class="input-brand padx" step="0.01" min="0" value="0" required>
                                            </div>
                                        </div>
                                        <p class="help-text">Se aplica sobre la suma de los componentes, no sobre el precio de cada uno.</p>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div>
                            <div class="panel">
                                <div class="panel-head"><div class="panel-title">Resumen del precio</div></div>
                                <div class="panel-body">
                                    <div class="calc-box">
                                        <div class="calc-row"><span class="k">Suma componentes:</span><span id="cSumaComponentes" class="v-usd">$ 0,00</span></div>
                                        <div class="calc-row"><span class="k">Descuento:</span><span id="cDescuentoMonto" class="v-usd">$ 0,00</span></div>
                                        <div class="calc-row precio"><span class="k">Precio combo:</span><span id="cPrecioCombo" class="v-usd">$ 0,00</span></div>
                                        <div class="calc-bs accent" id="cPrecioComboBs">Bs 0,00</div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="panel" style="margin-top:20px;">
                        <div class="panel-head">
                            <div class="panel-title">Componentes del combo</div>
                            <button type="button" class="btn-ghost-brand" id="btnAgregarComponente">
                                <i class="bi bi-plus-lg"></i> Agregar componente
                            </button>
                        </div>
                        <div class="panel-body">
                            <table class="table" style="margin-bottom:0;">
                                <thead>
                                    <tr>
                                        <th>Producto</th>
                                        <th style="width:110px;">Cantidad</th>
                                        <th class="col-num" style="width:120px;">Subtotal</th>
                                        <th style="width:48px;"></th>
                                    </tr>
                                </thead>
                                <tbody id="componentesBody"></tbody>
                            </table>
                            <p class="help-text" id="componentesVacio">Agrega al menos un producto al combo.</p>
                        </div>
                    </div>
                </div>
                <div class="modal-footer modal-footer-brand">
                    <button type="button" class="btn-cancel" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn-primary-brand">Guardar combo</button>
                </div>
            </form>
        </div>
    </div>
</div>

<template id="componenteTemplate">
    <tr class="componente-row">
        <td>
            <select class="select-brand input-componente" required>
                <option value="">Selecciona producto</option>
                @foreach($productos as $producto)
                <option value="{{ $producto->id }}" data-precio="{{ $producto->precio_usd }}">{{ $producto->nombre }}</option>
                @endforeach
            </select>
        </td>
        <td>
            <input type="number" class="input-brand input-cantidad" min="1" max="99" step="1" value="1" required>
        </td>
        <td class="col-num subtotal-componente">$ 0,00</td>
        <td>
            <button type="button" class="icon-btn del btn-quitar-componente" title="Quitar">
                <i class="bi bi-trash3"></i>
            </button>
        </td>
    </tr>
</template>
@endsection

@push('scripts')
<script>
var indiceComponente = 0;

function recalcularCombo() {
    var tbody = document.getElementById('componentesBody');
    var filas = tbody ? tbody.querySelectorAll('.componente-row') : [];
    var suma = 0;

    filas.forEach(function (fila) {
        var select = fila.querySelector('.input-componente');
        var cantidad = parseInt(fila.querySelector('.input-cantidad').value, 10) || 0;
        var opcion = select.options[select.selectedIndex];
        var precio = opcion ? parseFloat(opcion.getAttribute('data-precio')) || 0 : 0;
        var subtotal = precio * cantidad;

        fila.querySelector('.subtotal-componente').textContent = '$ ' + subtotal.toFixed(2);
        suma += subtotal;
    });

    var tipo = document.getElementById('fComboTipoDescuento').value;
    var valor = Math.max(parseFloat(document.getElementById('fComboValorDescuento').value) || 0, 0);

    var monto = tipo === 'monto'
        ? Math.min(valor, suma)
        : suma * (Math.min(valor, 100) / 100);
    var total = Math.max(0, suma - monto);

    document.getElementById('cSumaComponentes').textContent = '$ ' + suma.toFixed(2);
    document.getElementById('cDescuentoMonto').textContent = '-$ ' + monto.toFixed(2);
    document.getElementById('cPrecioCombo').textContent = '$ ' + total.toFixed(2);
    document.getElementById('cPrecioComboBs').textContent = 'Bs ' + (total * window.TASA_BCV).toLocaleString('es-VE', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

    var vacio = document.getElementById('componentesVacio');
    if (vacio) vacio.style.display = filas.length ? 'none' : 'block';
}

function actualizarPrefijoDescuento() {
    var tipo = document.getElementById('fComboTipoDescuento').value;
    document.getElementById('fComboValorPrefijo').textContent = tipo === 'monto' ? '$' : '%';
    document.getElementById('fComboValorDescuento').max = tipo === 'monto' ? '' : 100;
}

function agregarComponente(productoId, cantidad) {
    var template = document.getElementById('componenteTemplate');
    var tbody = document.getElementById('componentesBody');
    if (!template || !tbody) return;

    var fila = template.content.firstElementChild.cloneNode(true);
    var select = fila.querySelector('.input-componente');
    var inputCantidad = fila.querySelector('.input-cantidad');

    select.name = 'componentes[' + indiceComponente + '][producto_id]';
    inputCantidad.name = 'componentes[' + indiceComponente + '][cantidad]';
    indiceComponente++;

    if (productoId) select.value = String(productoId);
    if (cantidad) inputCantidad.value = cantidad;

    select.addEventListener('change', recalcularCombo);
    inputCantidad.addEventListener('input', recalcularCombo);
    fila.querySelector('.btn-quitar-componente').addEventListener('click', function () {
        fila.remove();
        recalcularCombo();
    });

    tbody.appendChild(fila);
    recalcularCombo();
}

window.cargarDetalleCombo = function (record) {
    var tbody = document.getElementById('componentesBody');
    if (!tbody) return;

    tbody.innerHTML = '';
    indiceComponente = 0;

    (record.componentes || []).forEach(function (componente) {
        agregarComponente(componente.producto_id, componente.cantidad);
    });

    document.getElementById('fComboTipoDescuento').value = record.tipo_descuento || 'porcentaje';
    document.getElementById('fComboValorDescuento').value = record.valor_descuento || 0;
    actualizarPrefijoDescuento();
    recalcularCombo();
};

document.addEventListener('DOMContentLoaded', function () {
    initDataTable('tablaCombos', '{{ route("catalogo.combos.data") }}', [
        {data:'nombre',name:'nombre'},
        {data:'combo_detalles_count',name:'combo_detalles_count',orderable:false,searchable:false},
        {data:'descuento',name:'descuento',orderable:false,searchable:false},
        {data:'precio_usd',name:'precio_usd'},
        {data:'precio_bs',name:'precio_bs',orderable:false,searchable:false},
        {data:'activo',name:'activo',orderable:false,render:function(d){return renderActivo(d);}},
        {data:'acciones',name:'acciones',orderable:false,searchable:false}
    ]);

    document.getElementById('btnAgregarComponente').addEventListener('click', function () {
        agregarComponente();
    });

    document.getElementById('fComboValorDescuento').addEventListener('input', recalcularCombo);
    document.getElementById('fComboTipoDescuento').addEventListener('change', function () {
        actualizarPrefijoDescuento();
        recalcularCombo();
    });

    document.getElementById('modalCombo').addEventListener('show.bs.modal', function () {
        var form = this.querySelector('.ajax-form');
        var esEdicion = /\d+$/.test(form.getAttribute('action'));

        if (!esEdicion) {
            document.getElementById('componentesBody').innerHTML = '';
            indiceComponente = 0;
            document.getElementById('fComboTipoDescuento').value = 'porcentaje';
            document.getElementById('fComboValorDescuento').value = 0;
            actualizarPrefijoDescuento();
            agregarComponente();
        }
    });
});
</script>
@endpush
