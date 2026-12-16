{{-- Botones y autoimpresión del ticket. Requiere $imprimir y $usarBluetooth. --}}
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
