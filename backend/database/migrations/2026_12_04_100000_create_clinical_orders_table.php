<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Órdenes clínicas (patrón Command).
 *
 * Cada fila es un comando ya CONVERTIDO EN DATOS: tipo, parámetros y lo que
 * devolvió al ejecutarse. Con eso basta para reconstruirlo más tarde —para
 * ejecutarlo desde la cola o para deshacerlo—.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('clinical_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('ordered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('type', 40);
            $table->json('payload');
            $table->string('status', 20)->index();   // scheduled | executed | undone | cancelled | failed
            $table->timestamp('execute_at')->nullable();
            $table->timestamp('executed_at')->nullable();
            $table->json('result')->nullable();
            $table->timestamp('undone_at')->nullable();
            $table->foreignId('undone_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('undo_reason', 250)->nullable();
            $table->string('error', 250)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('clinical_orders');
    }
};
