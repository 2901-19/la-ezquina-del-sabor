<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE comandas DROP CONSTRAINT IF EXISTS comandas_estado_comanda_check');
        DB::statement("ALTER TABLE comandas ADD CONSTRAINT comandas_estado_comanda_check CHECK (estado_comanda IN ('montar', 'entrega', 'cobrar', 'cerrada', 'anulada'))");
    }

    public function down(): void
    {
        DB::table('comandas')->where('estado_comanda', 'anulada')->update(['estado_comanda' => 'cerrada']);
        DB::statement('ALTER TABLE comandas DROP CONSTRAINT IF EXISTS comandas_estado_comanda_check');
        DB::statement("ALTER TABLE comandas ADD CONSTRAINT comandas_estado_comanda_check CHECK (estado_comanda IN ('montar', 'entrega', 'cobrar', 'cerrada'))");
    }
};
