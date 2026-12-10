<?php

namespace App\Http\Controllers;

use App\Services\ReporteService;
use Illuminate\Http\Request;

class ReporteController extends Controller
{
    public function index()
    {
        return view('reportes.index');
    }

    public function mermas(Request $request, ReporteService $reportes)
    {
        $validated = $request->validate([
            'desde' => 'nullable|date',
            'hasta' => 'nullable|date|after_or_equal:desde',
        ]);

        $desde = $validated['desde'] ?? now()->subDays(30)->toDateString();
        $hasta = $validated['hasta'] ?? now()->toDateString();

        return response()->json([
            'success' => true,
            'data' => $reportes->mermasPorPeriodo($desde, $hasta),
        ]);
    }

    public function exportar($tipo)
    {
        return response()->download('reporte.'.$tipo, 'reporte.'.$tipo);
    }
}
