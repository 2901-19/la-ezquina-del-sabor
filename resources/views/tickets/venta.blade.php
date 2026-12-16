<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Ticket #{{ str_pad((string) $datos['numero'], 3, '0', STR_PAD_LEFT) }}</title>
    <style>
        @page { size: {{ $anchoMm }}mm auto; margin: 3mm; }
        * { box-sizing: border-box; }
        body { width: {{ $anchoMm - 6 }}mm; margin: 0 auto; font-family: "Courier New", ui-monospace, monospace; font-size: 12px; color: #000; }
        .center { text-align: center; }
        .biz { font-size: 14px; font-weight: 700; text-transform: uppercase; }
        .muted { font-size: 11px; }
        .row { display: flex; justify-content: space-between; gap: 6px; }
        hr { border: 0; border-top: 1px dashed #000; margin: 6px 0; }
        .totales .row { font-weight: 700; }
        .acciones { margin: 10px auto; text-align: center; }
        .acciones button { font-size: 12px; padding: 6px 12px; }
        @media print { .acciones { display: none; } }
    </style>
</head>
<body>
    <div class="center biz">{{ $datos['negocio']['nombre'] }}</div>
    @if ($datos['negocio']['direccion'])
        <div class="center muted">{{ $datos['negocio']['direccion'] }}</div>
    @endif
    @if ($datos['negocio']['telefono'])
        <div class="center muted">Tel: {{ $datos['negocio']['telefono'] }}</div>
    @endif
    <hr>
    <div class="row"><span>Ticket</span><strong>#{{ str_pad((string) $datos['numero'], 3, '0', STR_PAD_LEFT) }}</strong></div>
    <div class="row"><span>Fecha</span><span>{{ $datos['fecha']?->format('d/m/Y H:i') }}</span></div>
    <div class="row"><span>Cliente</span><span>{{ $datos['cliente'] ?: 'Sin cliente' }}</span></div>
    <hr>
    @foreach ($datos['lineas'] as $linea)
        <div class="row">
            <span>{{ $linea['cantidad'] }}× {{ $linea['producto'] }}</span>
            <span>$ {{ number_format($linea['subtotal_usd'], 2) }}</span>
        </div>
        <div class="muted" style="padding-left:10px;">{{ $etiquetaEntrega($linea['tipo_entrega']) }}</div>
    @endforeach
    <hr>
    <div class="totales">
        <div class="row"><span>TOTAL USD</span><span>$ {{ number_format($datos['total_usd'], 2) }}</span></div>
        <div class="row"><span>TOTAL Bs</span><span>{{ number_format($datos['total_ve'], 2, ',', '.') }}</span></div>
        <div class="row muted"><span>Tasa BCV</span><span>{{ number_format($datos['tasa'], 2, ',', '.') }}</span></div>
    </div>
    @if (count($datos['pagos']))
        <hr>
        @foreach ($datos['pagos'] as $pago)
            <div class="row"><span>{{ strtoupper($pago['metodo']) }}</span><span>$ {{ number_format($pago['monto_usd'], 2) }}</span></div>
        @endforeach
    @endif
    <hr>
    <div class="center muted">¡Gracias por su compra!</div>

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
