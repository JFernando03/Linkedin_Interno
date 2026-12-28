<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Notificacion;
use App\Models\Publicacion;
use App\Models\Vacante;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PerfilTest extends TestCase
{
    use RefreshDatabase;

    private function crearRol(int $idRol, string $nombre): int
    {
        return DB::table('roles')->insertGetId([
            'idRol' => $idRol,
            'rol' => $nombre,
        ], 'idRol');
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

    private function crearCarrera(string $carrera, int $semestres, ?int $idIndustria = null): int
    {
        $idIndustria ??= $this->crearIndustria();

        return DB::table('carreras')->insertGetId([
            'carrera' => $carrera,
            'semestres' => $semestres,
            'idIndustria' => $idIndustria,
        ], 'idCarrera');
    }

    private function crearIndustria(): int
    {
        return DB::table('industrias')->insertGetId([
            'industria' => 'Tecnología y Software',
        ], 'idIndustria');
    }

    private function crearAlumnoPerfil(User $usuario, int $idCarrera): void
    {
        $data = [
            'idUsuario' => $usuario->idUsuario,
            'idCarrera' => $idCarrera,
            'nombre' => 'Ismael',
            'apellidoPaterno' => 'López',
            'apellidoMaterno' => 'Pérez',
            'semestre' => 9,
        ];

        if (Schema::hasColumn('alumnos', 'created_at')) {
            $data['created_at'] = now();
            $data['updated_at'] = now();
        }

        DB::table('alumnos')->insert($data);
    }

    private function crearEmpresaPerfil(User $usuario, int $idIndustria): void
    {
        $data = [
            'idUsuario' => $usuario->idUsuario,
            'idIndustria' => $idIndustria,
            'nombreEmpresa' => 'DevLab MX',
            'paginaWeb' => 'https://devlab.example.com',
        ];

        if (Schema::hasColumn('empresas', 'created_at')) {
            $data['created_at'] = now();
            $data['updated_at'] = now();
        }

        DB::table('empresas')->insert($data);
    }

    private function crearAdministradorPerfil(
        User $usuario,
        string $username = 'admin_soporte',
        string $numeroEmpleado = 'EMP-001'
    ): void {
        DB::table('administradores')->insert([
            'idUsuario' => $usuario->idUsuario,
            'username' => $username,
            'numeroEmpleado' => $numeroEmpleado,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_alumno_autenticado_puede_ver_su_perfil()
    {
        $this->crearRol(1, 'Alumno');
        $idCarrera = $this->crearCarrera('Licenciatura en Informática', 9);
        $usuario = $this->crearUsuario(1, 'alumno@test.com');
        $this->crearAlumnoPerfil($usuario, $idCarrera);

        $response = $this->actingAs($usuario, 'sanctum')
            ->getJson('/api/perfil');

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'message' => 'Perfil obtenido correctamente',
                'usuario' => [
                    'idUsuario' => $usuario->idUsuario,
                    'email' => 'alumno@test.com',
                    'alumno' => [
                        'idCarrera' => $idCarrera,
                        'carrera' => [
                            'idCarrera' => $idCarrera,
                        ],
                    ],
                ],
            ])
            ->assertJsonStructure([
                'usuario' => [
                    'alumno' => [
                        'carrera',
                        'habilidades',
                    ],
                ],
            ]);
    }

    public function test_empresa_autenticada_puede_ver_su_perfil()
    {
        $this->crearRol(2, 'Empresa');
        $idIndustria = $this->crearIndustria('Tecnología y Software');
        $usuario = $this->crearUsuario(2, 'empresa@test.com');
        $this->crearEmpresaPerfil($usuario, $idIndustria);

        $response = $this->actingAs($usuario, 'sanctum')
            ->getJson('/api/perfil');

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'message' => 'Perfil obtenido correctamente',
                'usuario' => [
                    'idUsuario' => $usuario->idUsuario,
                    'email' => 'empresa@test.com',
                    'empresa' => [
                        'idIndustria' => $idIndustria,
                        'industria' => [
                            'idIndustria' => $idIndustria,
                        ],
                    ],
                ],
            ])
            ->assertJsonStructure([
                'usuario' => [
                    'empresa' => [
                        'industria',
                    ],
                ],
            ]);
    }

    public function test_puede_ver_perfil_publico_de_alumno_por_id()
    {
        $this->crearRol(1, 'Alumno');
        $this->crearRol(2, 'Empresa');

        $idCarrera = $this->crearCarrera('Licenciatura en Informática', 9);
        $alumnoUser = $this->crearUsuario(1, 'alumno@test.com');
        $this->crearAlumnoPerfil($alumnoUser, $idCarrera);

        $viewer = $this->crearUsuario(2, 'viewer@test.com');

        $response = $this->actingAs($viewer, 'sanctum')
            ->getJson("/api/usuarios/{$alumnoUser->idUsuario}/perfil");

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'message' => 'Perfil obtenido correctamente',
                'usuario' => [
                    'idUsuario' => $alumnoUser->idUsuario,
                    'email' => 'alumno@test.com',
                    'alumno' => [
                        'idCarrera' => $idCarrera,
                        'carrera' => [
                            'idCarrera' => $idCarrera,
                        ],
                    ],
                ],
            ])
            ->assertJsonStructure([
                'usuario' => [
                    'alumno' => [
                        'carrera',
                        'habilidades',
                    ],
                ],
            ]);

        $notFoundResponse = $this->actingAs($viewer, 'sanctum')
            ->getJson('/api/usuarios/999999/perfil');

        $notFoundResponse->assertStatus(404);
    }

    public function test_puede_ver_perfil_publico_de_empresa_por_id()
    {
        $this->crearRol(1, 'Alumno');
        $this->crearRol(2, 'Empresa');

        $idIndustria = $this->crearIndustria('Tecnología y Software');
        $empresaUser = $this->crearUsuario(2, 'empresa@test.com');
        $this->crearEmpresaPerfil($empresaUser, $idIndustria);

        $viewer = $this->crearUsuario(1, 'viewer@test.com');

        $response = $this->actingAs($viewer, 'sanctum')
            ->getJson("/api/usuarios/{$empresaUser->idUsuario}/perfil");

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'message' => 'Perfil obtenido correctamente',
                'usuario' => [
                    'idUsuario' => $empresaUser->idUsuario,
                    'email' => 'empresa@test.com',
                    'empresa' => [
                        'idIndustria' => $idIndustria,
                        'industria' => [
                            'idIndustria' => $idIndustria,
                        ],
                    ],
                ],
            ])
            ->assertJsonStructure([
                'usuario' => [
                    'empresa' => [
                        'industria',
                    ],
                ],
            ]);
    }

    public function test_alumno_puede_actualizar_perfil_y_archivos()
    {
        Storage::fake('public');

        $this->crearRol(1, 'Alumno');
        $idCarreraOriginal = $this->crearCarrera('Licenciatura en Informática', 9);
        $idCarreraNueva = $this->crearCarrera('Ingeniería de Software', 9);

        $usuario = $this->crearUsuario(1, 'alumno@test.com');
        $this->crearAlumnoPerfil($usuario, $idCarreraOriginal);

        $avatar = UploadedFile::fake()->image('avatar.jpg', 200, 200);
        $curriculum = UploadedFile::fake()->create('cv.pdf', 500, 'application/pdf');

        $response = $this->actingAs($usuario, 'sanctum')
            ->putJson('/api/perfil', [
                'sobreMi' => 'Desarrollador backend y móvil',
                'telefono' => '6679876543',
                'nombre' => 'Ismael Actualizado',
                'semestre' => 9,
                'idCarrera' => $idCarreraNueva,
                'avatar' => $avatar,
                'curriculum' => $curriculum,
            ]);

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'message' => 'Perfil actualizado exitosamente',
            ]);

        $usuario->refresh();
        $this->assertSame('Desarrollador backend y móvil', $usuario->sobreMi);
        $this->assertSame('6679876543', $usuario->telefono);
        $this->assertNotNull($usuario->avatar);
        Storage::disk('public')->assertExists($usuario->avatar);

        $alumno = DB::table('alumnos')->where('idUsuario', $usuario->idUsuario)->first();
        $this->assertSame('Ismael Actualizado', $alumno->nombre);
        $this->assertSame($idCarreraNueva, (int) $alumno->idCarrera);
        $this->assertNotNull($alumno->curriculum);
        Storage::disk('public')->assertExists($alumno->curriculum);
    }

    public function test_empresa_puede_actualizar_su_perfil()
    {
        $this->crearRol(2, 'Empresa');
        $idIndustriaOriginal = $this->crearIndustria('Tecnología y Software');
        $idIndustriaNueva = $this->crearIndustria('Consultoría TI');

        $usuario = $this->crearUsuario(2, 'empresa@test.com');
        $this->crearEmpresaPerfil($usuario, $idIndustriaOriginal);

        $response = $this->actingAs($usuario, 'sanctum')
            ->putJson('/api/perfil', [
                'sobreMi' => 'Empresa enfocada en desarrollo de software',
                'telefono' => '6675551234',
                'nombreEmpresa' => 'DevLab Actualizada',
                'idIndustria' => $idIndustriaNueva,
                'paginaWeb' => 'https://devlab-actualizada.example.com',
            ]);

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'message' => 'Perfil actualizado exitosamente',
            ]);

        $usuario->refresh();
        $this->assertSame('Empresa enfocada en desarrollo de software', $usuario->sobreMi);
        $this->assertSame('6675551234', $usuario->telefono);

        $empresa = DB::table('empresas')->where('idUsuario', $usuario->idUsuario)->first();
        $this->assertSame('DevLab Actualizada', $empresa->nombreEmpresa);
        $this->assertSame($idIndustriaNueva, (int) $empresa->idIndustria);
        $this->assertSame('https://devlab-actualizada.example.com', $empresa->paginaWeb);
    }

    public function test_update_valida_datos_invalidos_y_email_duplicado()
    {
        $this->crearRol(1, 'Alumno');
        $usuario1 = $this->crearUsuario(1, 'uno@test.com');
        $this->crearUsuario(1, 'dos@test.com');

        $response = $this->actingAs($usuario1, 'sanctum')
            ->putJson('/api/perfil', [
                'email' => 'dos@test.com',
                'telefono' => '123', // debe tener 10 dígitos
            ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['email', 'telefono']);
    }

    public function test_administrador_puede_ver_y_actualizar_su_propio_perfil_y_perfil_publico()
    {
        $this->crearRol(1, 'Alumno');
        $this->crearRol(3, 'Administrador');

        $admin = $this->crearUsuario(3, 'admin@test.com');
        $this->crearAdministradorPerfil($admin, 'admin_uno', 'EMP-001');

        $otroAdmin = $this->crearUsuario(3, 'admin2@test.com');
        $this->crearAdministradorPerfil($otroAdmin, 'admin_dos', 'EMP-002');

        $viewer = $this->crearUsuario(1, 'alumno@test.com');

        // Ver perfil propio
        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/perfil')
            ->assertStatus(200)
            ->assertJsonPath('usuario.administrador.username', 'admin_uno')
            ->assertJsonPath('usuario.administrador.numeroEmpleado', 'EMP-001');

        // Ver perfil público de administrador
        $this->actingAs($viewer, 'sanctum')
            ->getJson("/api/usuarios/{$admin->idUsuario}/perfil")
            ->assertStatus(200)
            ->assertJsonPath('usuario.administrador.username', 'admin_uno');

        // Actualizar perfil propio
        $this->actingAs($admin, 'sanctum')
            ->putJson('/api/perfil', [
                'sobreMi' => 'Soporte técnico UAS',
                'username' => 'admin_actualizado',
                'numeroEmpleado' => 'EMP-001', // propio, no debe chocar consigo mismo
            ])
            ->assertStatus(200)
            ->assertJsonPath('usuario.sobreMi', 'Soporte técnico UAS')
            ->assertJsonPath('usuario.administrador.username', 'admin_actualizado');

        // Unicidad frente a otro administrador -> 422
        $this->actingAs($admin, 'sanctum')
            ->putJson('/api/perfil', [
                'username' => 'admin_dos',
                'numeroEmpleado' => 'EMP-002',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['username', 'numeroEmpleado']);
    }

    public function test_admin_puede_editar_perfil_de_alumno_reemplazar_archivos_y_genera_notificacion()
    {
        Storage::fake('public');

        $this->crearRol(1, 'Alumno');
        $this->crearRol(3, 'Administrador');

        $idCarreraOriginal = $this->crearCarrera('Licenciatura en Informática', 9);
        $idCarreraNueva = $this->crearCarrera('Ingeniería de Software', 9);

        $admin = $this->crearUsuario(3, 'admin@test.com');
        $alumnoUser = $this->crearUsuario(1, 'alumno@test.com');
        $this->crearAlumnoPerfil($alumnoUser, $idCarreraOriginal);

        $avatarAnterior = 'avatars/viejo.jpg';
        $cvAnterior = 'curriculums/viejo.pdf';
        Storage::disk('public')->put($avatarAnterior, 'avatar viejo');
        Storage::disk('public')->put($cvAnterior, 'cv viejo');

        $alumnoUser->update(['avatar' => $avatarAnterior]);
        DB::table('alumnos')
            ->where('idUsuario', $alumnoUser->idUsuario)
            ->update(['curriculum' => $cvAnterior]);

        $nuevoAvatar = UploadedFile::fake()->image('nuevo_avatar.png');
        $nuevoCv = UploadedFile::fake()->create('nuevo_cv.pdf', 200, 'application/pdf');

        $notisIds = [];

        try {
            $response = $this->actingAs($admin, 'sanctum')
                ->putJson("/api/usuarios/{$alumnoUser->idUsuario}/perfil", [
                    'sobreMi' => 'Corregido por soporte',
                    'telefono' => '6671112233',
                    'nombre' => 'Nombre Soporte',
                    'idCarrera' => $idCarreraNueva,
                    'avatar' => $nuevoAvatar,
                    'curriculum' => $nuevoCv,
                ]);

            $response->assertStatus(200)
                ->assertJson([
                    'success' => true,
                    'message' => 'Perfil actualizado exitosamente por soporte.',
                ])
                ->assertJsonStructure([
                    'usuario' => [
                        'rol',
                        'alumno' => ['carrera', 'habilidades'],
                    ],
                ]);

            $alumnoUser->refresh();
            $this->assertSame('Corregido por soporte', $alumnoUser->sobreMi);
            $this->assertSame('6671112233', $alumnoUser->telefono);
            Storage::disk('public')->assertMissing($avatarAnterior);
            Storage::disk('public')->assertExists($alumnoUser->avatar);

            $alumno = DB::table('alumnos')->where('idUsuario', $alumnoUser->idUsuario)->first();
            $this->assertSame('Nombre Soporte', $alumno->nombre);
            $this->assertSame($idCarreraNueva, (int) $alumno->idCarrera);
            Storage::disk('public')->assertMissing($cvAnterior);
            Storage::disk('public')->assertExists($alumno->curriculum);

            $noti = Notificacion::where('tipo', 'soporte_perfil')
                ->where('idUsuario', (int) $alumnoUser->idUsuario)
                ->first();

            $this->assertNotNull($noti);
            $notisIds[] = $noti->getKey();
            $this->assertSame('Perfil actualizado por soporte', $noti->titulo);
        } finally {
            if (!empty($notisIds)) {
                $modelo = new Notificacion();
                Notificacion::whereIn($modelo->getKeyName(), $notisIds)->delete();
            }
        }
    }

    public function test_admin_puede_editar_perfil_de_empresa()
    {
        $this->crearRol(2, 'Empresa');
        $this->crearRol(3, 'Administrador');

        $idIndustriaOriginal = $this->crearIndustria();
        $idIndustriaNueva = $this->crearIndustria();

        $admin = $this->crearUsuario(3, 'admin@test.com');
        $empresaUser = $this->crearUsuario(2, 'empresa@test.com');
        $this->crearEmpresaPerfil($empresaUser, $idIndustriaOriginal);

        $notisIds = [];

        try {
            $this->actingAs($admin, 'sanctum')
                ->putJson("/api/usuarios/{$empresaUser->idUsuario}/perfil", [
                    'nombreEmpresa' => 'Empresa Corregida',
                    'idIndustria' => $idIndustriaNueva,
                    'paginaWeb' => 'https://corregida.example.com',
                ])
                ->assertStatus(200)
                ->assertJsonPath('usuario.empresa.nombreEmpresa', 'Empresa Corregida')
                ->assertJsonStructure([
                    'usuario' => [
                        'rol',
                        'empresa' => ['industria'],
                    ],
                ]);

            $this->assertDatabaseHas('empresas', [
                'idUsuario' => $empresaUser->idUsuario,
                'nombreEmpresa' => 'Empresa Corregida',
                'idIndustria' => $idIndustriaNueva,
                'paginaWeb' => 'https://corregida.example.com',
            ]);

            $notis = Notificacion::where('tipo', 'soporte_perfil')
                ->where('idUsuario', (int) $empresaUser->idUsuario)
                ->get();

            foreach ($notis as $n) {
                $notisIds[] = $n->getKey();
            }

            $this->assertCount(1, $notis);
        } finally {
            if (!empty($notisIds)) {
                $modelo = new Notificacion();
                Notificacion::whereIn($modelo->getKeyName(), $notisIds)->delete();
            }
        }
    }

    public function test_update_by_admin_maneja_permisos_no_encontrado_y_validaciones()
    {
        $this->crearRol(1, 'Alumno');
        $this->crearRol(2, 'Empresa');
        $this->crearRol(3, 'Administrador');

        $admin = $this->crearUsuario(3, 'admin@test.com');
        $otroAdmin = $this->crearUsuario(3, 'otro.admin@test.com');
        $alumno = $this->crearUsuario(1, 'alumno@test.com');
        $empresa = $this->crearUsuario(2, 'empresa@test.com');

        // No administradores -> 403
        $this->actingAs($alumno, 'sanctum')
            ->putJson("/api/usuarios/{$empresa->idUsuario}/perfil", ['sobreMi' => 'Intento'])
            ->assertStatus(403);

        $this->actingAs($empresa, 'sanctum')
            ->putJson("/api/usuarios/{$alumno->idUsuario}/perfil", ['sobreMi' => 'Intento'])
            ->assertStatus(403);

        // No debe filtrar 422 al intentar editar un admin ni un ID inexistente
        $this->actingAs($admin, 'sanctum')
            ->putJson("/api/usuarios/{$otroAdmin->idUsuario}/perfil", ['email' => 'alumno@test.com'])
            ->assertStatus(403)
            ->assertJson([
                'success' => false,
                'message' => 'No puedes editar cuentas de administrador desde este endpoint. Usa PUT /perfil para tu propia cuenta.',
            ]);

        $this->actingAs($admin, 'sanctum')
            ->putJson('/api/usuarios/999999/perfil', ['email' => 'no-valido'])
            ->assertStatus(404)
            ->assertJson([
                'success' => false,
                'message' => 'Usuario no encontrado.',
            ]);

        // Validación 422 sobre usuario editable
        $this->actingAs($admin, 'sanctum')
            ->putJson("/api/usuarios/{$alumno->idUsuario}/perfil", [
                'email' => 'empresa@test.com',
                'telefono' => '123',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['email', 'telefono']);
    }

    public function test_admin_puede_suspender_y_reactivar_usuario_revocando_tokens()
    {
        $this->crearRol(1, 'Alumno');
        $this->crearRol(3, 'Administrador');

        $admin = $this->crearUsuario(3, 'admin@test.com');
        $otroAdmin = $this->crearUsuario(3, 'otro.admin@test.com');
        $alumno = $this->crearUsuario(1, 'alumno@test.com');

        $alumno->createToken('auth_token');
        $this->assertCount(1, $alumno->tokens);

        // Suspender
        $this->actingAs($admin, 'sanctum')
            ->patchJson("/api/usuarios/{$alumno->idUsuario}/estado", [
                'activo' => false,
                'motivo_suspension' => 'Conducta inapropiada',
            ])
            ->assertStatus(200)
            ->assertJson([
                'success' => true,
                'message' => 'Cuenta suspendida exitosamente.',
                'usuario' => [
                    'idUsuario' => $alumno->idUsuario,
                    'activo' => false,
                    'motivo_suspension' => 'Conducta inapropiada',
                ],
            ]);

        $alumno->refresh();
        $this->assertFalse($alumno->activo);
        $this->assertSame('Conducta inapropiada', $alumno->motivo_suspension);
        $this->assertNotNull($alumno->suspendido_at);
        $this->assertSame(0, $alumno->tokens()->count());

        // Reactivar
        $this->actingAs($admin, 'sanctum')
            ->patchJson("/api/usuarios/{$alumno->idUsuario}/estado", [
                'activo' => true,
            ])
            ->assertStatus(200)
            ->assertJson([
                'success' => true,
                'message' => 'Cuenta reactivada exitosamente.',
                'usuario' => [
                    'idUsuario' => $alumno->idUsuario,
                    'activo' => true,
                    'motivo_suspension' => null,
                    'suspendido_at' => null,
                ],
            ]);

        // Restricciones y errores
        $this->actingAs($alumno, 'sanctum')
            ->patchJson("/api/usuarios/{$alumno->idUsuario}/estado", ['activo' => false])
            ->assertStatus(403);

        $this->actingAs($admin, 'sanctum')
            ->patchJson("/api/usuarios/{$otroAdmin->idUsuario}/estado", ['activo' => false])
            ->assertStatus(403)
            ->assertJson([
                'success' => false,
                'message' => 'No puedes suspender ni cambiar el estado de una cuenta de administrador.',
            ]);

        $this->actingAs($admin, 'sanctum')
            ->patchJson('/api/usuarios/999999/estado', ['activo' => false])
            ->assertStatus(404)
            ->assertJson([
                'success' => false,
                'message' => 'Usuario no encontrado.',
            ]);

        $this->actingAs($admin, 'sanctum')
            ->patchJson("/api/usuarios/{$alumno->idUsuario}/estado", [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['activo']);
    }

    public function test_admin_puede_eliminar_alumno_en_cascada_archivos_y_notificacion()
    {
        Storage::fake('public');

        $this->crearRol(1, 'Alumno');
        $this->crearRol(2, 'Empresa');
        $this->crearRol(3, 'Administrador');

        $idIndustria = $this->crearIndustria();
        $idCarrera = $this->crearCarrera('Licenciatura en Informática', 9, $idIndustria);
        $idModalidad = DB::table('modalidades')->insertGetId(['nombre' => 'Remoto'], 'idModalidad');
        DB::table('estadosPostulaciones')->insert([
            'idEstadoPostulacion' => 1,
            'nombre' => 'Pendiente',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $admin = $this->crearUsuario(3, 'admin@test.com');
        $empresa = $this->crearUsuario(2, 'empresa@test.com');
        $this->crearEmpresaPerfil($empresa, $idIndustria);

        $alumnoUser = $this->crearUsuario(1, 'borrar@alumno.com');
        $this->crearAlumnoPerfil($alumnoUser, $idCarrera);
        $alumnoId = DB::table('alumnos')->where('idUsuario', $alumnoUser->idUsuario)->value('idAlumno');

        // Archivos simulados
        Storage::disk('public')->put('avatars/alumno.jpg', 'img');
        Storage::disk('public')->put('curriculums/alumno.pdf', 'pdf');
        Storage::disk('public')->put('publicaciones/alumno_pub.jpg', 'pub');

        $alumnoUser->update(['avatar' => 'avatars/alumno.jpg']);
        DB::table('alumnos')->where('idAlumno', $alumnoId)->update(['curriculum' => 'curriculums/alumno.pdf']);

        // Token, habilidad, publicación, vacante ajena y postulación
        $alumnoUser->createToken('auth_token');
        $idHabilidad = DB::table('habilidades')->insertGetId(['nombre' => 'PHP'], 'idHabilidad');
        $idNivel = DB::table('niveles')->insertGetId(['nombre' => 'Intermedio'], 'idNivel');
        DB::table('alumno_habilidades')->insert([
            'idAlumno' => $alumnoId,
            'idHabilidad' => $idHabilidad,
            'idNivel' => $idNivel,
        ]);

        $publicacion = Publicacion::create([
            'idUsuario' => $alumnoUser->idUsuario,
            'titulo' => 'Mi publicación',
            'contenido' => 'Contenido',
            'multimedia' => 'publicaciones/alumno_pub.jpg',
        ]);

        $vacante = Vacante::create([
            'idUsuario' => $empresa->idUsuario,
            'idModalidad' => $idModalidad,
            'puesto' => 'Backend',
            'contenido' => 'Descripción',
        ]);

        $idPostulacion = DB::table('postulaciones')->insertGetId([
            'idVacante' => $vacante->idVacante,
            'idUsuario' => $alumnoUser->idUsuario,
            'idEstadoPostulacion' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ], 'idPostulacion');

        $noti = Notificacion::create([
            'idUsuario' => (int) $alumnoUser->idUsuario,
            'titulo' => 'Aviso',
            'mensaje' => 'Prueba de borrado',
            'tipo' => 'sistema',
            'leido' => false,
        ]);

        try {
            $this->actingAs($admin, 'sanctum')
                ->deleteJson("/api/usuarios/{$alumnoUser->idUsuario}")
                ->assertStatus(200)
                ->assertJson([
                    'success' => true,
                    'message' => 'Cuenta eliminada exitosamente.',
                ]);

            $this->assertDatabaseMissing('usuarios', ['idUsuario' => $alumnoUser->idUsuario]);
            $this->assertDatabaseMissing('alumnos', ['idAlumno' => $alumnoId]);
            $this->assertDatabaseMissing('alumno_habilidades', ['idAlumno' => $alumnoId]);
            $this->assertDatabaseMissing('publicaciones', ['idPublicacion' => $publicacion->idPublicacion]);
            $this->assertDatabaseMissing('postulaciones', ['idPostulacion' => $idPostulacion]);
            $this->assertDatabaseMissing('personal_access_tokens', [
                'tokenable_id' => $alumnoUser->idUsuario,
                'tokenable_type' => User::class,
            ]);
            // La vacante de la empresa debe permanecer intacta
            $this->assertDatabaseHas('vacantes', ['idVacante' => $vacante->idVacante]);

            Storage::disk('public')->assertMissing('avatars/alumno.jpg');
            Storage::disk('public')->assertMissing('curriculums/alumno.pdf');
            Storage::disk('public')->assertMissing('publicaciones/alumno_pub.jpg');

            $this->assertNull(Notificacion::find($noti->getKey()));
        } finally {
            $modelo = new Notificacion();
            Notificacion::where($modelo->getKeyName(), $noti->getKey())->delete();
        }
    }

    public function test_admin_puede_eliminar_empresa_en_cascada_y_maneja_permisos_y_404()
    {
        Storage::fake('public');

        $this->crearRol(1, 'Alumno');
        $this->crearRol(2, 'Empresa');
        $this->crearRol(3, 'Administrador');

        $idIndustria = $this->crearIndustria();
        $idModalidad = DB::table('modalidades')->insertGetId(['nombre' => 'Presencial'], 'idModalidad');
        DB::table('estadosPostulaciones')->insert([
            'idEstadoPostulacion' => 1,
            'nombre' => 'Pendiente',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $admin = $this->crearUsuario(3, 'admin@test.com');
        $otroAdmin = $this->crearUsuario(3, 'otro.admin@test.com');
        $alumno = $this->crearUsuario(1, 'alumno@test.com');
        $empresaUser = $this->crearUsuario(2, 'borrar@empresa.com');
        $this->crearEmpresaPerfil($empresaUser, $idIndustria);

        Storage::disk('public')->put('avatars/empresa.jpg', 'img');
        Storage::disk('public')->put('vacantes/banner.jpg', 'banner');
        Storage::disk('public')->put('publicaciones/empresa_pub.jpg', 'pub');

        $empresaUser->update(['avatar' => 'avatars/empresa.jpg']);
        $empresaUser->createToken('auth_token');

        $vacante = Vacante::create([
            'idUsuario' => $empresaUser->idUsuario,
            'idModalidad' => $idModalidad,
            'puesto' => 'Frontend',
            'contenido' => 'Descripción',
            'multimedia' => 'vacantes/banner.jpg',
        ]);

        $publicacion = Publicacion::create([
            'idUsuario' => $empresaUser->idUsuario,
            'titulo' => 'Publicación empresa',
            'contenido' => 'Contenido',
            'multimedia' => 'publicaciones/empresa_pub.jpg',
        ]);

        $idPostulacion = DB::table('postulaciones')->insertGetId([
            'idVacante' => $vacante->idVacante,
            'idUsuario' => $alumno->idUsuario,
            'idEstadoPostulacion' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ], 'idPostulacion');

        // Permisos y 404 antes de borrar
        $this->actingAs($alumno, 'sanctum')
            ->deleteJson("/api/usuarios/{$empresaUser->idUsuario}")
            ->assertStatus(403)
            ->assertJson([
                'success' => false,
                'message' => 'No tienes autorización para eliminar cuentas de usuario.',
            ]);

        $this->actingAs($admin, 'sanctum')
            ->deleteJson("/api/usuarios/{$otroAdmin->idUsuario}")
            ->assertStatus(403)
            ->assertJson([
                'success' => false,
                'message' => 'No puedes eliminar cuentas de administrador.',
            ]);

        $this->actingAs($admin, 'sanctum')
            ->deleteJson('/api/usuarios/999999')
            ->assertStatus(404)
            ->assertJson([
                'success' => false,
                'message' => 'Usuario no encontrado.',
            ]);

        // Eliminación real en cascada
        $this->actingAs($admin, 'sanctum')
            ->deleteJson("/api/usuarios/{$empresaUser->idUsuario}")
            ->assertStatus(200)
            ->assertJson([
                'success' => true,
                'message' => 'Cuenta eliminada exitosamente.',
            ]);

        $this->assertDatabaseMissing('usuarios', ['idUsuario' => $empresaUser->idUsuario]);
        $this->assertDatabaseMissing('empresas', ['idUsuario' => $empresaUser->idUsuario]);
        $this->assertDatabaseMissing('vacantes', ['idVacante' => $vacante->idVacante]);
        $this->assertDatabaseMissing('publicaciones', ['idPublicacion' => $publicacion->idPublicacion]);
        $this->assertDatabaseMissing('postulaciones', ['idPostulacion' => $idPostulacion]);
        // El alumno que se postuló sigue existiendo
        $this->assertDatabaseHas('usuarios', ['idUsuario' => $alumno->idUsuario]);

        Storage::disk('public')->assertMissing('avatars/empresa.jpg');
        Storage::disk('public')->assertMissing('vacantes/banner.jpg');
        Storage::disk('public')->assertMissing('publicaciones/empresa_pub.jpg');
    }
}