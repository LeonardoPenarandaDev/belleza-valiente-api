<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Saldo prepagado de las profesionales (plan, sección 6): recargan por Wompi,
 * se separa la comisión al aceptar una cita y se cobra al completarla.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('profesionales', function (Blueprint $table) {
            // Plata que la profesional tiene en la plataforma. Lo separado se calcula
            // con las citas aceptadas (reservas.comision_separada).
            $table->integer('saldo')->default(0)->after('activa');
        });

        Schema::table('reservas', function (Blueprint $table) {
            $table->unsignedInteger('comision_separada')->nullable()->after('comision');
        });

        Schema::create('recargas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('profesional_id')->constrained('profesionales')->cascadeOnDelete();
            $table->string('referencia', 64)->unique();
            $table->unsignedInteger('monto');
            $table->string('estado', 20)->default('pendiente');
            $table->string('metodo', 30)->nullable();
            $table->string('wompi_id', 64)->nullable();
            $table->foreignId('registrada_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('aprobada_at')->nullable();
            $table->timestamps();
        });

        Schema::create('movimientos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('profesional_id')->constrained('profesionales')->cascadeOnDelete();
            $table->string('tipo', 20);
            $table->integer('monto');
            $table->integer('saldo_despues');
            $table->string('descripcion');
            $table->foreignId('reserva_id')->nullable()->constrained('reservas')->nullOnDelete();
            $table->foreignId('recarga_id')->nullable()->constrained('recargas')->nullOnDelete();
            $table->foreignId('registrado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['profesional_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('movimientos');
        Schema::dropIfExists('recargas');
        Schema::table('reservas', fn (Blueprint $table) => $table->dropColumn('comision_separada'));
        Schema::table('profesionales', fn (Blueprint $table) => $table->dropColumn('saldo'));
    }
};
