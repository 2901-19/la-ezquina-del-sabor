<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('
            ALTER TABLE comandas
            ALTER COLUMN numero_correlativo_diario TYPE integer
            USING numero_correlativo_diario::integer
        ');
    }

    public function down(): void
    {
        DB::statement('
            ALTER TABLE comandas
            ALTER COLUMN numero_correlativo_diario TYPE varchar(255)
            USING numero_correlativo_diario::varchar
        ');
    }
};
