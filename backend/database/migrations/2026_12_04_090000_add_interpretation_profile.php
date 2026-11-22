<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Perfil de interpretación de lecturas (patrón Strategy).
 *
 * `users.is_pregnant` es el dato que faltaba para elegir la estrategia de
 * gestante; la edad ya estaba en `birth_date`.
 *
 * `device_readings.interpretation` deja constancia de con qué criterio se
 * clasificó cada lectura: si mañana la paciente deja de estar embarazada, la
 * lectura de hoy sigue explicándose por la estrategia que se usó hoy.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_pregnant')->default(false)->after('birth_date');
        });

        Schema::table('device_readings', function (Blueprint $table) {
            $table->string('interpretation', 20)->default('adult')->after('severity');
        });
    }

    public function down(): void
    {
        Schema::table('device_readings', function (Blueprint $table) {
            $table->dropColumn('interpretation');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('is_pregnant');
        });
    }
};
