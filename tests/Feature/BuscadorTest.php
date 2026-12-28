<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class BuscadorTest extends TestCase
{
    use RefreshDatabase;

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

    private function crearUsuario(int $idRol, string $email): User
    {
        return User::create([
            'idRol' => $idRol,
            'email' => $email,
            'password' => Hash::make('password123'),
            'telefono' => '6671234567',
        ]);
    }

    private function crearAlumnoPerfil(
        User $usuario,
        int $idCarrera,
        string $nombre,
        string $apellidoPaterno,
        string $apellidoMaterno
    ): void {
        DB::table('alumnos')->insert([
            'idUsuario' => $usuario->idUsuario,
            'idCarrera' => $idCarrera,
            'nombre' => $nombre,
            'apellidoPaterno' => $apellidoPaterno,
            'apellidoMaterno' => $apellidoMaterno,
            'semestre' => 9,
        ]);
    }

    private function crearEmpresaPerfil(User $usuario, int $idIndustria, string $nombreEmpresa): void
    {
        DB::table('empresas')->insert([
            'idUsuario' => $usuario->idUsuario,
            'idIndustria' => $idIndustria,
            'nombreEmpresa' => $nombreEmpresa,
            'paginaWeb' => 'https://empresa.example.com',
        ]);
    }

    private function crearAdministradorPerfil(User $usuario, string $username, string $numeroEmpleado): void
    {
        DB::table('administradores')->insert([
            'idUsuario' => $usuario->idUsuario,
            'username' => $username,
            'numeroEmpleado' => $numeroEmpleado,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_requiere_autenticacion_para_buscar_usuarios()
    {
        $this->getJson('/api/usuarios/buscar?q=Ismael')
            ->assertStatus(401);
    }

    public function test_retorna_lista_vacia_si_el_termino_tiene_menos_de_dos_caracteres()
    {
        $this->crearRol(1, 'Alumno');
        $usuario = $this->crearUsuario(1, 'actor@test.com');

        foreach (['', ' ', 'a', ' a '] as $termino) {
            $this->actingAs($usuario, 'sanctum')
                ->getJson('/api/usuarios/buscar?q=' . urlencode($termino))
                ->assertStatus(200)
                ->assertJson([
                    'success' => true,
                    'usuarios' => [],
                ]);
        }
    }

    public function test_puede_buscar_alumno_por_nombre_completo_empresa_y_administrador()
    {
        $this->crearRol(1, 'Alumno');
        $this->crearRol(2, 'Empresa');
        $this->crearRol(3, 'Administrador');

        $idIndustria = $this->crearIndustria();
        $idCarrera = $this->crearCarrera('Licenciatura en Informática', 9, $idIndustria);

        $alumnoUser = $this->crearUsuario(1, 'ismael@test.com');
        $this->crearAlumnoPerfil($alumnoUser, $idCarrera, 'Ismael', 'López', 'Ojeda');

        $empresaUser = $this->crearUsuario(2, 'rh@devlab.com');
        $this->crearEmpresaPerfil($empresaUser, $idIndustria, 'DevLab MX');

        $adminUser = $this->crearUsuario(3, 'soporte@uas.mx');
        $this->crearAdministradorPerfil($adminUser, 'admin_soporte', 'EMP-001');

        // Nombre completo de alumno (CONCAT_WS)
        $this->actingAs($empresaUser, 'sanctum')
            ->getJson('/api/usuarios/buscar?q=' . urlencode('Ismael López Ojeda'))
            ->assertStatus(200)
            ->assertJsonCount(1, 'usuarios')
            ->assertJsonPath('usuarios.0', [
                'idUsuario' => $alumnoUser->idUsuario,
                'idRol' => 1,
                'tipo' => 'alumno',
                'titulo' => 'Ismael López Ojeda',
                'subtitulo' => 'ismael@test.com',
                'avatar' => null,
            ]);

        // Empresa
        $this->actingAs($alumnoUser, 'sanctum')
            ->getJson('/api/usuarios/buscar?q=devlab')
            ->assertStatus(200)
            ->assertJsonCount(1, 'usuarios')
            ->assertJsonPath('usuarios.0.idUsuario', $empresaUser->idUsuario)
            ->assertJsonPath('usuarios.0.tipo', 'empresa')
            ->assertJsonPath('usuarios.0.titulo', 'DevLab MX')
            ->assertJsonPath('usuarios.0.subtitulo', 'rh@devlab.com');

        // Administrador
        $this->actingAs($alumnoUser, 'sanctum')
            ->getJson('/api/usuarios/buscar?q=soporte')
            ->assertStatus(200)
            ->assertJsonCount(1, 'usuarios')
            ->assertJsonPath('usuarios.0.idUsuario', $adminUser->idUsuario)
            ->assertJsonPath('usuarios.0.tipo', 'administrador')
            ->assertJsonPath('usuarios.0.titulo', 'admin_soporte')
            ->assertJsonPath('usuarios.0.subtitulo', 'soporte@uas.mx');
    }

    public function test_escapa_comodines_porcentaje_y_guion_bajo()
    {
        $this->crearRol(1, 'Alumno');
        $this->crearRol(3, 'Administrador');

        $idCarrera = $this->crearCarrera();

        $alumnoNormal = $this->crearUsuario(1, 'normal@test.com');
        $this->crearAlumnoPerfil($alumnoNormal, $idCarrera, 'Juan', 'Pérez', 'Díaz');

        $alumnoPorcentaje = $this->crearUsuario(1, 'cien@test.com');
        $this->crearAlumnoPerfil($alumnoPorcentaje, $idCarrera, '100% Real', 'Test', 'User');

        $adminGuionBajo = $this->crearUsuario(3, 'admin1@test.com');
        $this->crearAdministradorPerfil($adminGuionBajo, 'admin_soporte', 'EMP-010');

        $adminConX = $this->crearUsuario(3, 'admin2@test.com');
        $this->crearAdministradorPerfil($adminConX, 'adminXsoporte', 'EMP-011');

        // Comodines sin coincidencias literales
        $this->actingAs($alumnoNormal, 'sanctum')
            ->getJson('/api/usuarios/buscar?q=' . urlencode('%%'))
            ->assertStatus(200)
            ->assertJsonCount(0, 'usuarios');

        // Coincidencia literal de '%'
        $this->actingAs($alumnoNormal, 'sanctum')
            ->getJson('/api/usuarios/buscar?q=' . urlencode('100%'))
            ->assertStatus(200)
            ->assertJsonCount(1, 'usuarios')
            ->assertJsonPath('usuarios.0.idUsuario', $alumnoPorcentaje->idUsuario);

        // Coincidencia literal de '_' (no debe coincidir con 'X')
        $this->actingAs($alumnoNormal, 'sanctum')
            ->getJson('/api/usuarios/buscar?q=' . urlencode('admin_'))
            ->assertStatus(200)
            ->assertJsonCount(1, 'usuarios')
            ->assertJsonPath('usuarios.0.idUsuario', $adminGuionBajo->idUsuario);
    }

    public function test_limita_resultados_a_diez_y_valida_longitud_maxima()
    {
        $this->crearRol(1, 'Alumno');
        $idCarrera = $this->crearCarrera();

        $actor = null;
        for ($i = 1; $i <= 12; $i++) {
            $user = $this->crearUsuario(1, "dev{$i}@test.com");
            $this->crearAlumnoPerfil($user, $idCarrera, "DevTest {$i}", 'Apellido', 'Materno');
            $actor ??= $user;
        }

        $this->actingAs($actor, 'sanctum')
            ->getJson('/api/usuarios/buscar?q=DevTest')
            ->assertStatus(200)
            ->assertJsonCount(10, 'usuarios');

        $this->actingAs($actor, 'sanctum')
            ->getJson('/api/usuarios/buscar?q=' . str_repeat('a', 101))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['q']);
    }
}