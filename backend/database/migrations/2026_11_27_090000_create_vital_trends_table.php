<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tendencias de signos vitales (patrón Observer).
 *
 * Una fila por paciente y código LOINC. La mantiene al día un observador del
 * canal de lecturas cada vez que entra una medición nueva.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vital_trends', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_id')->constrained('users')->cascadeOnDelete();
            $table->string('loinc_code', 20);
            $table->string('display', 120);
            $table->string('unit', 20);
            $table->string('direction', 20);   // rising | falling | stable | insufficient
            $table->json('values');
            $table->foreignId('last_reading_id')->nullable()->constrained('device_readings')->nullOnDelete();
            $table->timestamps();

            $table->unique(['patient_id', 'loinc_code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vital_trends');
    }
};
