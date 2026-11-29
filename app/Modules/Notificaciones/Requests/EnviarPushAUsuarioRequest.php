<?php

namespace App\Modules\Notificaciones\Requests;

use App\Modules\Shared\Requests\BaseFormRequest;

class EnviarPushAUsuarioRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return array_merge([
            'user_id' => ['required', 'integer', 'exists:users,id'],
        ], EnviarPushRequest::reglasMensaje());
    }

    public function messages(): array
    {
        return array_merge([
            'user_id.required' => 'El usuario es obligatorio.',
            'user_id.exists' => 'El usuario indicado no existe.',
        ], EnviarPushRequest::mensajesMensaje());
    }
}
