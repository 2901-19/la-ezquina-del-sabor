<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('productos', function (Blueprint $table) {
            $table->enum('tipo_descuento', ['porcentaje', 'monto'])->nullable()->after('precio_usd');
            $table->decimal('valor_descuento', 10, 2)->nullable()->after('tipo_descuento');
        });

        Schema::table('combo_detalles', function (Blueprint $table) {
            $table->dropColumn('porcentaje_descuento');
        });
    }

    public function down(): void
    {
        Schema::table('combo_detalles', function (Blueprint $table) {
            $table->decimal('porcentaje_descuento', 5, 2)->default(0);
        });

        Schema::table('productos', function (Blueprint $table) {
            $table->dropColumn(['tipo_descuento', 'valor_descuento']);
        });
    }
};
