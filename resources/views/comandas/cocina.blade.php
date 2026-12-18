@extends('layouts.app')
@section('title', 'Cocina')
@section('page_title', 'Cocina')
@section('page_tabs')
    @include('comandas._tabs', ['tab' => 'cocina'])
@endsection

@section('page_actions')
<span class="help-text" id="ultimaActualizacion">Actualizando…</span>
<a href="{{ route('comandas.pedidos') }}" class="btn-ghost-brand"><i class="bi bi-journal-text"></i> Pedidos</a>
@endsection
@section('content')
<div class="kanban" id="kanban">
    <section class="kanban-col" data-estado="montar">
        <header class="kanban-col-head kanban-montar">
            <span>Montar</span>
            <span class="kanban-count" data-count="montar">0</span>
        </header>
        <div class="kanban-body" data-col="montar"></div>
    </section>

    <section class="kanban-col" data-estado="entrega">
        <header class="kanban-col-head kanban-entrega">
            <span>Entrega</span>
            <span class="kanban-count" data-count="entrega">0</span>
        </header>
        <div class="kanban-body" data-col="entrega"></div>
    </section>

    <section class="kanban-col" data-estado="cobrar">
        <header class="kanban-col-head kanban-cobrar">
            <span>Cobrar</span>
            <span class="kanban-count" data-count="cobrar">0</span>
        </header>
        <div class="kanban-body" data-col="cobrar"></div>
    </section>
</div>
@endsection

@push('scripts')
<script>
const COCINA_DATA_URL = '{{ route('cocina.data') }}';
const ESTADO_URL = (id) => '{{ url('/comandas') }}/' + id + '/estado';
const REIMPRIMIR_URL = (id) => '{{ url('/comandas') }}/' + id + '/reimprimir';
const ENTREGAR_URL = (comandaId, lineaId) => '{{ url('/comandas') }}/' + comandaId + '/lineas/' + lineaId + '/entregar';

const ETIQUETA_ENTREGA = {
    comer_aqui: 'Comer aquí',
    llevar: 'Llevar',
    delivery: 'Delivery',
};

function csrf() {
    const token = document.querySelector('meta[name="csrf-token"]');

    return token ? token.getAttribute('content') : '';
}

function enviar(url, metodo) {
    return fetch(url, {
        method: metodo,
        credentials: 'same-origin',
        headers: {
            'X-CSRF-TOKEN': csrf(),
            'Accept': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
        },
    }).then((res) => res.json().then((body) => ({ ok: res.ok, body })));
}

function escapar(texto) {
    const div = document.createElement('div');
    div.textContent = texto ?? '';

    return div.innerHTML;
}

function tarjeta(comanda) {
    const numero = String(comanda.numero).padStart(3, '0');
    const lineas = comanda.detalles.map((detalle) => {
        const nota = detalle.nota ? '<span class="kanban-nota">' + escapar(detalle.nota) + '</span>' : '';
        const entregado = detalle.entregado ? '<i class="bi bi-check2-circle" title="Entregado"></i>' : '';
        const accion = detalle.entregado
            ? ''
            : '<button type="button" class="kanban-mini" data-entregar="' + comanda.id + '" data-linea="' + detalle.id + '">Entregar</button>';

        return '<li class="kanban-linea">' +
            '<span class="kanban-cant">' + detalle.cantidad + '×</span>' +
            '<span class="kanban-producto">' + escapar(detalle.producto) +
                '<span class="kanban-tipo">' + (ETIQUETA_ENTREGA[detalle.tipo_entrega] || detalle.tipo_entrega) + '</span>' +
                nota +
            '</span>' +
            '<span class="kanban-linea-accion">' + entregado + accion + '</span>' +
            '</li>';
    }).join('');

    let accionComanda = '';

    if (comanda.estado === 'montar') {
        accionComanda = '<button type="button" class="btn-primary-brand kanban-accion" data-estado-btn="entrega" data-id="' + comanda.id + '">Pasar a entrega</button>';
    } else if (comanda.estado === 'entrega') {
        accionComanda = '<button type="button" class="btn-ghost-brand kanban-accion" data-estado-btn="cobrar" data-id="' + comanda.id + '">Listo para cobrar</button>';
    }

    const telefono = comanda.telefono ? '<div class="kanban-tel"><i class="bi bi-telephone"></i> ' + escapar(comanda.telefono) + '</div>' : '';
    const imprimir = '<a class="kanban-mini" href="{{ url('/comandas') }}/' + comanda.id + '/ticket" target="_blank" rel="noopener" title="Ver comanda"><i class="bi bi-printer"></i></a>'
        + '<button type="button" class="kanban-mini" data-reimprimir="' + comanda.id + '" title="Reimprimir (DUPLICADO)"><i class="bi bi-printer-fill"></i></button>';
    const notas = comanda.notas ? '<div class="kanban-notas">' + escapar(comanda.notas) + '</div>' : '';

    return '<article class="kanban-card">' +
        '<header class="kanban-card-head">' +
            '<span class="kanban-num">#' + numero + '</span>' +
            '<span class="kanban-card-tools">' + imprimir + '<span class="kanban-min">' + comanda.minutos + ' min</span></span>' +
        '</header>' +
        '<div class="kanban-cliente">' + escapar(comanda.cliente) + '</div>' +
        telefono + notas +
        '<ul class="kanban-lineas">' + lineas + '</ul>' +
        accionComanda +
    '</article>';
}

function pintar(comandas) {
    const grupos = { montar: [], entrega: [], cobrar: [] };

    comandas.forEach((comanda) => {
        if (grupos[comanda.estado]) {
            grupos[comanda.estado].push(comanda);
        }
    });

    Object.keys(grupos).forEach((estado) => {
        const contenedor = document.querySelector('[data-col="' + estado + '"]');
        const contador = document.querySelector('[data-count="' + estado + '"]');

        if (contador) {
            contador.textContent = grupos[estado].length;
        }

        if (!contenedor) {
            return;
        }

        contenedor.innerHTML = grupos[estado].length
            ? grupos[estado].map(tarjeta).join('')
            : '<p class="kanban-vacio">Sin comandas</p>';
    });

    const actualizado = document.getElementById('ultimaActualizacion');
    if (actualizado) {
        actualizado.textContent = 'Actualizado ' + new Date().toLocaleTimeString('es-VE');
    }
}

function cargar() {
    fetch(COCINA_DATA_URL, {
        credentials: 'same-origin',
        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
    })
        .then((res) => res.json())
        .then((body) => {
            if (body.success) {
                pintar(body.data);
            }
        })
        .catch(() => {
            const actualizado = document.getElementById('ultimaActualizacion');
            if (actualizado) {
                actualizado.textContent = 'Sin conexión con el servidor';
            }
        });
}

document.addEventListener('click', async (evento) => {
    const botonReimpresion = evento.target.closest('[data-reimprimir]');

    if (botonReimpresion) {
        botonReimpresion.disabled = true;
        const re = await enviar(REIMPRIMIR_URL(botonReimpresion.dataset.reimprimir), 'POST');
        const impresion = re.body.data && re.body.data.impresion;

        if (!re.ok || !re.body.success) {
            Swal.fire({ icon: 'error', title: 'No se pudo reimprimir', text: re.body.message || '' });
        } else if (impresion && impresion.estado !== 'impresa') {
            Swal.fire({ icon: 'warning', title: 'Reimpresión ' + impresion.estado, text: impresion.motivo || '' });
        }

        botonReimpresion.disabled = false;
        return;
    }

    const botonLinea = evento.target.closest('[data-entregar]');

    if (botonLinea) {
        botonLinea.disabled = true;
        const resultado = await enviar(ENTREGAR_URL(botonLinea.dataset.entregar, botonLinea.dataset.linea), 'POST');

        if (!resultado.ok || !resultado.body.success) {
            Swal.fire({ icon: 'error', title: 'Error', text: resultado.body.message || 'No se pudo entregar.' });
            botonLinea.disabled = false;
        }

        cargar();

        return;
    }

    const botonEstado = evento.target.closest('[data-estado-btn]');

    if (botonEstado) {
        botonEstado.disabled = true;
        const resultado = await enviar(ESTADO_URL(botonEstado.dataset.id), 'POST');

        if (resultado.ok && resultado.body.success) {
            const faltantes = resultado.body.data.faltantes_stock || [];

            if (faltantes.length) {
                const detalle = faltantes.map((f) => f.materia_prima + ' (req. ' + f.requerido + ', hay ' + f.disponible + ')').join('<br>');
                Swal.fire({ icon: 'warning', title: 'Stock insuficiente', html: 'La comanda avanzó, pero falta materia prima:<br><small>' + detalle + '</small>' });
            }
        } else {
            const errores = resultado.body.errors ? Object.values(resultado.body.errors).flat().join('<br>') : (resultado.body.message || 'No se pudo mover la comanda.');
            Swal.fire({ icon: 'error', title: 'No se pudo mover', html: errores });
        }

        cargar();

        return;
    }
});

document.addEventListener('DOMContentLoaded', () => {
    cargar();
    setInterval(cargar, 10000);
});
</script>
@endpush
