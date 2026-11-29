<?php

namespace App\Modules\Notificaciones\Requests;

use App\Modules\Shared\Requests\BaseFormRequest;

class EnviarPushMultiplesRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return array_merge([
            'tokens' => ['required', 'array', 'min:1', 'max:100'],
            'tokens.*' => [
                'required',
                'string',
                'max:2048',
                'regex:/^\S+$/',
            ],
        ], EnviarPushRequest::reglasMensaje());
    }

    public function messages(): array
    {
        return array_merge([
            'tokens.required' => 'La lista de tokens es obligatoria.',
            'tokens.min' => 'Debe indicar al menos un token.',
            'tokens.max' => 'No se pueden enviar más de 100 tokens por petición.',
            'tokens.*.regex' => 'Los tokens FCM no pueden contener espacios.',
        ], EnviarPushRequest::mensajesMensaje());
    }
}
