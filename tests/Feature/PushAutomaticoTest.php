<?php

namespace Tests\Feature;

use App\Modules\Notificaciones\Models\PushSubscription;
use App\Modules\Notificaciones\Services\FirebasePushService;
use App\Modules\Roles\Models\Rol;
use App\Modules\Shared\Enums\EstadoUsuario;
use App\Modules\Shared\Enums\TipoNotificacion;
use App\Modules\Shared\Services\NotificacionService;
use App\Modules\Usuarios\Models\User;
use App\Modules\Usuarios\Services\UsuarioService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PushAutomaticoTest extends TestCase
{
    use RefreshDatabase;

    private const FCM_URL = 'https://fcm.googleapis.com/v1/projects/stockmind-90038/messages:send';

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('services.firebase.project_id', 'stockmind-90038');
        config()->set('services.firebase.push_enabled', true);
        Cache::put(FirebasePushService::CACHE_TOKEN_KEY, [
            'access_token' => 'token-oauth-de-prueba',
            'project_id' => 'stockmind-90038',
        ], now()->addHour());
    }

    public function test_crear_notificacion_interna_envia_push_automaticamente(): void
    {
        $usuario = $this->crearUsuario('automatico');
        $this->registrarDispositivo($usuario, 'token-auto-1234567890');
        $this->fcmOk();

        $notificacion = app(NotificacionService::class)->aUsuario(
            $usuario->id,
            'Tus roles han sido actualizados',
            'Se te asignaron los roles: Instructor.',
            TipoNotificacion::RolAsignado,
            ['roles' => ['Instructor']]
        );

        $this->assertDatabaseHas('notifications', ['id' => $notificacion->id]);

        Http::assertSent(function (Request $request) use ($notificacion): bool {
            $mensaje = $request->data()['message'];

            return $mensaje['token'] === 'token-auto-1234567890'
                && $mensaje['notification']['title'] === 'Tus roles han sido actualizados'
                && $mensaje['data']['roles'] === '["Instructor"]'
                && $mensaje['data']['tipo'] === TipoNotificacion::RolAsignado->value
                && (int) $mensaje['data']['notificacion_id'] === $notificacion->id;
        });
    }

    public function test_asignar_un_rol_envia_push_automaticamente_al_usuario(): void
    {
        $usuario = $this->crearUsuario('rol');
        $this->registrarDispositivo($usuario, 'token-rol-1234567890');
        $this->fcmOk();

        $rol = Rol::create([
            'rol' => 'Instructor',
            'descripcion' => 'Instructor de prueba',
        ]);

        app(UsuarioService::class)->actualizar($usuario->id, ['role_ids' => [$rol->id]]);

        $this->assertDatabaseHas('notifications', [
            'user_id' => $usuario->id,
            'tipo' => TipoNotificacion::RolAsignado->value,
        ]);

        Http::assertSent(function (Request $request): bool {
            $mensaje = $request->data()['message'];

            return $mensaje['token'] === 'token-rol-1234567890'
                && $mensaje['notification']['title'] === 'Tus roles han sido actualizados'
                && str_contains($mensaje['notification']['body'], 'Instructor');
        });
    }

    public function test_push_automatico_respeta_la_configuracion_deshabilitada(): void
    {
        config()->set('services.firebase.push_enabled', false);
        Http::preventStrayRequests();

        $usuario = $this->crearUsuario('deshabilitado');
        $this->registrarDispositivo($usuario, 'token-off-1234567890');

        app(NotificacionService::class)->aUsuario($usuario->id, 'Título', 'Cuerpo');

        Http::assertNothingSent();
        $this->assertDatabaseHas('notifications', ['user_id' => $usuario->id, 'titulo' => 'Título']);
    }

    public function test_usuario_sin_dispositivos_no_genera_envio_push(): void
    {
        Http::preventStrayRequests();

        $usuario = $this->crearUsuario('sin-dispositivo');

        app(NotificacionService::class)->aUsuario($usuario->id, 'Título', 'Cuerpo');

        Http::assertNothingSent();
    }

    public function test_un_fallo_de_firebase_no_bloquea_la_notificacion_interna(): void
    {
        $usuario = $this->crearUsuario('fallo');
        $this->registrarDispositivo($usuario, 'token-fallo-1234567890');
        Http::fake([self::FCM_URL => Http::response(['error' => ['message' => 'FCM caído']], 500)]);

        $notificacion = app(NotificacionService::class)->aUsuario(
            $usuario->id,
            'Título',
            'Cuerpo',
            TipoNotificacion::General,
            ['origen' => 'prueba']
        );

        $this->assertDatabaseHas('notifications', [
            'id' => $notificacion->id,
            'user_id' => $usuario->id,
        ]);
    }

    private function fcmOk(): void
    {
        Http::fake([
            self::FCM_URL => Http::response([
                'name' => 'projects/stockmind-90038/messages/auto',
            ], 200),
        ]);
    }

    private function registrarDispositivo(User $usuario, string $token): void
    {
        PushSubscription::create([
            'user_id' => $usuario->id,
            'token' => $token,
            'token_hash' => hash('sha256', $token),
        ]);
    }

    private function crearUsuario(string $prefijo): User
    {
        return User::create([
            'nombre_1' => $prefijo,
            'apellido_1' => 'Prueba',
            'tipo_identidad' => 'CC',
            'numero_identidad' => (string) random_int(9300000000, 9399999999),
            'telefono' => (string) random_int(3300000000, 3399999999),
            'email' => $prefijo . '-' . uniqid() . '@example.com',
            'password' => 'password123',
            'estado' => EstadoUsuario::Activo->value,
        ]);
    }
}
