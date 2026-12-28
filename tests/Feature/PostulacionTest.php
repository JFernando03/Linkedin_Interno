<?php

namespace Tests\Feature;

use App\Models\Notificacion;
use App\Models\Postulacion;
use App\Models\User;
use App\Models\Vacante;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PostulacionTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<int, mixed> */
    private array $notificacionesIds = [];

    protected function tearDown(): void
    {
        if (!empty($this->notificacionesIds)) {
            $modelo = new Notificacion();
            Notificacion::whereIn($modelo->getKeyName(), $this->notificacionesIds)->delete();
            $this->notificacionesIds = [];
        }

        parent::tearDown();
    }

    private function registrarNotificacionCreada(?Notificacion $notificacion): void
    {
        if ($notificacion !== null && $notificacion->getKey() !== null) {
            $this->notificacionesIds[] = $notificacion->getKey();
        }
    }

    private function crearRol(int $idRol, string $nombre): int
    {
        return DB::table('roles')->insertGetId([
            'idRol' => $idRol,
            'rol' => $nombre,
        ], 'idRol');
    }

    private function crearIndustria(string $nombre = 'Tecnología y Software'): int
    {
        return DB::table('industrias')->insertGetId([
            'industria' => $nombre,
        ], 'idIndustria');
    }

    private function crearCarrera(string $nombre = 'Licenciatura en Informática', int $semestres = 9, ?int $idIndustria = null): int
    {
        $idIndustria ??= $this->crearIndustria();

        return DB::table('carreras')->insertGetId([
            'carrera' => $nombre,
            'semestres' => $semestres,
            'idIndustria' => $idIndustria,
        ], 'idCarrera');
    }

    private function crearModalidad(string $nombre = 'Remoto'): int
    {
        return DB::table('modalidades')->insertGetId([
            'nombre' => $nombre,
        ], 'idModalidad');
    }

    private function crearEstadoPostulacion(int $idEstado, string $nombre): void
    {
        DB::table('estadosPostulaciones')->insert([
            'idEstadoPostulacion' => $idEstado,
            'nombre' => $nombre,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function crearUsuario(int $idRol, string $email): User
    {
        return User::create([
            'idRol' => $idRol,
            'email' => $email,
            'password' => Hash::make('password123'),
            'telefono' => '6671234567',
        ]);
    }

    private function crearAlumnoPerfil(User $usuario, int $idCarrera, string $nombre = 'Ismael', string $apellidoPaterno = 'López'): void
    {
        DB::table('alumnos')->insert([
            'idUsuario' => $usuario->idUsuario,
            'idCarrera' => $idCarrera,
            'nombre' => $nombre,
            'apellidoPaterno' => $apellidoPaterno,
            'apellidoMaterno' => 'Ojeda',
            'semestre' => 9,
        ]);
    }

    private function crearEmpresaPerfil(User $usuario, int $idIndustria, string $nombreEmpresa = 'DevLab MX'): void
    {
        DB::table('empresas')->insert([
            'idUsuario' => $usuario->idUsuario,
            'idIndustria' => $idIndustria,
            'nombreEmpresa' => $nombreEmpresa,
            'paginaWeb' => 'https://devlab.example.com',
        ]);
    }

    private function crearVacante(User $empresa, int $idModalidad, string $puesto = 'Desarrollador Laravel'): Vacante
    {
        return Vacante::create([
            'idUsuario' => $empresa->idUsuario,
            'idModalidad' => $idModalidad,
            'puesto' => $puesto,
            'contenido' => 'Vacante backend PHP y Laravel',
            'sueldo_min' => 15000,
            'sueldo_max' => 25000,
            'published_at' => now(),
        ]);
    }

    public function test_alumno_puede_postularse_y_genera_notificacion_a_empresa()
    {
        $this->crearRol(1, 'Alumno');
        $this->crearRol(2, 'Empresa');
        $this->crearEstadoPostulacion(1, 'Pendiente');

        $idIndustria = $this->crearIndustria();
        $idCarrera = $this->crearCarrera('Licenciatura en Informática', 9, $idIndustria);
        $idModalidad = $this->crearModalidad();

        $empresa = $this->crearUsuario(2, 'empresa@test.com');
        $this->crearEmpresaPerfil($empresa, $idIndustria);

        $alumno = $this->crearUsuario(1, 'alumno@test.com');
        $this->crearAlumnoPerfil($alumno, $idCarrera, 'Ismael', 'López');

        $vacante = $this->crearVacante($empresa, $idModalidad, 'Backend Laravel');

        $response = $this->actingAs($alumno, 'sanctum')
            ->postJson('/api/postulaciones', [
                'idVacante' => $vacante->idVacante,
                'mensaje' => 'Me interesa participar en el proceso.',
            ]);

        $response->assertStatus(201)
            ->assertJson([
                'success' => true,
                'message' => 'Postulación enviada correctamente.',
                'postulacion' => [
                    'idVacante' => $vacante->idVacante,
                    'idUsuario' => $alumno->idUsuario,
                    'idEstadoPostulacion' => 1,
                    'mensaje' => 'Me interesa participar en el proceso.',
                ],
            ])
            ->assertJsonStructure([
                'postulacion' => [
                    'idPostulacion',
                    'vacante',
                    'estado',
                ],
            ]);

        $idPostulacion = (int) $response->json('postulacion.idPostulacion');

        $this->assertDatabaseHas('postulaciones', [
            'idPostulacion' => $idPostulacion,
            'idVacante' => $vacante->idVacante,
            'idUsuario' => $alumno->idUsuario,
            'idEstadoPostulacion' => 1,
        ]);

        $noti = Notificacion::where('tipo', 'nueva_postulacion')
            ->where('idUsuario', (int) $empresa->idUsuario)
            ->where('data.idPostulacion', $idPostulacion)
            ->first();

        $this->registrarNotificacionCreada($noti);

        $this->assertNotNull($noti);
        $this->assertSame('Nueva postulación', $noti->titulo);
        $this->assertSame('Ismael López se ha postulado a la vacante: Backend Laravel', $noti->mensaje);
        $this->assertFalse((bool) $noti->leido);
        $this->assertSame((int) $vacante->idVacante, (int) $noti->data['idVacante']);
        $this->assertSame((int) $alumno->idUsuario, (int) $noti->data['idUsuarioAlumno']);
    }

    public function test_store_rechaza_roles_no_alumno_datos_invalidos_y_postulacion_duplicada()
    {
        $this->crearRol(1, 'Alumno');
        $this->crearRol(2, 'Empresa');
        $this->crearRol(3, 'Administrador');
        $this->crearEstadoPostulacion(1, 'Pendiente');

        $idModalidad = $this->crearModalidad();
        $empresa = $this->crearUsuario(2, 'empresa@test.com');
        $admin = $this->crearUsuario(3, 'admin@test.com');
        $alumno = $this->crearUsuario(1, 'alumno@test.com');
        $vacante = $this->crearVacante($empresa, $idModalidad);

        // Roles no autorizados
        $this->actingAs($empresa, 'sanctum')
            ->postJson('/api/postulaciones', ['idVacante' => $vacante->idVacante])
            ->assertStatus(403);

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/postulaciones', ['idVacante' => $vacante->idVacante])
            ->assertStatus(403);

        // Validación 422
        $this->actingAs($alumno, 'sanctum')
            ->postJson('/api/postulaciones', [
                'idVacante' => 999999,
                'mensaje' => str_repeat('a', 1001),
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['idVacante', 'mensaje']);

        // Primera postulación válida
        $primera = $this->actingAs($alumno, 'sanctum')
            ->postJson('/api/postulaciones', ['idVacante' => $vacante->idVacante]);

        $primera->assertStatus(201);
        $idPostulacion = (int) $primera->json('postulacion.idPostulacion');

        $notis = Notificacion::where('tipo', 'nueva_postulacion')
            ->where('idUsuario', (int) $empresa->idUsuario)
            ->where('data.idPostulacion', $idPostulacion)
            ->get();

        foreach ($notis as $n) {
            $this->registrarNotificacionCreada($n);
        }

        // Segunda postulación duplicada -> 409 sin duplicar notificación
        $this->actingAs($alumno, 'sanctum')
            ->postJson('/api/postulaciones', ['idVacante' => $vacante->idVacante])
            ->assertStatus(409)
            ->assertJson([
                'success' => false,
                'message' => 'Ya te has postulado a esta vacante.',
            ]);

        $this->assertSame(
            1,
            Notificacion::where('tipo', 'nueva_postulacion')
                ->where('idUsuario', (int) $empresa->idUsuario)
                ->where('data.idPostulacion', $idPostulacion)
                ->count()
        );
    }

    public function test_alumno_puede_listar_sus_postulaciones_y_otros_roles_reciben_403()
    {
        $this->crearRol(1, 'Alumno');
        $this->crearRol(2, 'Empresa');
        $this->crearRol(3, 'Administrador');
        $this->crearEstadoPostulacion(1, 'Pendiente');

        $idIndustria = $this->crearIndustria();
        $idModalidad = $this->crearModalidad();

        $empresa = $this->crearUsuario(2, 'empresa@test.com');
        $this->crearEmpresaPerfil($empresa, $idIndustria);

        $admin = $this->crearUsuario(3, 'admin@test.com');
        $alumno1 = $this->crearUsuario(1, 'alumno1@test.com');
        $alumno2 = $this->crearUsuario(1, 'alumno2@test.com');

        $vacante = $this->crearVacante($empresa, $idModalidad);

        $postulacionMia = Postulacion::create([
            'idVacante' => $vacante->idVacante,
            'idUsuario' => $alumno1->idUsuario,
            'idEstadoPostulacion' => 1,
            'mensaje' => 'Postulación mía',
        ]);

        Postulacion::create([
            'idVacante' => $vacante->idVacante,
            'idUsuario' => $alumno2->idUsuario,
            'idEstadoPostulacion' => 1,
            'mensaje' => 'Postulación ajena',
        ]);

        $this->actingAs($alumno1, 'sanctum')
            ->getJson('/api/postulaciones/alumno')
            ->assertStatus(200)
            ->assertJson(['success' => true])
            ->assertJsonCount(1, 'postulaciones.data')
            ->assertJsonPath('postulaciones.data.0.idPostulacion', $postulacionMia->idPostulacion)
            ->assertJsonPath('postulaciones.per_page', 10)
            ->assertJsonStructure([
                'postulaciones' => [
                    'data' => [
                        '*' => [
                            'vacante' => [
                                'usuario' => ['empresa'],
                                'modalidad',
                            ],
                            'estado',
                        ],
                    ],
                ],
            ]);

        $this->actingAs($empresa, 'sanctum')
            ->getJson('/api/postulaciones/alumno')
            ->assertStatus(403)
            ->assertJson([
                'success' => false,
                'message' => 'Solo los alumnos pueden consultar sus postulaciones.',
            ]);

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/postulaciones/alumno')
            ->assertStatus(403);
    }

    public function test_empresa_duena_o_admin_pueden_listar_postulantes_y_manejar_errores()
    {
        $this->crearRol(1, 'Alumno');
        $this->crearRol(2, 'Empresa');
        $this->crearRol(3, 'Administrador');
        $this->crearEstadoPostulacion(1, 'Pendiente');

        $idCarrera = $this->crearCarrera();
        $idModalidad = $this->crearModalidad();

        $empresaDuena = $this->crearUsuario(2, 'duena@empresa.com');
        $otraEmpresa = $this->crearUsuario(2, 'otra@empresa.com');
        $admin = $this->crearUsuario(3, 'admin@test.com');
        $alumno = $this->crearUsuario(1, 'alumno@test.com');
        $this->crearAlumnoPerfil($alumno, $idCarrera);

        $vacante = $this->crearVacante($empresaDuena, $idModalidad);

        $postulacion = Postulacion::create([
            'idVacante' => $vacante->idVacante,
            'idUsuario' => $alumno->idUsuario,
            'idEstadoPostulacion' => 1,
        ]);

        // Dueña
        $this->actingAs($empresaDuena, 'sanctum')
            ->getJson("/api/vacantes/{$vacante->idVacante}/postulaciones")
            ->assertStatus(200)
            ->assertJson(['success' => true])
            ->assertJsonCount(1, 'postulaciones.data')
            ->assertJsonPath('postulaciones.data.0.idPostulacion', $postulacion->idPostulacion)
            ->assertJsonStructure([
                'postulaciones' => [
                    'data' => [
                        '*' => [
                            'usuario' => ['alumno'],
                            'estado',
                        ],
                    ],
                ],
            ]);

        // Administrador
        $this->actingAs($admin, 'sanctum')
            ->getJson("/api/vacantes/{$vacante->idVacante}/postulaciones")
            ->assertStatus(200)
            ->assertJsonCount(1, 'postulaciones.data');

        // Otra empresa y alumno -> 403
        $this->actingAs($otraEmpresa, 'sanctum')
            ->getJson("/api/vacantes/{$vacante->idVacante}/postulaciones")
            ->assertStatus(403)
            ->assertJson([
                'success' => false,
                'message' => 'No tienes permiso para ver los postulantes de esta vacante.',
            ]);

        $this->actingAs($alumno, 'sanctum')
            ->getJson("/api/vacantes/{$vacante->idVacante}/postulaciones")
            ->assertStatus(403);

        // Vacante inexistente -> 404
        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/vacantes/999999/postulaciones')
            ->assertStatus(404);
    }

    public function test_empresa_duena_o_admin_pueden_actualizar_estado_y_valida_permisos()
    {
        $this->crearRol(1, 'Alumno');
        $this->crearRol(2, 'Empresa');
        $this->crearRol(3, 'Administrador');
        $this->crearEstadoPostulacion(1, 'Pendiente');
        $this->crearEstadoPostulacion(2, 'En revisión');
        $this->crearEstadoPostulacion(3, 'Aceptada');

        $idModalidad = $this->crearModalidad();

        $empresaDuena = $this->crearUsuario(2, 'duena@empresa.com');
        $otraEmpresa = $this->crearUsuario(2, 'otra@empresa.com');
        $admin = $this->crearUsuario(3, 'admin@test.com');
        $alumno = $this->crearUsuario(1, 'alumno@test.com');

        $vacante = $this->crearVacante($empresaDuena, $idModalidad);

        $postulacion = Postulacion::create([
            'idVacante' => $vacante->idVacante,
            'idUsuario' => $alumno->idUsuario,
            'idEstadoPostulacion' => 1,
        ]);

        // Empresa dueña cambia a En revisión (2)
        $this->actingAs($empresaDuena, 'sanctum')
            ->patchJson("/api/postulaciones/{$postulacion->idPostulacion}/estado", [
                'idEstadoPostulacion' => 2,
            ])
            ->assertStatus(200)
            ->assertJson([
                'success' => true,
                'message' => 'Estado de la postulación actualizado.',
                'postulacion' => [
                    'idPostulacion' => $postulacion->idPostulacion,
                    'idEstadoPostulacion' => 2,
                    'estado' => [
                        'idEstadoPostulacion' => 2,
                        'nombre' => 'En revisión',
                    ],
                ],
            ]);

        // Admin cambia a Aceptada (3)
        $this->actingAs($admin, 'sanctum')
            ->patchJson("/api/postulaciones/{$postulacion->idPostulacion}/estado", [
                'idEstadoPostulacion' => 3,
            ])
            ->assertStatus(200)
            ->assertJsonPath('postulacion.estado.nombre', 'Aceptada');

        $this->assertDatabaseHas('postulaciones', [
            'idPostulacion' => $postulacion->idPostulacion,
            'idEstadoPostulacion' => 3,
        ]);

        // Otra empresa -> 403
        $this->actingAs($otraEmpresa, 'sanctum')
            ->patchJson("/api/postulaciones/{$postulacion->idPostulacion}/estado", [
                'idEstadoPostulacion' => 1,
            ])
            ->assertStatus(403)
            ->assertJson([
                'success' => false,
                'message' => 'No tienes permiso para modificar esta postulación.',
            ]);

        // Alumno -> 403 (Form Request)
        $this->actingAs($alumno, 'sanctum')
            ->patchJson("/api/postulaciones/{$postulacion->idPostulacion}/estado", [
                'idEstadoPostulacion' => 3,
            ])
            ->assertStatus(403);

        // Estado inválido -> 422
        $this->actingAs($empresaDuena, 'sanctum')
            ->patchJson("/api/postulaciones/{$postulacion->idPostulacion}/estado", [
                'idEstadoPostulacion' => 999,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['idEstadoPostulacion']);

        // Postulación inexistente -> 404
        $this->actingAs($empresaDuena, 'sanctum')
            ->patchJson('/api/postulaciones/999999/estado', [
                'idEstadoPostulacion' => 2,
            ])
            ->assertStatus(404);
    }
}