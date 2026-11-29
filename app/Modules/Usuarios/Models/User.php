<?php

namespace App\Modules\Usuarios\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;

use App\Modules\Notificaciones\Models\PushSubscription;
use App\Modules\Roles\Models\Rol;
use App\Modules\Shared\Models\Notification;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;
    protected $table = 'users';
    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'foto_perfil',
        'foto_perfil_public_id',
        'nombre_1',
        'nombre_2',
        'apellido_1',
        'apellido_2',
        'tipo_identidad',
        'numero_identidad',
        'telefono',
        'email',
        'password',
        'estado',
        'access_code_hash',
        'access_code_expires_at',
        'access_code_used_at',
        'access_code_attempts',
    ];
    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'access_code_hash',
        'access_code_attempts',
    ];
    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
        'password' => 'hashed',
        'access_code_hash' => 'hashed',
        'access_code_expires_at' => 'datetime',
        'access_code_used_at' => 'datetime',
        'access_code_attempts' => 'integer',
    ];
    protected static function newFactory(): Factory
    {
        return UserFactory::new();
    }
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Rol::class, 'user_rol', 'users_id', 'rol_id')
            ->withTimestamps();
    }

    /**
     * Verifica si el usuario tiene alguno de los roles indicados.
     */
    public function tieneRol(string|array $roles): bool
    {
        return $this->roles()
            ->whereIn('rol', is_array($roles) ? $roles : [$roles])
            ->exists();
    }

    /**
     * Nombre legible para documentos y notificaciones.
     * Si no hay nombres cargados, se usa el correo para no dejar la celda vacía.
     */
    public function getNombreCompletoAttribute(): string
    {
        $nombre = trim(collect([
            $this->nombre_1,
            $this->nombre_2,
            $this->apellido_1,
            $this->apellido_2,
        ])->filter()->implode(' '));

        return $nombre !== '' ? $nombre : $this->email;
    }

    public function apprentice(): HasOne
    {
        return $this->hasOne(Apprentice::class, 'user_id');
    }
    public function teacher(): HasOne
    {
        return $this->hasOne(Teacher::class, 'user_id');
    }
    public function danteaccounts(): HasMany
    {
        return $this->hasMany(Danteaccount::class, 'user_id');
    }

    public function notifications(): HasMany
    {
        return $this->hasMany(Notification::class, 'user_id');
    }

    public function pushSubscriptions(): HasMany
    {
        return $this->hasMany(PushSubscription::class, 'user_id');
    }
}
