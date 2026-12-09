<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('comandas', function (Blueprint $table) {
            $table->unique(
                ['jornada_id', 'numero_correlativo_diario'],
                'comandas_jornada_numero_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::table('comandas', function (Blueprint $table) {
            $table->dropUnique('comandas_jornada_numero_unique');
        });
    }
};
