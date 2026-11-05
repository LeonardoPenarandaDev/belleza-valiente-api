<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Mapa (plan, sección 2, bloque 5):
     * - profesionales: ubicación base, para buscar por cercanía. Las clientas
     *   solo ven un punto aproximado (ver ProfesionalResource).
     * - reservas: punto que marca la clienta en el mapa al pedir la cita y
     *   seguimiento de la profesional cuando va en camino. La ubicación de la
     *   profesional se borra al completar o cancelar la cita.
     */
    public function up(): void
    {
        Schema::table('profesionales', function (Blueprint $table) {
            $table->decimal('latitud', 10, 7)->nullable()->after('anios_experiencia');
            $table->decimal('longitud', 10, 7)->nullable()->after('latitud');
        });

        Schema::table('reservas', function (Blueprint $table) {
            $table->decimal('latitud', 10, 7)->nullable()->after('direccion');
            $table->decimal('longitud', 10, 7)->nullable()->after('latitud');
            $table->timestamp('en_camino_at')->nullable()->after('aceptada_at');
            $table->decimal('profesional_latitud', 10, 7)->nullable()->after('en_camino_at');
            $table->decimal('profesional_longitud', 10, 7)->nullable()->after('profesional_latitud');
            $table->timestamp('profesional_ubicacion_at')->nullable()->after('profesional_longitud');
        });
    }

    public function down(): void
    {
        Schema::table('reservas', function (Blueprint $table) {
            $table->dropColumn([
                'latitud', 'longitud', 'en_camino_at',
                'profesional_latitud', 'profesional_longitud', 'profesional_ubicacion_at',
            ]);
        });

        Schema::table('profesionales', function (Blueprint $table) {
            $table->dropColumn(['latitud', 'longitud']);
        });
    }
};
