{{-- Botones y autoimpresión del ticket. Requiere $imprimir y $usarBluetooth. --}}
<div class="acciones">
    <button type="button" onclick="window.print()">Imprimir</button>
    <button type="button" id="btnBluetooth">Bluetooth</button>
</div>

@vite('resources/js/impresora.js')
<script>
document.getElementById('btnBluetooth')?.addEventListener('click', async function () {
    try {
        // imprimirUrlConectar pide `?formato=escpos`: los bytes ya vienen armados.
        await window.ImpresoraBT.imprimirUrlConectar(window.location.href);
    } catch (error) {
        alert(error.message);
    }
});
</script>

@if ($imprimir)
    <script>
    window.addEventListener('load', async function () {
        if ({{ $usarBluetooth ? 'true' : 'false' }} && window.ImpresoraBT?.disponible()) {
            const impreso = await window.ImpresoraBT.autoImprimirUrl(window.location.href);
            if (impreso) return;
        }

        window.print();
    });
    </script>
@endif
