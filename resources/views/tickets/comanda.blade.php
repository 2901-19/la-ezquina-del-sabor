<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Comanda #{{ str_pad((string) $datos['numero'], 3, '0', STR_PAD_LEFT) }}</title>
    <style>
        @page { size: {{ $anchoMm }}mm auto; margin: 3mm; }
        * { box-sizing: border-box; }
        body { width: {{ $anchoMm - 6 }}mm; margin: 0 auto; font-family: "Courier New", ui-monospace, monospace; font-size: 12px; color: #000; }
        .center { text-align: center; }
        .biz { font-size: 14px; font-weight: 700; text-transform: uppercase; }
        .muted { font-size: 11px; }
        .row { display: flex; justify-content: space-between; gap: 6px; }
        hr { border: 0; border-top: 1px dashed #000; margin: 6px 0; }
        ul { list-style: none; padding: 0; margin: 0; }
        li { margin-bottom: 4px; }
        .tipo { font-size: 10px; text-transform: uppercase; }
        .nota { font-size: 11px; font-style: italic; padding-left: 10px; }
        .totales { font-weight: 700; }
        .acciones { margin: 10px auto; text-align: center; }
        .acciones button { font-size: 12px; padding: 6px 12px; }
        @media print { .acciones { display: none; } }
    </style>
</head>
<body>
    <div class="center biz">{{ $datos['negocio']['nombre'] }}</div>
    <div class="center muted">COMANDA DE COCINA</div>
    <hr>
    <div class="row"><span>Comanda</span><strong>#{{ str_pad((string) $datos['numero'], 3, '0', STR_PAD_LEFT) }}</strong></div>
    <div class="row"><span>Fecha</span><span>{{ $datos['fecha']?->format('d/m/Y H:i') }}</span></div>
    <div class="row"><span>Cliente</span><span>{{ $datos['cliente'] ?: 'Sin cliente' }}</span></div>
    @if ($datos['telefono'])
        <div class="row"><span>Teléfono</span><span>{{ $datos['telefono'] }}</span></div>
    @endif
    @if ($datos['descripcion'])
        <div class="row"><span>Descripción</span><span>{{ $datos['descripcion'] }}</span></div>
    @endif
    <hr>
    <ul>
        @foreach ($datos['lineas'] as $linea)
            <li>
                <div class="row">
                    <span><strong>{{ $linea['cantidad'] }}×</strong> {{ $linea['producto'] }}</span>
                    <span class="tipo">{{ $linea['tipo_entrega'] === 'comer_aqui' ? 'Aquí' : ucfirst($linea['tipo_entrega']) }}</span>
                </div>
                @if ($linea['nota'])
                    <div class="nota">&gt; {{ $linea['nota'] }}</div>
                @endif
            </li>
        @endforeach
    </ul>
    @if ($datos['notas'])
        <hr>
        <div class="muted"><strong>Notas:</strong> {{ $datos['notas'] }}</div>
    @endif
    <hr>
    <div class="center muted">Preparar en orden de comanda</div>

    <div class="acciones">
        <button type="button" onclick="window.print()">Imprimir</button>
        <button type="button" id="btnBluetooth">Bluetooth</button>
    </div>

    @vite('resources/js/impresora.js')
    <script>
    document.getElementById('btnBluetooth')?.addEventListener('click', async function () {
        const url = new URL(window.location.href);
        url.search = '?formato=texto';

        try {
            await window.ImpresoraBT.imprimirUrlConectar(url.toString());
        } catch (error) {
            alert(error.message);
        }
    });
    </script>

    @if ($imprimir)
        <script>
        window.addEventListener('load', async function () {
            const url = new URL(window.location.href);
            url.search = '?formato=texto';

            if ({{ $usarBluetooth ? 'true' : 'false' }} && window.ImpresoraBT?.disponible()) {
                const impreso = await window.ImpresoraBT.autoImprimirUrl(url.toString());
                if (impreso) return;
            }

            window.print();
        });
        </script>
    @endif
</body>
</html>
