<?php

namespace App\Http\Controllers;

use App\Models\Comanda;
use App\Models\Configuracion;
use App\Services\DocumentoTicket;
use App\Services\TicketService;
use Illuminate\Http\Request;

class TicketController extends Controller
{
    public function __construct(private TicketService $tickets) {}

    public function cocina(Request $request, Comanda $comanda)
    {
        $documento = $this->tickets->documentoCocina($comanda);
        $binario = $this->respuestaFormato($request, $documento, 'comanda-'.$this->tickets->numero($comanda));

        if ($binario !== null) {
            return $binario;
        }

        return view('tickets.comanda', [
            'documento' => $documento,
            'numero' => $this->tickets->numero($comanda),
            'imprimir' => $request->boolean('imprimir', true),
            'usarBluetooth' => (string) Configuracion::obtener('impresora_activa', '0') === '1',
            'anchoMm' => $this->tickets->anchoMm(),
        ]);
    }

    public function prueba(Request $request)
    {
        $documento = $this->tickets->documentoPrueba();
        $binario = $this->respuestaFormato($request, $documento, 'prueba');

        if ($binario !== null) {
            return $binario;
        }

        return response($this->tickets->textoDocumento($documento), 200)
            ->header('Content-Type', 'text/plain; charset=UTF-8');
    }

    public function venta(Request $request, Comanda $comanda)
    {
        $documento = $this->tickets->documentoVenta($comanda);
        $binario = $this->respuestaFormato($request, $documento, 'venta-'.$this->tickets->numero($comanda));

        if ($binario !== null) {
            return $binario;
        }

        return view('tickets.venta', [
            'documento' => $documento,
            'numero' => $this->tickets->numero($comanda),
            'imprimir' => $request->boolean('imprimir', true),
            'usarBluetooth' => (string) Configuracion::obtener('impresora_activa', '0') === '1',
            'anchoMm' => $this->tickets->anchoMm(),
        ]);
    }

    /**
     * `?formato=texto` para leer el ticket y `?formato=escpos` para imprimirlo.
     * El navegador manda los bytes tal cual: el único que sabe de negritas y de
     * tablas de códigos es el servidor.
     */
    private function respuestaFormato(Request $request, DocumentoTicket $documento, string $archivo)
    {
        $formato = (string) $request->query('formato', '');

        if (! in_array($formato, ['texto', 'escpos'], true)) {
            return null;
        }

        $contenido = $formato === 'escpos'
            ? $this->tickets->escposDocumento($documento)
            : $this->tickets->textoDocumento($documento);

        $respuesta = response($contenido, 200)->header(
            'Content-Type',
            $formato === 'escpos' ? 'application/octet-stream' : 'text/plain; charset=UTF-8',
        );

        return $formato === 'escpos'
            ? $respuesta->header('Content-Disposition', "attachment; filename={$archivo}.bin")
            : $respuesta;
    }
}
