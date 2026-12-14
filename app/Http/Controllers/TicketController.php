<?php

namespace App\Http\Controllers;

use App\Models\Comanda;
use App\Models\Configuracion;
use App\Services\TicketService;
use Illuminate\Http\Request;

class TicketController extends Controller
{
    public function __construct(private TicketService $tickets) {}

    public function cocina(Request $request, Comanda $comanda)
    {
        if ($request->query('formato') === 'texto') {
            return response($this->tickets->textoCocina($comanda), 200)
                ->header('Content-Type', 'text/plain; charset=UTF-8');
        }

        return view('tickets.comanda', [
            'datos' => $this->tickets->comandaCocina($comanda),
            'imprimir' => $request->boolean('imprimir', true),
            'usarBluetooth' => (string) Configuracion::obtener('impresora_activa', '0') === '1',
            'anchoMm' => $this->tickets->anchoMm(),
        ]);
    }

    public function prueba()
    {
        return response($this->tickets->textoPrueba(), 200)
            ->header('Content-Type', 'text/plain; charset=UTF-8');
    }

    public function venta(Request $request, Comanda $comanda)
    {
        if ($request->query('formato') === 'texto') {
            return response($this->tickets->textoVenta($comanda), 200)
                ->header('Content-Type', 'text/plain; charset=UTF-8');
        }

        return view('tickets.venta', [
            'datos' => $this->tickets->ticketVenta($comanda),
            'etiquetaEntrega' => fn (string $tipo) => $this->tickets->etiquetaEntrega($tipo),
            'imprimir' => $request->boolean('imprimir', true),
            'usarBluetooth' => (string) Configuracion::obtener('impresora_activa', '0') === '1',
            'anchoMm' => $this->tickets->anchoMm(),
        ]);
    }
}
