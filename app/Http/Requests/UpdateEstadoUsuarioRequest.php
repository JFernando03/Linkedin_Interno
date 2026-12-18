<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateEstadoUsuarioRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null && (int) $user->idRol === 3;
    }

    public function rules(): array
    {
        return [
            'activo'            => 'required|boolean',
            'motivo_suspension' => 'nullable|string|max:255',
        ];
    }
}