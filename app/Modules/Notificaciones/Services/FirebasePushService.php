<?php

namespace App\Modules\Notificaciones\Services;

use App\Modules\Shared\Exceptions\ReglasNegocioExceptions;
use Google\Auth\Credentials\ServiceAccountCredentials;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Stringable;
use Throwable;

/**
 * Envío de notificaciones push web mediante Firebase Cloud Messaging HTTP v1.
 *
 * Vive en el módulo de Notificaciones y reutiliza los tokens registrados por
 * PushSubscriptionService: no crea un subsistema de notificaciones paralelo.
 */
class FirebasePushService
{
    public const SCOPE = 'https://www.googleapis.com/auth/firebase.messaging';
    public const CACHE_TOKEN_KEY = 'sm:firebase:oauth-token';

    private const ENDPOINT = 'https://fcm.googleapis.com/v1/projects/%s/messages:send';
    private const TTL_TOKEN = 3600;
    private const MARGEN_SEGUNDOS = 60;
    private const CAMPOS_REQUERIDOS = ['type', 'project_id', 'private_key', 'client_email'];

    /**
     * Comprueba la configuración y la cuenta de servicio.
     * Lanza una excepción con un mensaje claro cuando algo falta; nunca
     * expone el contenido de la clave privada.
     */
    public function validarConfiguracion(): bool
    {
        $projectId = $this->projectId();

        if ($projectId === '') {
            throw new ReglasNegocioExceptions(
                'Falta FIREBASE_PROJECT_ID en la configuración.',
                500
            );
        }

        $ruta = $this->rutaCredenciales();
        if ($ruta === '' || ! is_file($ruta) || ! is_readable($ruta)) {
            throw new ReglasNegocioExceptions(
                'No se encontró el archivo de credenciales de Firebase en: ' . $ruta,
                500
            );
        }

        $credenciales = $this->leerCredenciales($ruta);

        foreach (self::CAMPOS_REQUERIDOS as $campo) {
            $valor = $credenciales[$campo] ?? null;

            if (! is_string($valor) || trim($valor) === '') {
                throw new ReglasNegocioExceptions(
                    "Las credenciales de Firebase no incluyen un {$campo} válido.",
                    500
                );
            }
        }

        if ($credenciales['type'] !== 'service_account') {
            throw new ReglasNegocioExceptions(
                'El archivo de credenciales de Firebase no es una cuenta de servicio.',
                500
            );
        }

        if ($credenciales['project_id'] !== $projectId) {
            throw new ReglasNegocioExceptions(
                'El proyecto de las credenciales de Firebase no coincide con FIREBASE_PROJECT_ID.',
                500
            );
        }

        return true;
    }

    /**
     * Token OAuth 2.0 con el scope de FCM. Se guarda en Laravel Cache y se
     * reutiliza hasta poco antes de su expiración real.
     */
    public function obtenerAccessToken(): string
    {
        $datosCacheados = $this->tokenEnCache();

        if ($datosCacheados !== null) {
            return $datosCacheados['access_token'];
        }

        $this->validarConfiguracion();

        try {
            $credenciales = new ServiceAccountCredentials(
                [self::SCOPE],
                $this->rutaCredenciales()
            );
            $respuesta = $credenciales->fetchAuthToken();
        } catch (Throwable $e) {
            report($e);

            throw new ReglasNegocioExceptions(
                'No fue posible autenticar con Firebase.',
                502
            );
        }

        $token = $respuesta['access_token'] ?? null;

        if (! is_string($token) || $token === '') {
            throw new ReglasNegocioExceptions(
                'Firebase no devolvió un token de acceso válido.',
                502
            );
        }

        $datos = [
            'access_token' => $token,
            'project_id' => $this->projectId(),
        ];

        $this->guardarTokenEnCache(
            $datos,
            (int) ($respuesta['expires_in'] ?? self::TTL_TOKEN)
        );

        return $token;
    }

    /**
     * Envía una notificación a un token FCM concreto.
     *
     * @param  array<string, mixed>  $data
     * @return array{name: string|null}
     */
    public function enviarNotificacion(
        string $token,
        string $titulo,
        string $cuerpo,
        ?string $url = null,
        array $data = []
    ): array {
        if (trim($token) === '') {
            throw new ReglasNegocioExceptions('El token FCM es obligatorio.', 422);
        }

        if (trim($titulo) === '') {
            throw new ReglasNegocioExceptions('El título de la notificación es obligatorio.', 422);
        }

        if (trim($cuerpo) === '') {
            throw new ReglasNegocioExceptions('El cuerpo de la notificación es obligatorio.', 422);
        }

        $mensaje = [
            'token' => trim($token),
            'notification' => [
                'title' => $titulo,
                'body' => $cuerpo,
            ],
        ];

        $datos = $this->normalizarDatos($data);

        if ($datos !== []) {
            $mensaje['data'] = $datos;
        }

        if ($url !== null && trim($url) !== '') {
            $mensaje['webpush'] = [
                'fcm_options' => [
                    'link' => trim($url),
                ],
            ];
        }

        $respuesta = $this->enviarMensaje($mensaje);

        return ['name' => $respuesta->json('name')];
    }

    /**
     * Envía la misma notificación a varios tokens.
     *
     * FCM HTTP v1 no acepta varios tokens en un solo mensaje, así que se envía
     * uno por uno y se devuelve un resumen; un token inválido no detiene los
     * demás.
     *
     * @param  array<int, string>  $tokens
     * @param  array<string, mixed>  $data
     * @return array{enviados: int, fallidos: int, resultados: array<int, array<string, mixed>>}
     */
    public function enviarNotificacionesMultiples(
        array $tokens,
        string $titulo,
        string $cuerpo,
        ?string $url = null,
        array $data = []
    ): array {
        $tokensUnicos = array_values(array_unique(array_filter(
            array_map(static fn ($token) => is_string($token) ? trim($token) : '', $tokens),
            static fn (string $token) => $token !== ''
        )));

        $enviados = 0;
        $fallidos = 0;
        $resultados = [];

        foreach ($tokensUnicos as $token) {
            try {
                $resultado = $this->enviarNotificacion($token, $titulo, $cuerpo, $url, $data);
                $enviados++;
                $resultados[] = [
                    'token_preview' => $this->mascaraToken($token),
                    'name' => $resultado['name'],
                    'error' => null,
                ];
            } catch (ReglasNegocioExceptions $e) {
                $fallidos++;
                $resultados[] = [
                    'token_preview' => $this->mascaraToken($token),
                    'name' => null,
                    'error' => $e->getMessage(),
                ];
            }
        }

        return [
            'enviados' => $enviados,
            'fallidos' => $fallidos,
            'resultados' => $resultados,
        ];
    }

    /** @return array<string, string> */
    private function normalizarDatos(array $data): array
    {
        $normalizados = [];

        foreach ($data as $clave => $valor) {
            if ($valor === null) {
                continue;
            }

            $texto = match (true) {
                is_scalar($valor), $valor instanceof Stringable => (string) $valor,
                default => json_encode($valor, JSON_UNESCAPED_UNICODE) ?: '',
            };

            $normalizados[(string) $clave] = $texto;
        }

        return $normalizados;
    }

    /** @param array<string, mixed> $mensaje */
    private function enviarMensaje(array $mensaje): Response
    {
        $url = sprintf(self::ENDPOINT, rawurlencode($this->projectId()));

        try {
            $respuesta = Http::withToken($this->obtenerAccessToken())
                ->acceptJson()
                ->post($url, ['message' => $mensaje]);
        } catch (ReglasNegocioExceptions $e) {
            throw $e;
        } catch (Throwable $e) {
            report($e);

            throw new ReglasNegocioExceptions(
                'No fue posible conectar con Firebase Cloud Messaging.',
                502
            );
        }

        if ($respuesta->failed()) {
            $detalle = $respuesta->json('error.message');

            throw new ReglasNegocioExceptions(
                'Firebase rechazó la notificación push.'
                    . (is_string($detalle) && $detalle !== '' ? " {$detalle}" : ''),
                502
            );
        }

        return $respuesta;
    }

    /** @return array{access_token: string, project_id: string}|null */
    private function tokenEnCache(): ?array
    {
        try {
            $datos = Cache::get(self::CACHE_TOKEN_KEY);
        } catch (Throwable $e) {
            report($e);

            return null;
        }

        if (! is_array($datos)) {
            return null;
        }

        if (($datos['project_id'] ?? null) !== $this->projectId()) {
            return null;
        }

        $token = $datos['access_token'] ?? null;

        if (! is_string($token) || $token === '') {
            return null;
        }

        return [
            'access_token' => $token,
            'project_id' => $this->projectId(),
        ];
    }

    /** @param array{access_token: string, project_id: string} $datos */
    private function guardarTokenEnCache(array $datos, int $expiresIn): void
    {
        $ttl = max(30, min(
            $expiresIn - self::MARGEN_SEGUNDOS,
            self::TTL_TOKEN - self::MARGEN_SEGUNDOS
        ));

        try {
            Cache::put(self::CACHE_TOKEN_KEY, $datos, now()->addSeconds($ttl));
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** @return array<string, mixed> */
    private function leerCredenciales(string $ruta): array
    {
        $contenido = file_get_contents($ruta);
        $credenciales = is_string($contenido) ? json_decode($contenido, true) : null;

        return is_array($credenciales) ? $credenciales : [];
    }

    private function projectId(): string
    {
        return trim((string) config('services.firebase.project_id'));
    }

    private function rutaCredenciales(): string
    {
        $ruta = trim((string) config('services.firebase.credentials'));

        if ($ruta === '' || $this->esRutaAbsoluta($ruta)) {
            return $ruta;
        }

        return base_path($ruta);
    }

    private function esRutaAbsoluta(string $ruta): bool
    {
        return str_starts_with($ruta, '/')
            || str_starts_with($ruta, '\\')
            || preg_match('/^[A-Za-z]:/', $ruta) === 1;
    }

    private function mascaraToken(string $token): string
    {
        return strlen($token) <= 12
            ? substr($token, 0, 3) . '...' . substr($token, -3)
            : substr($token, 0, 6) . '...' . substr($token, -6);
    }
}
