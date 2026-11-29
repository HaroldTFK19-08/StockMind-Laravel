<?php

namespace Tests\Feature;

use App\Modules\Notificaciones\Models\PushSubscription;
use App\Modules\Roles\Models\Rol;
use App\Modules\Shared\Enums\EstadoUsuario;
use App\Modules\Usuarios\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PushSubscriptionsTest extends TestCase
{
    use RefreshDatabase;

    private int $secuencia = 0;

    public function test_registrar_token_push_asocia_el_dispositivo_al_usuario_autenticado(): void
    {
        $usuario = $this->crearUsuarioConRol('Aprendiz');
        Sanctum::actingAs($usuario);

        $token = 'fcm-token-usuario-a-1234567890';

        $this->postJson('/v1/notificaciones/push/registrar', ['token' => $token])
            ->assertCreated()
            ->assertJsonPath('data.token_preview', 'fcm-to...567890')
            ->assertJsonMissing(['token' => $token]);

        $this->assertDatabaseHas('push_subscriptions', [
            'user_id' => $usuario->id,
            'token' => $token,
            'token_hash' => hash('sha256', $token),
        ]);
    }

    public function test_registrar_el_mismo_token_no_crea_duplicados_y_lo_reasigna_al_usuario_actual(): void
    {
        $usuarioA = $this->crearUsuarioConRol('Aprendiz');
        $usuarioB = $this->crearUsuarioConRol('Instructor');
        $token = 'fcm-token-unico-1234567890';

        PushSubscription::create([
            'user_id' => $usuarioB->id,
            'token' => $token,
            'token_hash' => hash('sha256', $token),
        ]);

        Sanctum::actingAs($usuarioA);

        $this->postJson('/v1/notificaciones/push/registrar', ['token' => $token])
            ->assertCreated();

        $this->assertSame(1, PushSubscription::query()->count());
        $this->assertDatabaseHas('push_subscriptions', [
            'user_id' => $usuarioA->id,
            'token_hash' => hash('sha256', $token),
        ]);
        $this->assertDatabaseMissing('push_subscriptions', [
            'user_id' => $usuarioB->id,
            'token_hash' => hash('sha256', $token),
        ]);
    }

    public function test_listar_dispositivos_solo_muestra_los_del_usuario_y_no_expone_el_token_completo(): void
    {
        $usuarioA = $this->crearUsuarioConRol('Aprendiz');
        $usuarioB = $this->crearUsuarioConRol('Instructor');
        $tokenA = 'token-completo-del-usuario-a';
        $tokenB = 'token-completo-del-usuario-b';

        PushSubscription::create([
            'user_id' => $usuarioA->id,
            'token' => $tokenA,
            'token_hash' => hash('sha256', $tokenA),
        ]);
        PushSubscription::create([
            'user_id' => $usuarioB->id,
            'token' => $tokenB,
            'token_hash' => hash('sha256', $tokenB),
        ]);

        Sanctum::actingAs($usuarioA);

        $respuesta = $this->getJson('/v1/notificaciones/push/dispositivos')->assertOk();

        $respuesta->assertJsonCount(1);
        $respuesta->assertJsonPath('0.id', PushSubscription::where('user_id', $usuarioA->id)->firstOrFail()->id);
        $respuesta->assertJsonMissing(['token' => $tokenA]);
        $respuesta->assertJsonMissing(['token' => $tokenB]);
        $respuesta->assertJsonMissing(['token_preview' => substr($tokenB, 0, 6) . '...' . substr($tokenB, -6)]);
    }

    public function test_eliminar_token_push_no_permite_borrar_dispositivo_de_otro_usuario(): void
    {
        $usuarioA = $this->crearUsuarioConRol('Aprendiz');
        $usuarioB = $this->crearUsuarioConRol('Instructor');
        $tokenA = 'token-del-usuario-a-123456';
        $tokenB = 'token-del-usuario-b-123456';

        foreach ([[$usuarioA, $tokenA], [$usuarioB, $tokenB]] as [$usuario, $token]) {
            PushSubscription::create([
                'user_id' => $usuario->id,
                'token' => $token,
                'token_hash' => hash('sha256', $token),
            ]);
        }

        Sanctum::actingAs($usuarioA);

        $this->deleteJson('/v1/notificaciones/push/eliminar', ['token' => $tokenB])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('token');

        $this->assertSame(2, PushSubscription::query()->count());
    }

    public function test_eliminar_token_push_borra_solo_el_dispositivo_propio(): void
    {
        $usuarioA = $this->crearUsuarioConRol('Aprendiz');
        $usuarioB = $this->crearUsuarioConRol('Instructor');
        $tokenA = 'token-del-usuario-a-123456';
        $tokenB = 'token-del-usuario-b-123456';

        foreach ([[$usuarioA, $tokenA], [$usuarioB, $tokenB]] as [$usuario, $token]) {
            PushSubscription::create([
                'user_id' => $usuario->id,
                'token' => $token,
                'token_hash' => hash('sha256', $token),
            ]);
        }

        Sanctum::actingAs($usuarioA);

        $this->deleteJson('/v1/notificaciones/push/eliminar', ['token' => $tokenA])
            ->assertOk();

        $this->assertDatabaseMissing('push_subscriptions', ['token_hash' => hash('sha256', $tokenA)]);
        $this->assertDatabaseHas('push_subscriptions', [
            'user_id' => $usuarioB->id,
            'token_hash' => hash('sha256', $tokenB),
        ]);
    }

    public function test_eliminar_todos_los_dispositivos_push_afecta_solo_al_usuario_autenticado(): void
    {
        $usuarioA = $this->crearUsuarioConRol('Aprendiz');
        $usuarioB = $this->crearUsuarioConRol('Instructor');

        foreach ([$usuarioA, $usuarioA, $usuarioB] as $indice => $usuario) {
            $token = "token-de-prueba-{$indice}-1234567890";
            PushSubscription::create([
                'user_id' => $usuario->id,
                'token' => $token,
                'token_hash' => hash('sha256', $token),
            ]);
        }

        Sanctum::actingAs($usuarioA);

        $this->deleteJson('/v1/notificaciones/push/dispositivos')
            ->assertOk()
            ->assertJsonPath('cantidad', 2);

        $this->assertSame(0, PushSubscription::where('user_id', $usuarioA->id)->count());
        $this->assertSame(1, PushSubscription::where('user_id', $usuarioB->id)->count());
    }

    public function test_registrar_token_push_rechaza_tokens_con_espacios(): void
    {
        $usuario = $this->crearUsuarioConRol('Aprendiz');
        Sanctum::actingAs($usuario);

        $this->postJson('/v1/notificaciones/push/registrar', ['token' => 'token con espacios'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('token');

        $this->assertSame(0, PushSubscription::query()->count());
    }

    private function crearUsuarioConRol(string $prefijo): User
    {
        $this->secuencia++;

        $rol = Rol::firstOrCreate(
            ['rol' => $prefijo],
            ['descripcion' => "Rol {$prefijo} de prueba"]
        );

        $usuario = User::create([
            'nombre_1' => $prefijo,
            'apellido_1' => 'Prueba',
            'tipo_identidad' => 'CC',
            'numero_identidad' => (string) (9100000000 + $this->secuencia),
            'telefono' => (string) (3100000000 + $this->secuencia),
            'email' => strtolower($prefijo) . '-push-' . $this->secuencia . '@example.com',
            'password' => 'password123',
            'estado' => EstadoUsuario::Activo->value,
        ]);

        $usuario->roles()->attach($rol);

        return $usuario;
    }
}
