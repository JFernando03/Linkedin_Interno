<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AlumnoTest extends TestCase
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
        if ($idIndustria === null) {
            $idIndustria = $this->crearIndustria();
        }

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

    private function crearAlumnoPerfil(User $usuario, int $idCarrera, ?string $curriculum = null): void
    {
        $data = [
            'idUsuario' => $usuario->idUsuario,
            'idCarrera' => $idCarrera,
            'nombre' => 'Ismael',
            'apellidoPaterno' => 'López',
            'apellidoMaterno' => 'Pérez',
            'curriculum' => $curriculum,
        ];

        if (Schema::hasColumn('alumnos', 'semestre')) {
            $data['semestre'] = 9;
        }

        DB::table('alumnos')->insert($data);
    }

    public function test_puede_registrar_un_alumno()
    {
        Storage::fake('public');

        $this->crearRol(1, 'Alumno');
        $idCarrera = $this->crearCarrera();

        $avatar = UploadedFile::fake()->image('avatar.jpg');
        $curriculum = UploadedFile::fake()->create('cv.pdf', 200, 'application/pdf');

        $response = $this->postJson('/api/alumnos', [
            'idRol' => 1,
            'email' => 'nuevo.alumno@test.com',
            'password' => 'secret123',
            'telefono' => '6671234567',
            'sobreMi' => 'Estudiante de informática',
            'nombre' => 'Ismael',
            'apellidoPaterno' => 'López',
            'apellidoMaterno' => 'Pérez',
            'idCarrera' => $idCarrera,
            'semestre' => 9,
            'avatar' => $avatar,
            'curriculum' => $curriculum,
        ]);

        $response->assertStatus(201)
            ->assertJson([
                'message' => 'Alumno registrado exitosamente',
            ]);

        $this->assertDatabaseHas('usuarios', [
            'email' => 'nuevo.alumno@test.com',
            'idRol' => 1,
        ]);

        $usuario = User::where('email', 'nuevo.alumno@test.com')->first();

        $this->assertDatabaseHas('alumnos', [
            'idUsuario' => $usuario->idUsuario,
            'nombre' => 'Ismael',
            'idCarrera' => $idCarrera,
        ]);

        $this->assertNotNull($usuario->avatar);
        Storage::disk('public')->assertExists($usuario->avatar);

        $alumno = DB::table('alumnos')->where('idUsuario', $usuario->idUsuario)->first();
        $this->assertNotEmpty($alumno->curriculum);
        Storage::disk('public')->assertExists($alumno->curriculum);
    }

    public function test_store_valida_campos_requeridos_y_email_unico()
    {
        $this->crearRol(1, 'Alumno');
        $idCarrera = $this->crearCarrera();
        $this->crearUsuario(1, 'repetido@test.com');

        $response = $this->postJson('/api/alumnos', [
            'idRol' => 1,
            'email' => 'repetido@test.com',
            'password' => '123',
            'idCarrera' => $idCarrera,
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors([
                'email',
                'password',
                'nombre',
                'apellidoPaterno',
                'apellidoMaterno',
                'semestre',
            ]);
    }

    public function test_alumno_puede_ver_su_curriculum_si_existe_en_disco()
    {
        Storage::fake('public');

        $this->crearRol(1, 'Alumno');
        $idCarrera = $this->crearCarrera();
        $usuario = $this->crearUsuario(1, 'alumno@test.com');

        $rutaCv = 'curriculums/mi-cv.pdf';
        Storage::disk('public')->put($rutaCv, '%PDF-1.4 contenido de prueba');

        $this->crearAlumnoPerfil($usuario, $idCarrera, $rutaCv);

        $response = $this->actingAs($usuario, 'sanctum')
            ->get('/api/alumnos/curriculum');

        $response->assertStatus(200);
    }

    public function test_ver_curriculum_retorna_404_si_no_tiene_curriculum_o_no_existe_el_archivo()
    {
        Storage::fake('public');

        $this->crearRol(1, 'Alumno');
        $idCarrera = $this->crearCarrera();
        $usuarioSinCv = $this->crearUsuario(1, 'sincv@test.com');
        $this->crearAlumnoPerfil($usuarioSinCv, $idCarrera, null);

        $this->actingAs($usuarioSinCv, 'sanctum')
            ->getJson('/api/alumnos/curriculum')
            ->assertStatus(404)
            ->assertJson([
                'success' => false,
                'message' => 'No hay ningún currículum registrado.',
            ]);

        $usuarioArchivoFaltante = $this->crearUsuario(1, 'faltante@test.com');
        $this->crearAlumnoPerfil($usuarioArchivoFaltante, $idCarrera, 'curriculums/no-existe.pdf');

        $this->actingAs($usuarioArchivoFaltante, 'sanctum')
            ->getJson('/api/alumnos/curriculum')
            ->assertStatus(404)
            ->assertJson([
                'success' => false,
                'message' => 'El archivo físico no se encuentra en el servidor.',
            ]);
    }

    public function test_empresa_y_admin_pueden_listar_alumnos_y_alumno_recibe_403()
    {
        $this->crearRol(1, 'Alumno');
        $this->crearRol(2, 'Empresa');
        $this->crearRol(3, 'Administrador');

        $idCarrera = $this->crearCarrera();
        $alumno = $this->crearUsuario(1, 'alumno@test.com');
        $this->crearAlumnoPerfil($alumno, $idCarrera);
        $empresa = $this->crearUsuario(2, 'empresa@test.com');
        $admin = $this->crearUsuario(3, 'admin@test.com');

        $this->actingAs($alumno, 'sanctum')
            ->getJson('/api/alumnos')
            ->assertStatus(403);

        $this->actingAs($empresa, 'sanctum')
            ->getJson('/api/alumnos')
            ->assertStatus(200)
            ->assertJson(['success' => true])
            ->assertJsonCount(1, 'candidatos');

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/alumnos')
            ->assertStatus(200)
            ->assertJson(['success' => true])
            ->assertJsonCount(1, 'candidatos');
    }

    public function test_index_filtra_por_carrera_semestre_curriculum_y_habilidades()
    {
        $this->crearRol(1, 'Alumno');
        $this->crearRol(2, 'Empresa');

        $idCarrera1 = $this->crearCarrera('Licenciatura en Informática');
        $idCarrera2 = $this->crearCarrera('Ingeniería de Software');
        $idNivel = DB::table('niveles')->insertGetId(['nombre' => 'Intermedio'], 'idNivel');
        $idPhp = DB::table('habilidades')->insertGetId(['nombre' => 'PHP'], 'idHabilidad');
        $idLaravel = DB::table('habilidades')->insertGetId(['nombre' => 'Laravel'], 'idHabilidad');
        $idDocker = DB::table('habilidades')->insertGetId(['nombre' => 'Docker'], 'idHabilidad');

        $empresa = $this->crearUsuario(2, 'empresa@test.com');

        $a1 = $this->crearUsuario(1, 'a1@test.com');
        $this->crearAlumnoPerfil($a1, $idCarrera1, 'curriculums/a1.pdf');
        $a1Id = DB::table('alumnos')->where('idUsuario', $a1->idUsuario)->value('idAlumno');
        DB::table('alumno_habilidades')->insert([
            ['idAlumno' => $a1Id, 'idHabilidad' => $idPhp, 'idNivel' => $idNivel],
            ['idAlumno' => $a1Id, 'idHabilidad' => $idLaravel, 'idNivel' => $idNivel],
        ]);

        $a2 = $this->crearUsuario(1, 'a2@test.com');
        $this->crearAlumnoPerfil($a2, $idCarrera1, '');
        $a2Id = DB::table('alumnos')->where('idUsuario', $a2->idUsuario)->value('idAlumno');
        DB::table('alumnos')->where('idAlumno', $a2Id)->update(['semestre' => 5]);
        DB::table('alumno_habilidades')->insert([
            ['idAlumno' => $a2Id, 'idHabilidad' => $idPhp, 'idNivel' => $idNivel],
        ]);

        $a3 = $this->crearUsuario(1, 'a3@test.com');
        $this->crearAlumnoPerfil($a3, $idCarrera2, null);
        $a3Id = DB::table('alumnos')->where('idUsuario', $a3->idUsuario)->value('idAlumno');
        DB::table('alumno_habilidades')->insert([
            ['idAlumno' => $a3Id, 'idHabilidad' => $idDocker, 'idNivel' => $idNivel],
        ]);

        // Carrera + semestre
        $this->actingAs($empresa, 'sanctum')
            ->getJson("/api/alumnos?idCarrera={$idCarrera1}&semestre=9")
            ->assertStatus(200)
            ->assertJsonCount(1, 'candidatos')
            ->assertJsonPath('candidatos.0.idUsuario', $a1->idUsuario);

        // tiene_curriculum=1 / 0
        $this->actingAs($empresa, 'sanctum')
            ->getJson('/api/alumnos?tiene_curriculum=1')
            ->assertStatus(200)
            ->assertJsonCount(1, 'candidatos')
            ->assertJsonPath('candidatos.0.idUsuario', $a1->idUsuario);

        $this->actingAs($empresa, 'sanctum')
            ->getJson('/api/alumnos?tiene_curriculum=0')
            ->assertStatus(200)
            ->assertJsonCount(2, 'candidatos');

        // Habilidades (AND e insensible a mayúsculas)
        $this->actingAs($empresa, 'sanctum')
            ->getJson('/api/alumnos?habilidades=php,laravel')
            ->assertStatus(200)
            ->assertJsonCount(1, 'candidatos')
            ->assertJsonPath('candidatos.0.idUsuario', $a1->idUsuario);

        $this->actingAs($empresa, 'sanctum')
            ->getJson('/api/alumnos?habilidades=PHP')
            ->assertStatus(200)
            ->assertJsonCount(2, 'candidatos');
    }

    public function test_index_escapa_comodines_en_habilidades_y_valida_parametros()
    {
        $this->crearRol(1, 'Alumno');
        $this->crearRol(2, 'Empresa');

        $idCarrera = $this->crearCarrera();
        $idNivel = DB::table('niveles')->insertGetId(['nombre' => 'Básico'], 'idNivel');
        $idPhp = DB::table('habilidades')->insertGetId(['nombre' => 'PHP'], 'idHabilidad');

        $empresa = $this->crearUsuario(2, 'empresa@test.com');
        $alumno = $this->crearUsuario(1, 'alumno@test.com');
        $this->crearAlumnoPerfil($alumno, $idCarrera);
        $idAlumno = DB::table('alumnos')->where('idUsuario', $alumno->idUsuario)->value('idAlumno');
        DB::table('alumno_habilidades')->insert([
            'idAlumno' => $idAlumno,
            'idHabilidad' => $idPhp,
            'idNivel' => $idNivel,
        ]);

        $this->actingAs($empresa, 'sanctum')
            ->getJson('/api/alumnos?habilidades=' . urlencode('%_'))
            ->assertStatus(200)
            ->assertJsonCount(0, 'candidatos');

        $this->actingAs($empresa, 'sanctum')
            ->getJson('/api/alumnos?semestre=15&tiene_curriculum=talvez')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['semestre', 'tiene_curriculum']);
    }
}