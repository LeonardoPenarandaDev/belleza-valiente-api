<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * La fundación puede desactivar a una profesional desde el panel sin quitarle
     * la verificación. Solo las verificadas y activas aparecen a las clientas.
     */
    public function up(): void
    {
        Schema::table('profesionales', function (Blueprint $table) {
            $table->boolean('activa')->default(true)->after('verificada');
            $table->index(['verificada', 'activa']);
        });
    }

    public function down(): void
    {
        Schema::table('profesionales', function (Blueprint $table) {
            $table->dropIndex(['verificada', 'activa']);
            $table->dropColumn('activa');
        });
    }
};
