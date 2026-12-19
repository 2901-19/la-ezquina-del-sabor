{{-- Render HTML del DocumentoTicket. El contenido vive solo en App\Services\DocumentoTicket. --}}
@php
    /** @var \App\Services\DocumentoTicket $documento */
@endphp
@foreach ($documento->lineas() as $linea)
    @switch($linea['tipo'])
        @case('sello')
            <div class="center sello">{{ $linea['texto'] }}</div>
            @break

        @case('titulo')
            <div class="center biz">{{ $linea['texto'] }}</div>
            @break

        @case('subtitulo')
            <div class="center muted">{{ $linea['texto'] }}</div>
            @break

        @case('destacado')
            <div class="center numero">{{ $linea['texto'] }}</div>
            @break

        @case('bloque')
            <div class="bloque">&gt;&gt;&gt; {{ $linea['texto'] }}</div>
            @break

        @case('numero')
            <div class="row"><span>{{ $linea['etiqueta'] }}</span><strong>{{ $linea['valor'] }}</strong></div>
            @break

        @case('meta')
            <div class="row"><span>{{ $linea['etiqueta'] }}</span><span>{{ $linea['valor'] }}</span></div>
            @break

        @case('separador')
            @if (($linea['estilo'] ?? 'suave') === 'astros')
                <div class="astros">{{ str_repeat('*', $documento->papel() ?? 32) }}</div>
            @else
                <hr class="{{ $linea['estilo'] }}">
            @endif
            @break

        @case('corte')
            <div class="corte"></div>
            @break

        @case('item')
            <div class="row">
                <span>
                    @if (! empty($linea['negrita']))
                        <strong>@if ($linea['cantidad'] !== null){{ $linea['cantidad'] }}x @endif{{ $linea['texto'] }}</strong>
                    @else
                        @if ($linea['cantidad'] !== null)<strong>{{ $linea['cantidad'] }}x</strong> @endif{{ $linea['texto'] }}
                    @endif
                </span>
                @if ($linea['monto'] !== null)
                    <span>{{ $linea['monto'] }}</span>
                @elseif ($linea['etiqueta'] !== null)
                    <span class="tipo">{{ $linea['etiqueta'] }}</span>
                @endif
            </div>
            @if ($linea['monto'] !== null && $linea['etiqueta'] !== null)
                <div class="muted indent">{{ $linea['etiqueta'] }}</div>
            @endif
            @if ($linea['nota'] !== null)
                <div class="nota">&gt; {{ $linea['nota'] }}</div>
            @endif
            @break

        @case('total')
            <div class="row {{ $linea['destacado'] ? 'totales' : 'muted' }}">
                <span>{{ $linea['etiqueta'] }}</span><span>{{ $linea['valor'] }}</span>
            </div>
            @break

        @case('nota')
            <div class="muted"><strong>{{ $linea['etiqueta'] }}:</strong> {{ $linea['valor'] }}</div>
            @break

        @default
            <div>{{ $linea['texto'] }}</div>
    @endswitch
@endforeach
