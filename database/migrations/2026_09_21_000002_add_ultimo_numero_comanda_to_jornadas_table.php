<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('jornadas', function (Blueprint $table) {
            $table->unsignedInteger('ultimo_numero_comanda')->default(0)->after('monto_final');
        });

        // Backfill: continúa desde la última comanda existente de cada jornada.
        DB::statement('
            UPDATE jornadas
            SET ultimo_numero_comanda = COALESCE((
                SELECT MAX(comandas.numero_correlativo_diario)::int
                FROM comandas
                WHERE comandas.jornada_id = jornadas.id
            ), 0)
        ');
    }

    public function down(): void
    {
        Schema::table('jornadas', function (Blueprint $table) {
            $table->dropColumn('ultimo_numero_comanda');
        });
    }
};
