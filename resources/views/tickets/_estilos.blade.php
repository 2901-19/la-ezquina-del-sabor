{{-- Hoja de estilo común de los tickets. $anchoMm: 58 o 80. --}}
<style>
    @page { size: {{ $anchoMm }}mm auto; margin: 3mm; }
    * { box-sizing: border-box; }
    body { width: {{ $anchoMm - 6 }}mm; margin: 0 auto; font-family: "Courier New", ui-monospace, monospace; font-size: 12px; color: #000; }
    .center { text-align: center; }
    .biz { font-size: 14px; font-weight: 700; text-transform: uppercase; }
    .muted { font-size: 11px; }
    .numero { font-size: 18px; font-weight: 700; }
    .sello { font-size: 14px; font-weight: 700; border: 1px solid #000; padding: 2px; }
    .row { display: flex; justify-content: space-between; gap: 6px; }
    hr { border: 0; border-top: 1px dashed #000; margin: 6px 0; }
    hr.fuerte { border-top: 1px solid #000; }
    .bloque { font-weight: 700; margin-top: 4px; text-transform: uppercase; }
    .indent, .nota { padding-left: 10px; }
    .nota { font-style: italic; }
    .tipo { font-size: 10px; text-transform: uppercase; }
    .totales { font-weight: 700; }
    .corte { height: 14mm; }
    .astros { font-weight: 700; letter-spacing: 1px; overflow: hidden; white-space: nowrap; }
    .acciones { margin: 10px auto; text-align: center; }
    .acciones button { font-size: 12px; padding: 6px 12px; }
    @media print { .acciones { display: none; } }
</style>
