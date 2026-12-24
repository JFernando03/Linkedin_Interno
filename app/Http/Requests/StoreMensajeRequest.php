<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreMensajeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; 
    }

    public function rules(): array
    {
        return [
            'destinatario_id' => 'bail|required|numeric|integer|exists:usuarios,idUsuario',
            'mensaje' => 'required|string|max:1000',
        ];
    }
}