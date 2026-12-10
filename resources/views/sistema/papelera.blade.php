@extends('layouts.app')
@section('title', 'Papelera')
@section('page_title', 'Papelera')
@section('content')

<ul class="nav nav-tabs permisos-tabs mb-3" role="tablist">
    @foreach ($tipos as $clave => $tipo)
        <li class="nav-item" role="presentation">
            <button class="nav-link {{ $loop->first ? 'active' : '' }}"
                    id="tab-{{ $clave }}"
                    data-bs-toggle="tab"
                    data-tipo="{{ $clave }}"
                    type="button">
                {{ $tipo['etiqueta'] }}
            </button>
        </li>
    @endforeach
</ul>

<div class="table-panel">
    <table class="table table-sm align-middle">
        <thead>
            <tr>
                <th>Registro</th>
                <th>Detalle</th>
                <th>Eliminado</th>
                <th style="text-align:right">Acciones</th>
            </tr>
        </thead>
        <tbody id="papeleraBody">
            <tr><td colspan="4" class="text-center text-muted py-3">Cargando…</td></tr>
        </tbody>
    </table>
    <div class="d-flex justify-content-between align-items-center mt-3">
        <small class="text-muted" id="papeleraInfo"></small>
        <div>
            <button type="button" class="btn-cancel" id="papeleraAnterior">Anterior</button>
            <button type="button" class="btn-cancel" id="papeleraSiguiente">Siguiente</button>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    let tipoActual = '{{ array_key_first($tipos) }}';
    let pagina = 1;
    const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
    const info = document.getElementById('papeleraInfo');
    const btnAnterior = document.getElementById('papeleraAnterior');
    const btnSiguiente = document.getElementById('papeleraSiguiente');

    async function cargar(tipo, numeroPagina) {
        tipoActual = tipo;
        pagina = numeroPagina || 1;

        const body = document.getElementById('papeleraBody');
        body.innerHTML = '<tr><td colspan="4" class="text-center text-muted py-3">Cargando…</td></tr>';

        const res = await fetch('{{ url('/sistema/papelera') }}/' + tipo + '?page=' + pagina, {headers: {'Accept': 'application/json'}});
        const data = await res.json();

        if (!res.ok || !data.success) {
            body.innerHTML = '<tr><td colspan="4" class="text-center text-danger py-3">No se pudo cargar la papelera.</td></tr>';
            info.textContent = '';
            btnAnterior.disabled = btnSiguiente.disabled = true;
            return;
        }

        const meta = data.meta || {};
        info.textContent = meta.total
            ? `Mostrando ${meta.from}–${meta.to} de ${meta.total}`
            : '';
        btnAnterior.disabled = !meta.current_page || meta.current_page <= 1;
        btnSiguiente.disabled = !meta.last_page || meta.current_page >= meta.last_page;

        if (!data.data.length && meta.total && meta.current_page > meta.last_page) {
            cargar(tipo, meta.last_page);
            return;
        }

        if (!data.data.length) {
            body.innerHTML = '<tr><td colspan="4" class="text-center text-muted py-3">La papelera está vacía.</td></tr>';
            return;
        }

        body.innerHTML = data.data.map(function (r) {
            return `<tr>
                <td class="fw-bold">${r.titulo}</td>
                <td class="text-muted">${r.detalle || '—'}</td>
                <td>${r.fecha || '—'}</td>
                <td class="text-end">
                    @can('permiso', 'restaurar_registro')
                    <button class="btn-cancel btn-restaurar" data-id="${r.id}"><i class="bi bi-arrow-counterclockwise"></i> Restaurar</button>
                    @endcan
                    @can('permiso', 'purgar_registro')
                    <button class="icon-btn del btn-purgar" data-id="${r.id}" title="Eliminar definitivamente"><i class="bi bi-trash3"></i></button>
                    @endcan
                </td>
            </tr>`;
        }).join('');
    }

    document.querySelectorAll('[data-tipo]').forEach(function (tab) {
        tab.addEventListener('shown.bs.tab', function () { cargar(this.dataset.tipo, 1); });
    });

    btnAnterior.addEventListener('click', function () { cargar(tipoActual, pagina - 1); });
    btnSiguiente.addEventListener('click', function () { cargar(tipoActual, pagina + 1); });

    document.getElementById('papeleraBody').addEventListener('click', async function (e) {
        const restaurar = e.target.closest('.btn-restaurar');
        const purgar = e.target.closest('.btn-purgar');

        if (restaurar) {
            const res = await fetch(`{{ url('/sistema/papelera') }}/${tipoActual}/${restaurar.dataset.id}/restaurar`, {
                method: 'POST',
                headers: {'X-CSRF-TOKEN': csrf, 'Accept': 'application/json'},
            });
            const body = await res.json();
            showToast(body.message || (res.ok ? 'Restaurado' : 'No se pudo restaurar'), res.ok ? 'success' : 'error');
            if (res.ok) cargar(tipoActual, pagina);
        }

        if (purgar) {
            const confirmacion = await Swal.fire({
                title: '¿Eliminar definitivamente?',
                text: 'Esta acción no se puede deshacer.',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: 'Sí, eliminar',
                cancelButtonText: 'Cancelar',
            });

            if (!confirmacion.isConfirmed) return;

            const res = await fetch(`{{ url('/sistema/papelera') }}/${tipoActual}/${purgar.dataset.id}`, {
                method: 'DELETE',
                headers: {'X-CSRF-TOKEN': csrf, 'Accept': 'application/json'},
            });
            const body = await res.json();
            showToast(body.message || (res.ok ? 'Eliminado' : 'No se pudo eliminar'), res.ok ? 'success' : 'error');
            if (res.ok) cargar(tipoActual, pagina);
        }
    });

    cargar(tipoActual);
});
</script>
@endpush
