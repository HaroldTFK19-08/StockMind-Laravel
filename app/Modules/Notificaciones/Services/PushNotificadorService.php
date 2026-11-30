<?php

namespace App\Modules\Notificaciones\Services;

use App\Modules\Shared\Contracts\PushNotificadorInterface;

/**
 * Adaptador que permite al subsistema compartido de notificaciones disparar
 * pushes sin conocer Firebase ni el módulo de Notificaciones.
 */
class PushNotificadorService implements PushNotificadorInterface
{
    public function __construct(
        private PushSubscriptionService $pushSubscriptionService,
        private FirebasePushService $firebasePushService
    ) {}

    public function enviarAUsuario(
        int $usuarioId,
        string $titulo,
        string $cuerpo,
        ?string $url = null,
        array $data = []
    ): array {
        $tokens = $this->pushSubscriptionService->tokens($usuarioId);

        if ($tokens === []) {
            return ['enviados' => 0, 'fallidos' => 0, 'resultados' => []];
        }

        return $this->firebasePushService->enviarNotificacionesMultiples(
            $tokens,
            $titulo,
            $cuerpo,
            $url,
            $data
        );
    }
}
