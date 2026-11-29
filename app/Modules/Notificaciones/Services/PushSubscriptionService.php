<?php

namespace App\Modules\Notificaciones\Services;

use App\Modules\Notificaciones\Models\PushSubscription;
use App\Modules\Usuarios\Models\User;

class PushSubscriptionService
{
    public function registrar(User $usuario, string $token): PushSubscription
    {
        $tokenHash = $this->hashToken($token);

        return PushSubscription::query()->updateOrCreate(
            ['token_hash' => $tokenHash],
            [
                'user_id' => $usuario->id,
                'token' => $token,
            ]
        );
    }

    /** @return array<int, array<string, mixed>> */
    public function dispositivos(int $usuarioId): array
    {
        return PushSubscription::query()
            ->where('user_id', $usuarioId)
            ->latest()
            ->get()
            ->map(fn (PushSubscription $suscripcion): array => $this->presentar($suscripcion))
            ->all();
    }

    public function eliminar(int $usuarioId, string $token): int
    {
        return PushSubscription::query()
            ->where('user_id', $usuarioId)
            ->where('token_hash', $this->hashToken($token))
            ->delete();
    }

    public function eliminarTodos(int $usuarioId): int
    {
        return PushSubscription::query()
            ->where('user_id', $usuarioId)
            ->delete();
    }

    /** @return array<int, string> */
    public function tokens(int $usuarioId): array
    {
        return PushSubscription::query()
            ->where('user_id', $usuarioId)
            ->pluck('token')
            ->all();
    }

    /** @return array<string, mixed> */
    private function presentar(PushSubscription $suscripcion): array
    {
        return [
            'id' => $suscripcion->id,
            'token_preview' => $suscripcion->token_preview,
            'created_at' => $suscripcion->created_at,
            'updated_at' => $suscripcion->updated_at,
        ];
    }

    private function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }
}
