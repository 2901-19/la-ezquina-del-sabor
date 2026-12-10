<?php

namespace App\Http\Controllers\Sistema;

use App\Http\Controllers\Controller;
use App\Models\Auditoria;
use Illuminate\Http\Request;

class AuditoriaController extends Controller
{
    public function index()
    {
        return view('sistema.auditoria');
    }

    public function data(Request $request)
    {
        $query = Auditoria::with('usuario')->orderByDesc('id');

        if ($request->filled('accion')) {
            $query->where('accion', $request->string('accion')->toString());
        }

        if ($request->filled('usuario_id')) {
            $query->where('usuario_id', $request->integer('usuario_id'));
        }

        if ($request->filled('desde')) {
            $query->whereDate('fecha', '>=', $request->date('desde'));
        }

        if ($request->filled('hasta')) {
            $query->whereDate('fecha', '<=', $request->date('hasta'));
        }

        return datatables()->eloquent($query)
            ->addColumn('usuario_nombre', fn (Auditoria $a) => $a->usuario?->nombre_completo ?? '—')
            ->editColumn('fecha', fn (Auditoria $a) => $a->fecha?->format('d/m/Y H:i:s'))
            ->addColumn('detalle', fn (Auditoria $a) => $a->datos_json
                ? collect($a->datos_json)->map(fn ($v, $k) => $k.': '.(is_scalar($v) ? $v : json_encode($v)))->implode(' · ')
                : '—')
            ->make(true);
    }
}
