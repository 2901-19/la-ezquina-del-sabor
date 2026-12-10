@extends('layouts.app')
@section('title', 'Auditoría')
@section('content')
<div class="page-head">
    <div>
        <p class="page-eyebrow">Sistema</p>
        <h1 class="page-title">Auditoría</h1>
        <p class="page-sub">Trazabilidad de las acciones sensibles del sistema</p>
    </div>
</div>

<div class="filter-card">
    <div class="filter-selects">
        <input type="date" id="audDesde" class="input-brand" aria-label="Desde">
        <input type="date" id="audHasta" class="input-brand" aria-label="Hasta">
        <select id="audAccion" class="select-brand" aria-label="Filtrar por acción">
            <option value="">Todas las acciones</option>
            @foreach (\App\Models\Auditoria::query()->distinct()->orderBy('accion')->pluck('accion') as $accion)
                <option value="{{ $accion }}">{{ $accion }}</option>
            @endforeach
        </select>
    </div>
</div>

<div class="table-panel">
    <table class="table display" id="tablaAuditoria" style="width:100%">
        <thead>
            <tr>
                <th>Fecha</th>
                <th>Usuario</th>
                <th>Acción</th>
                <th>Entidad</th>
                <th>ID</th>
                <th>Detalle</th>
            </tr>
        </thead>
    </table>
</div>
@endsection
@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const tabla = initDataTable('tablaAuditoria', '{{ route("sistema.auditoria.data") }}', [
        {data: 'fecha', name: 'fecha'},
        {data: 'usuario_nombre', name: 'usuario_id'},
        {data: 'accion', name: 'accion'},
        {data: 'entidad', name: 'entidad'},
        {data: 'entidad_id', name: 'entidad_id'},
        {data: 'detalle', name: 'detalle', orderable: false, searchable: false}
    ]);

    tabla?.on('preXhr', function (e, settings, data) {
        data.desde = document.getElementById('audDesde').value;
        data.hasta = document.getElementById('audHasta').value;
        data.accion = document.getElementById('audAccion').value;
    });

    ['audDesde', 'audHasta', 'audAccion'].forEach(function (id) {
        document.getElementById(id).addEventListener('change', function () { tabla?.ajax.reload(); });
    });
});
</script>
@endpush
