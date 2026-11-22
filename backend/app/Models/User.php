<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Support\Records\UserRole;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

#[Fillable(['name', 'email', 'password', 'role', 'document_type', 'document_number', 'birth_date', 'is_pregnant', 'allergies'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'birth_date' => 'date',
            // El cast devuelve el enum directamente en $user->role; no se
            // declara un método role() porque chocaría con el atributo.
            'role' => UserRole::class,
            'allergies' => 'array',
            'review_required_at' => 'datetime',
            'is_pregnant' => 'boolean',
        ];
    }

    /** Edad en años cumplidos; la exportación anonimizada sólo publica esto. */
    public function age(): ?int
    {
        return $this->birth_date?->age;
    }
}
