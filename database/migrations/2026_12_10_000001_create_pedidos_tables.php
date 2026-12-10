<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Pedidos abiertos con tarifa propuesta (plan, sección 5): la clienta
     * publica lo que necesita y las profesionales que lo ofrecen en esa zona
     * aceptan o contraofertan. Al elegir una oferta se crea una reserva aceptada.
     */
    public function up(): void
    {
        Schema::create('pedidos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cliente_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('servicio_id')->constrained('servicios')->restrictOnDelete();
            $table->foreignId('zona_id')->constrained('zonas')->restrictOnDelete();

            $table->dateTime('fecha_hora');
            // Copiados al publicar, como en las reservas.
            $table->unsignedSmallInteger('duracion_minutos');
            $table->unsignedInteger('precio_base');
            $table->unsignedInteger('precio_ofrecido');

            $table->string('direccion');
            $table->decimal('latitud', 10, 7)->nullable();
            $table->decimal('longitud', 10, 7)->nullable();
            $table->text('notas')->nullable();

            // Ver App\Enums\EstadoPedido. "Vencido" se calcula con expira_at.
            $table->string('estado', 20)->default('abierto');
            $table->timestamp('expira_at');
            $table->foreignId('reserva_id')->nullable()->constrained('reservas')->nullOnDelete();
            $table->timestamp('cancelado_at')->nullable();
            $table->timestamps();

            $table->index(['estado', 'servicio_id', 'zona_id', 'expira_at']);
            $table->index(['cliente_id', 'created_at']);
        });

        Schema::create('ofertas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pedido_id')->constrained('pedidos')->cascadeOnDelete();
            $table->foreignId('profesional_id')->constrained('profesionales')->cascadeOnDelete();
            $table->unsignedInteger('precio');
            // Ver App\Enums\EstadoOferta.
            $table->string('estado', 20)->default('pendiente');
            $table->timestamps();

            $table->unique(['pedido_id', 'profesional_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ofertas');
        Schema::dropIfExists('pedidos');
    }
};
