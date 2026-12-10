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
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    let tipoActual = '{{ array_key_first($tipos) }}';
    const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');

    async function cargar(tipo) {
        tipoActual = tipo;
        const body = document.getElementById('papeleraBody');
        body.innerHTML = '<tr><td colspan="4" class="text-center text-muted py-3">Cargando…</td></tr>';

        const res = await fetch('{{ url('/sistema/papelera') }}/' + tipo, {headers: {'Accept': 'application/json'}});
        const data = await res.json();

        if (!res.ok || !data.success) {
            body.innerHTML = '<tr><td colspan="4" class="text-center text-danger py-3">No se pudo cargar la papelera.</td></tr>';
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
        tab.addEventListener('shown.bs.tab', function () { cargar(this.dataset.tipo); });
    });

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
            if (res.ok) cargar(tipoActual);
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
            if (res.ok) cargar(tipoActual);
        }
    });

    cargar(tipoActual);
});
</script>
@endpush
