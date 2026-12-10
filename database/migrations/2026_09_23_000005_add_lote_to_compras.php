<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('materias_primas', function (Blueprint $table) {
            $table->decimal('unidades_por_paquete', 10, 2)->nullable()->after('costo_unitario_usd');
        });

        Schema::table('compra_detalles', function (Blueprint $table) {
            $table->enum('modo_cantidad', ['unidad', 'paquete'])->default('unidad')->after('materia_prima_id');
            $table->decimal('cantidad_paquetes', 10, 2)->nullable()->after('cantidad');
            $table->decimal('precio_paquete', 10, 2)->nullable()->after('costo_total');
        });
    }

    public function down(): void
    {
        Schema::table('compra_detalles', function (Blueprint $table) {
            $table->dropColumn(['modo_cantidad', 'cantidad_paquetes', 'precio_paquete']);
        });

        Schema::table('materias_primas', function (Blueprint $table) {
            $table->dropColumn('unidades_por_paquete');
        });
    }
};
