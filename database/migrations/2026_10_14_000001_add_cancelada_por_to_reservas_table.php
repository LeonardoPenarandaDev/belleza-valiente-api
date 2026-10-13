<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Quién canceló la cita ('cliente' o 'profesional'), para mostrarlo en la app
     * y en los indicadores. `motivo_rechazo` guarda el motivo de rechazo o de cancelación.
     */
    public function up(): void
    {
        Schema::table('reservas', function (Blueprint $table) {
            $table->string('cancelada_por', 20)->nullable()->after('cancelada_at');
        });
    }

    public function down(): void
    {
        Schema::table('reservas', function (Blueprint $table) {
            $table->dropColumn('cancelada_por');
        });
    }
};
