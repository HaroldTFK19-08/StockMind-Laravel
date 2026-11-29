<?php

namespace Tests\Feature;

use App\Modules\Notificaciones\Facades\NotificacionFacade;
use App\Modules\Notificaciones\Models\PushSubscription;
use App\Modules\Notificaciones\Services\FirebasePushService;
use App\Modules\Roles\Models\Rol;
use App\Modules\Shared\Enums\EstadoUsuario;
use App\Modules\Shared\Exceptions\ReglasNegocioExceptions;
use App\Modules\Usuarios\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class FirebasePushServiceTest extends TestCase
{
    use RefreshDatabase;

    private const FCM_URL = 'https://fcm.googleapis.com/v1/projects/stockmind-90038/messages:send';

    private string $archivoCredenciales;

    protected function setUp(): void
    {
        parent::setUp();

        $this->archivoCredenciales = (string) tempnam(sys_get_temp_dir(), 'fcm-');
        file_put_contents($this->archivoCredenciales, json_encode([
            'type' => 'service_account',
            'project_id' => 'stockmind-90038',
            'client_email' => 'firebase-adminsdk@stockmind-90038.iam.gserviceaccount.com',
            'private_key' => 'clave-privada-de-prueba',
        ]));

        config()->set('services.firebase.project_id', 'stockmind-90038');
        config()->set('services.firebase.credentials', $this->archivoCredenciales);
    }

    protected function tearDown(): void
    {
        if (isset($this->archivoCredenciales) && is_file($this->archivoCredenciales)) {
            unlink($this->archivoCredenciales);
        }

        parent::tearDown();
    }

    public function test_validar_configuracion_acepta_credenciales_correctas(): void
    {
        $this->assertTrue(app(FirebasePushService::class)->validarConfiguracion());
    }

    public function test_validar_configuracion_rechaza_archivo_inexistente(): void
    {
        config()->set(
            'services.firebase.credentials',
            base_path('storage/app/firebase/no-existe.json')
        );

        $this->expectException(ReglasNegocioExceptions::class);
        $this->expectExceptionMessage('No se encontró el archivo de credenciales');

        app(FirebasePushService::class)->validarConfiguracion();
    }

    public function test_validar_configuracion_rechaza_proyecto_distinto(): void
    {
        config()->set('services.firebase.project_id', 'otro-proyecto');

        $this->expectException(ReglasNegocioExceptions::class);
        $this->expectExceptionMessage('no coincide');

        app(FirebasePushService::class)->validarConfiguracion();
    }

    public function test_obtener_access_token_reutiliza_el_token_cacheado(): void
    {
        $this->cachearToken('token-oauth-cacheado');

        $this->assertSame(
            'token-oauth-cacheado',
            app(FirebasePushService::class)->obtenerAccessToken()
        );
    }

    public function test_enviar_notificacion_construye_el_mensaje_fcm_http_v1(): void
    {
        $this->cachearToken();
        Http::fake([
            self::FCM_URL => Http::response([
                'name' => 'projects/stockmind-90038/messages/123',
            ], 200),
        ]);

        $resultado = app(FirebasePushService::class)->enviarNotificacion(
            'token-fcm-1234567890',
            'Nueva notificación',
            'Tienes una nueva notificación en StockMind',
            'https://stockmind.com',
            [
                'tipo' => 'inventario',
                'id' => 123,
                'activo' => true,
                'sin_valor' => null,
            ]
        );

        $this->assertSame('projects/stockmind-90038/messages/123', $resultado['name']);

        Http::assertSent(function (Request $request): bool {
            $mensaje = $request->data()['message'];

            return $request->url() === self::FCM_URL
                && $request->hasHeader('Authorization', 'Bearer token-oauth-de-prueba')
                && $mensaje['token'] === 'token-fcm-1234567890'
                && $mensaje['notification']['title'] === 'Nueva notificación'
                && $mensaje['notification']['body'] === 'Tienes una nueva notificación en StockMind'
                && $mensaje['data']['tipo'] === 'inventario'
                && $mensaje['data']['id'] === '123'
                && $mensaje['data']['activo'] === '1'
                && ! array_key_exists('sin_valor', $mensaje['data'])
                && $mensaje['webpush']['fcm_options']['link'] === 'https://stockmind.com';
        });
    }

    public function test_enviar_notificaciones_multiples_omite_duplicados_y_reporta_fallos(): void
    {
        $this->cachearToken();
        Http::fake([
            self::FCM_URL => Http::sequence()
                ->push(['name' => 'projects/stockmind-90038/messages/1'], 200)
                ->push(['error' => ['message' => 'Invalid registration token']], 400),
        ]);

        $resultado = app(FirebasePushService::class)->enviarNotificacionesMultiples(
            ['token-a-1234567890', 'token-a-1234567890', 'token-b-1234567890'],
            'Título',
            'Cuerpo'
        );

        $this->assertSame(1, $resultado['enviados']);
        $this->assertSame(1, $resultado['fallidos']);
        $this->assertCount(2, $resultado['resultados']);
        $this->assertNull($resultado['resultados'][0]['error']);
        $this->assertStringContainsString('Invalid registration token', $resultado['resultados'][1]['error']);
        $this->assertStringNotContainsString('token-b-1234567890', (string) json_encode($resultado));
        Http::assertSentCount(2);
    }

    public function test_la_fachada_envia_push_a_los_dispositivos_del_usuario(): void
    {
        $this->cachearToken();
        Http::fake([
            self::FCM_URL => Http::response([
                'name' => 'projects/stockmind-90038/messages/usuario',
            ], 200),
        ]);

        $usuario = User::create([
            'nombre_1' => 'Ana',
            'apellido_1' => 'Prueba',
            'tipo_identidad' => 'CC',
            'numero_identidad' => '1234567890',
            'telefono' => '3001234567',
            'email' => 'ana-push@example.com',
            'password' => 'password123',
            'estado' => EstadoUsuario::Activo->value,
        ]);

        $token = 'token-del-usuario-1234567890';
        PushSubscription::create([
            'user_id' => $usuario->id,
            'token' => $token,
            'token_hash' => hash('sha256', $token),
        ]);

        $resultado = app(NotificacionFacade::class)->enviarPushAUsuario(
            $usuario->id,
            'Título',
            'Cuerpo'
        );

        $this->assertSame(1, $resultado['enviados']);
        Http::assertSent(fn (Request $request): bool => $request->data()['message']['token'] === $token);
    }

    public function test_la_fachada_no_envia_nada_si_el_usuario_no_tiene_dispositivos(): void
    {
        Http::preventStrayRequests();

        $resultado = app(NotificacionFacade::class)->enviarPushAUsuario(999, 'Título', 'Cuerpo');

        $this->assertSame(['enviados' => 0, 'fallidos' => 0, 'resultados' => []], $resultado);
    }

    public function test_un_administrador_puede_enviar_push_a_un_token(): void
    {
        $this->cachearToken();
        Http::fake([
            self::FCM_URL => Http::response([
                'name' => 'projects/stockmind-90038/messages/api',
            ], 200),
        ]);
        Sanctum::actingAs($this->crearUsuarioConRol('Administrador'));

        $this->postJson('/v1/notificaciones/push/enviar', [
            'token' => 'token-api-1234567890',
            'titulo' => 'Título API',
            'cuerpo' => 'Cuerpo API',
            'url' => 'https://stockmind.com',
            'data' => ['tipo' => 'inventario', 'id' => 123],
        ])
            ->assertOk()
            ->assertJsonPath('data.name', 'projects/stockmind-90038/messages/api');

        Http::assertSent(fn (Request $request): bool => $request->data()['message']['token'] === 'token-api-1234567890');
    }

    public function test_un_usuario_sin_rol_admin_no_puede_enviar_push(): void
    {
        Sanctum::actingAs($this->crearUsuarioConRol('Aprendiz'));

        $this->postJson('/v1/notificaciones/push/enviar', [
            'token' => 'token-api-1234567890',
            'titulo' => 'Título API',
            'cuerpo' => 'Cuerpo API',
        ])->assertForbidden();
    }

    public function test_un_administrador_puede_consultar_la_configuracion_push(): void
    {
        Sanctum::actingAs($this->crearUsuarioConRol('Administrador'));

        $this->getJson('/v1/notificaciones/push/configuracion')
            ->assertOk()
            ->assertJsonPath('valido', true)
            ->assertJsonPath('project_id', 'stockmind-90038');
    }

    public function test_un_administrador_puede_enviar_push_a_todos_los_dispositivos_de_un_usuario(): void
    {
        $this->cachearToken();
        Http::fake([
            self::FCM_URL => Http::response([
                'name' => 'projects/stockmind-90038/messages/usuario-api',
            ], 200),
        ]);

        $destinatario = User::create([
            'nombre_1' => 'Destinatario',
            'apellido_1' => 'Prueba',
            'tipo_identidad' => 'CC',
            'numero_identidad' => '9876543210',
            'telefono' => '3009876543',
            'email' => 'destinatario-push@example.com',
            'password' => 'password123',
            'estado' => EstadoUsuario::Activo->value,
        ]);

        $token = 'token-destinatario-1234567890';
        PushSubscription::create([
            'user_id' => $destinatario->id,
            'token' => $token,
            'token_hash' => hash('sha256', $token),
        ]);

        Sanctum::actingAs($this->crearUsuarioConRol('Administrador'));

        $this->postJson('/v1/notificaciones/push/enviar-usuario', [
            'user_id' => $destinatario->id,
            'titulo' => 'Título',
            'cuerpo' => 'Cuerpo',
        ])
            ->assertOk()
            ->assertJsonPath('data.enviados', 1);

        Http::assertSent(fn (Request $request): bool => $request->data()['message']['token'] === $token);
    }

    public function test_el_endpoint_de_envio_valida_el_payload(): void
    {
        Sanctum::actingAs($this->crearUsuarioConRol('Administrador'));

        $this->postJson('/v1/notificaciones/push/enviar', [
            'token' => 'token con espacios',
            'titulo' => '',
            'cuerpo' => '',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['token', 'titulo', 'cuerpo']);
    }

    private function crearUsuarioConRol(string $prefijo): User
    {
        $rol = Rol::firstOrCreate(
            ['rol' => $prefijo],
            ['descripcion' => "Rol {$prefijo} de prueba"]
        );

        $usuario = User::create([
            'nombre_1' => $prefijo,
            'apellido_1' => 'Prueba',
            'tipo_identidad' => 'CC',
            'numero_identidad' => (string) random_int(9200000000, 9299999999),
            'telefono' => (string) random_int(3200000000, 3299999999),
            'email' => strtolower($prefijo) . '-' . uniqid() . '@example.com',
            'password' => 'password123',
            'estado' => EstadoUsuario::Activo->value,
        ]);

        $usuario->roles()->attach($rol);

        return $usuario;
    }

    private function cachearToken(string $token = 'token-oauth-de-prueba'): void
    {
        Cache::put(FirebasePushService::CACHE_TOKEN_KEY, [
            'access_token' => $token,
            'project_id' => 'stockmind-90038',
        ], now()->addHour());
    }
}
