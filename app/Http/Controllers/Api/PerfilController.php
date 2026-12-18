<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\AdminUpdatePerfilRequest;
use App\Http\Requests\UpdatePerfilRequest;
use App\Models\User;
use App\Models\Notificacion;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class PerfilController extends Controller
{
    public function show(Request $request)
    {
        $usuario = $request->user();

        // Arreglo base de relaciones, tiene info del rol del usuario
        $relations = ['rol'];

        // Si el usuario tiene un perfil de alumno
        if ($usuario->alumno) {
            $relations[] = 'alumno.carrera';
            $relations[] = 'alumno.habilidades';
        }

        // Si el usuario tiene un perfil de empresa
        if ($usuario->empresa) {
            $relations[] = 'empresa.industria';
        }

        // Si el usuario tiene un perfil de administrador
        if ($usuario->administrador) {
            $relations[] = 'administrador';
        }

        $usuario->load($relations);

        return response()->json([
            'success' => true,
            'message' => 'Perfil obtenido correctamente',
            'usuario' => $usuario,
        ], 200);
    }

    public function showPublic($id)
    {
        // Buscamos al usuario o lanzamos un error 404 si no existe
        $usuario = User::with('rol')->findOrFail($id);

        // Definimos las relaciones dinámicamente
        $relaciones = [];

        if ($usuario->alumno) {
            $relaciones[] = 'alumno.carrera';
            $relaciones[] = 'alumno.habilidades';
        } elseif ($usuario->empresa) {
            $relaciones[] = 'empresa.industria';
        } elseif ($usuario->administrador) {
            $relaciones[] = 'administrador';
        }

        $usuario->load($relaciones);

        return response()->json([
            'success' => true,
            'message' => 'Perfil obtenido correctamente',
            'usuario' => $usuario,
        ], 200);
    }

    public function update(UpdatePerfilRequest $request)
    {
        $usuario = $request->user();
        $alumno = $usuario->alumno;
        $empresa = $usuario->empresa;
        $administrador = $usuario->administrador;

        DB::transaction(function () use ($request, $usuario, $alumno, $empresa, $administrador) {
            // 1. Actualizar datos base de la tabla usuarios
            $dataUsuario = $request->only('sobreMi', 'email', 'telefono');

            if (array_key_exists('telefono', $dataUsuario) && is_null($dataUsuario['telefono'])) {
                $dataUsuario['telefono'] = '';
            }

            if ($request->filled('password')) {
                $dataUsuario['password'] = Hash::make($request->password);
            }

            if ($request->hasFile('avatar')) {
                if ($usuario->avatar && Storage::disk('public')->exists($usuario->avatar)) {
                    Storage::disk('public')->delete($usuario->avatar);
                }
                $dataUsuario['avatar'] = $request->file('avatar')->store('avatars', 'public');
            }

            $usuario->fill($dataUsuario);
            $usuario->save();

            // 2. Actualizar datos de Alumno si existe
            if ($alumno) {
                $dataAlumno = $request->only('nombre', 'apellidoPaterno', 'apellidoMaterno', 'idCarrera', 'semestre');

                if ($request->hasFile('curriculum')) {
                    if ($alumno->curriculum && Storage::disk('public')->exists($alumno->curriculum)) {
                        Storage::disk('public')->delete($alumno->curriculum);
                    }
                    $dataAlumno['curriculum'] = $request->file('curriculum')->store('curriculums', 'public');
                }

                $alumno->update($dataAlumno);
            }

            // 3. Actualizar datos de Empresa si existe
            if ($empresa) {
                $dataEmpresa = $request->only('nombreEmpresa', 'idIndustria', 'paginaWeb');
                $empresa->update($dataEmpresa);
            }

            // 4. Actualizar datos de Administrador si existe
            if ($administrador && ($request->filled('username') || $request->filled('numeroEmpleado'))) {
                $administrador->update($request->only('username', 'numeroEmpleado'));
            }
        });

        // Cargar dinámicamente las relaciones para la respuesta
        $relaciones = ['rol'];
        if ($usuario->alumno) {
            $relaciones[] = 'alumno.carrera';
            $relaciones[] = 'alumno.habilidades';
        }
        if ($usuario->empresa) {
            $relaciones[] = 'empresa.industria';
        }
        if ($usuario->administrador) {
            $relaciones[] = 'administrador';
        }

        $usuario->load($relaciones);

        return response()->json([
            'success' => true,
            'message' => 'Perfil actualizado exitosamente',
            'usuario' => $usuario,
        ], 200);
    }

    public function updateByAdmin(AdminUpdatePerfilRequest $request, int $id)
    {
        $usuario = User::with(['alumno', 'empresa'])->find($id);

        if (!$usuario) {
            return response()->json([
                'success' => false,
                'message' => 'Usuario no encontrado.',
            ], 404);
        }

        if ((int) $usuario->idRol === 3) {
            return response()->json([
                'success' => false,
                'message' => 'No puedes editar cuentas de administrador desde este endpoint. Usa PUT /perfil para tu propia cuenta.',
            ], 403);
        }

        $validated = $request->validated();
        $alumno = $usuario->alumno;
        $empresa = $usuario->empresa;

        DB::transaction(function () use ($request, $validated, $usuario, $alumno, $empresa) {
            // 1. Datos base de usuarios
            $dataUsuario = Arr::only($validated, ['sobreMi', 'email', 'telefono']);

            if (array_key_exists('telefono', $dataUsuario) && is_null($dataUsuario['telefono'])) {
                $dataUsuario['telefono'] = '';
            }

            if ($request->hasFile('avatar')) {
                if ($usuario->avatar && Storage::disk('public')->exists($usuario->avatar)) {
                    Storage::disk('public')->delete($usuario->avatar);
                }
                $dataUsuario['avatar'] = $request->file('avatar')->store('avatars', 'public');
            }

            if (!empty($dataUsuario)) {
                $usuario->fill($dataUsuario);
                $usuario->save();
            }

            // 2. Datos de Alumno
            if ($alumno) {
                $dataAlumno = Arr::only($validated, [
                    'nombre',
                    'apellidoPaterno',
                    'apellidoMaterno',
                    'idCarrera',
                    'semestre',
                ]);

                if ($request->hasFile('curriculum')) {
                    if ($alumno->curriculum && Storage::disk('public')->exists($alumno->curriculum)) {
                        Storage::disk('public')->delete($alumno->curriculum);
                    }
                    $dataAlumno['curriculum'] = $request->file('curriculum')->store('curriculums', 'public');
                }

                if (!empty($dataAlumno)) {
                    $alumno->update($dataAlumno);
                }
            }

            // 3. Datos de Empresa
            if ($empresa) {
                $dataEmpresa = Arr::only($validated, [
                    'nombreEmpresa',
                    'idIndustria',
                    'paginaWeb',
                ]);

                if (!empty($dataEmpresa)) {
                    $empresa->update($dataEmpresa);
                }
            }
        });

        Log::info('Perfil editado por soporte (administrador)', [
            'idAdmin'          => $request->user()->idUsuario,
            'idUsuarioEditado' => $usuario->idUsuario,
            'campos'           => array_keys($validated),
        ]);

        try {
            Notificacion::create([
                'idUsuario' => (int) $usuario->idUsuario,
                'titulo'    => 'Perfil actualizado por soporte',
                'mensaje'   => 'Un administrador ha actualizado datos de tu perfil por motivos de soporte técnico.',
                'tipo'      => 'soporte_perfil',
                'data'      => [
                    'idUsuario' => (int) $usuario->idUsuario,
                ],
                'leido'     => false,
            ]);
        } catch (\Throwable $e) {
            Log::error('Error al crear notificación de soporte en MongoDB: ' . $e->getMessage());
        }

        $relaciones = ['rol'];
        if ($usuario->alumno) {
            $relaciones[] = 'alumno.carrera';
            $relaciones[] = 'alumno.habilidades';
        }
        if ($usuario->empresa) {
            $relaciones[] = 'empresa.industria';
        }

        $usuario->load($relaciones);

        return response()->json([
            'success' => true,
            'message' => 'Perfil actualizado exitosamente por soporte.',
            'usuario' => $usuario,
        ], 200);
    }
}