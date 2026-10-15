<?php

use App\Support\Records\UserRole;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Rol asistencial y alergias del paciente.
 *
 * El rol es lo que permite al proxy de la historia clínica decidir qué entrega
 * a quién. Las alergias completan el objetivo de soporte a la decisión: el
 * verificador de fórmulas ya detecta interacciones entre fármacos, y con esto
 * detecta también que se esté recetando algo a lo que el paciente es alérgico.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role', 20)->default(UserRole::Medico->value)->after('email')->index();
            $table->json('allergies')->nullable()->after('birth_date');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['role']);
            $table->dropColumn(['role', 'allergies']);
        });
    }
};
