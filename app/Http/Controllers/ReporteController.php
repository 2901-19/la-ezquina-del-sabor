<?php

namespace App\Http\Controllers;

use App\Exports\ReporteExport;
use App\Reports\PdfReporte;
use App\Services\ReporteService;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;

class ReporteController extends Controller
{
    public function index()
    {
        return view('reportes.index');
    }

    public function ventas(Request $request, ReporteService $reportes)
    {
        [$desde, $hasta] = $this->rango($request);

        return response()->json([
            'success' => true,
            'desde' => $desde,
            'hasta' => $hasta,
            'data' => $reportes->obtenerVentasPeriodo($desde, $hasta),
            'comparacion' => $reportes->comparacion($desde, $hasta),
        ]);
    }

    public function productos(Request $request, ReporteService $reportes)
    {
        [$desde, $hasta] = $this->rango($request);

        return response()->json([
            'success' => true,
            'desde' => $desde,
            'hasta' => $hasta,
            'data' => $reportes->topProductos($desde, $hasta),
            'clientes' => $reportes->clientesFrecuentes($desde, $hasta),
        ]);
    }

    public function mermas(Request $request, ReporteService $reportes)
    {
        [$desde, $hasta] = $this->rango($request);

        return response()->json([
            'success' => true,
            'desde' => $desde,
            'hasta' => $hasta,
            'data' => $reportes->mermasPorPeriodo($desde, $hasta),
        ]);
    }

    public function creditos(Request $request, ReporteService $reportes)
    {
        [$desde, $hasta] = $this->rango($request);

        return response()->json([
            'success' => true,
            'desde' => $desde,
            'hasta' => $hasta,
            'data' => $reportes->creditosPorPeriodo($desde, $hasta),
        ]);
    }

    public function inventario(ReporteService $reportes)
    {
        return response()->json(['success' => true, 'data' => $reportes->inventarioValorizado()]);
    }

    /**
     * Exporta el reporte en Excel o PDF (contenido real, no stub).
     */
    public function exportar(Request $request, string $tipo, ReporteService $reportes)
    {
        [$desde, $hasta] = $this->rango($request);
        $formato = $request->string('formato', 'excel')->toString();

        [$titulo, $cabeceras, $filas] = $this->datos($tipo, $desde, $hasta, $reportes);

        if ($formato === 'pdf') {
            $pdf = (new PdfReporte($titulo, $cabeceras, $filas))->generar();
            $nombre = $tipo.'-'.$desde.'-'.$hasta.'.pdf';

            return response($pdf, 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="'.$nombre.'"',
            ]);
        }

        return Excel::download(
            new ReporteExport($titulo, $cabeceras, $filas),
            $tipo.'-'.$desde.'-'.$hasta.'.xlsx'
        );
    }

    /**
     * @return array{0: string, 1: string, 2: array<int, string>, 3: array<int, array<int, mixed>>}
     */
    private function datos(string $tipo, string $desde, string $hasta, ReporteService $reportes): array
    {
        return match ($tipo) {
            'ventas' => (function () use ($desde, $hasta, $reportes) {
                $data = $reportes->obtenerVentasPeriodo($desde, $hasta);

                return [
                    'Reporte de ventas',
                    ['Fecha', 'Comandas', 'Total USD'],
                    array_map(fn ($d) => [$d['fecha'], $d['cantidad'], number_format($d['total'], 2, '.', '')], $data['dias']),
                ];
            })(),
            'productos' => (function () use ($desde, $hasta, $reportes) {
                return [
                    'Productos más vendidos',
                    ['Producto', 'Cantidad', 'Total USD'],
                    array_map(fn ($p) => [$p['producto'], $p['cantidad'], number_format($p['total_usd'], 2, '.', '')], $reportes->topProductos($desde, $hasta)),
                ];
            })(),
            'clientes' => (function () use ($desde, $hasta, $reportes) {
                return [
                    'Clientes frecuentes',
                    ['Cliente', 'Compras', 'Total USD'],
                    array_map(fn ($c) => [$c['cliente'], $c['compras'], number_format($c['total_usd'], 2, '.', '')], $reportes->clientesFrecuentes($desde, $hasta)),
                ];
            })(),
            'mermas' => (function () use ($desde, $hasta, $reportes) {
                $data = $reportes->mermasPorPeriodo($desde, $hasta);

                return [
                    'Mermas del período',
                    ['Materia prima', 'Cantidad', 'Costo USD'],
                    array_map(fn ($m) => [$m['nombre'], $m['cantidad'], number_format($m['costo'], 2, '.', '')], $data['materias']),
                ];
            })(),
            'creditos' => (function () use ($desde, $hasta, $reportes) {
                $data = $reportes->creditosPorPeriodo($desde, $hasta);

                return [
                    'Créditos del período',
                    ['Fecha', 'Cliente', 'Monto', 'Abonado', 'Saldo', 'Estado'],
                    array_map(fn ($c) => [$c['fecha'], $c['cliente'], number_format($c['monto'], 2, '.', ''), number_format($c['abonado'], 2, '.', ''), number_format($c['saldo'], 2, '.', ''), $c['estado']], $data['otorgados']),
                ];
            })(),
            'inventario' => [
                'Inventario valorizado',
                ['Materia prima', 'Stock', 'Mínimo', 'Costo unitario', 'Valor USD', 'Estado'],
                array_map(fn ($i) => [$i['materia'], $i['stock'], $i['minimo'], number_format($i['costo_unitario'], 2, '.', ''), number_format($i['valor_usd'], 2, '.', ''), $i['estado']], $reportes->inventarioValorizado()),
            ],
            default => abort(404, 'Reporte no encontrado.'),
        };
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function rango(Request $request): array
    {
        $validated = $request->validate([
            'desde' => 'nullable|date',
            'hasta' => 'nullable|date|after_or_equal:desde',
        ]);

        return [
            $validated['desde'] ?? now()->subDays(30)->toDateString(),
            $validated['hasta'] ?? now()->toDateString(),
        ];
    }
}
