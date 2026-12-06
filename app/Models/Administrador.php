<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Administrador extends Model
{
    use HasFactory;

    protected $table = 'administradores';
    protected $primaryKey = 'idAdministrador';

    protected $fillable = [
        'idUsuario',
        'username',
        'numeroEmpleado',
    ];

    protected $casts = [
        'idUsuario' => 'integer',
    ];

    public function usuario()
    {
        return $this->belongsTo(User::class, 'idUsuario', 'idUsuario');
    }
}