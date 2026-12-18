<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AdminUpdatePerfilRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null && (int) $user->idRol === 3;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $targetUser = User::with(['alumno', 'empresa'])->find($this->route('id'));

        // Si no existe o es administrador, devolvemos [] para que el controlador
        // responda 404 o 403 sin filtrar errores de unicidad (422).
        if (!$targetUser || (int) $targetUser->idRol === 3) {
            return [];
        }

        $userId = $targetUser->idUsuario;

        $rules = [
            'sobreMi'  => 'nullable|string|max:500',
            'email'    => [
                'sometimes',
                'email',
                Rule::unique('usuarios', 'email')->ignore($userId, 'idUsuario'),
            ],
            'telefono' => 'nullable|digits:10',
            'avatar'   => 'nullable|image|mimes:jpeg,png,jpg|max:2048',
        ];

        if ($targetUser->alumno) {
            $rules['nombre']          = 'sometimes|string|max:100';
            $rules['apellidoPaterno'] = 'sometimes|string|max:100';
            $rules['apellidoMaterno'] = 'nullable|string|max:100';
            $rules['idCarrera']       = 'sometimes|integer|exists:carreras,idCarrera';
            $rules['curriculum']      = 'nullable|file|mimes:pdf|max:2048';
            $rules['semestre']        = 'sometimes|integer|min:1';
        }

        if ($targetUser->empresa) {
            $rules['nombreEmpresa'] = 'sometimes|string|max:255';
            $rules['idIndustria']   = 'sometimes|integer|exists:industrias,idIndustria';
            $rules['paginaWeb']     = 'nullable|url|max:255';
        }

        return $rules;
    }
}