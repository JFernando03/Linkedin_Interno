<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, HasApiTokens;

    protected $table = 'usuarios';
    protected $primaryKey = 'idUsuario';

    protected $fillable = [
        'idRol',
        'sobreMi',
        'email',
        'password',
        'telefono',
        'avatar',
        'activo',
        'motivo_suspension',
        'suspendido_at',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password'          => 'hashed',
            'activo'            => 'boolean',
            'suspendido_at'     => 'datetime',
        ];
    }

    // Relación: Un usuario pertenece a un rol
    public function rol()
    {
        return $this->belongsTo(Rol::class, 'idRol', 'idRol');
    }

    // Relación: Un usuario tiene un registro de alumno
    public function alumno()
    {
        return $this->hasOne(Alumno::class, 'idUsuario', 'idUsuario');
    }

    // Relación: Un usuario tiene un registro de empresa
    public function empresa()
    {
        return $this->hasOne(Empresa::class, 'idUsuario', 'idUsuario');
    }

    // Relación con postulaciones
    public function postulaciones()
    {
        return $this->hasMany(Postulacion::class, 'idUsuario', 'idUsuario');
    }

    // Relación: Un usuario tiene un registro de administrador
    public function administrador()
    {
        return $this->hasOne(Administrador::class, 'idUsuario', 'idUsuario');
    }
}