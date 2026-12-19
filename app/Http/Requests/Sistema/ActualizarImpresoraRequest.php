<?php

namespace App\Http\Requests\Sistema;

use Illuminate\Foundation\Http\FormRequest;

class ActualizarImpresoraRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('permiso', 'configurar');
    }

    public function rules(): array
    {
        return [
            'impresora_tipo' => 'sometimes|in:ninguna,compartida,red,serie',
            'impresora_nombre' => 'nullable|string|max:100',
            'impresora_equipo' => 'nullable|string|max:63',
            'impresora_puerto' => 'nullable|string|max:30',
            'impresora_host' => 'nullable|string|max:63',
            'impresora_puerto_red' => 'nullable|integer|min:1|max:65535',
            'ancho_papel' => 'nullable|in:58,80',
        ];
    }
}
