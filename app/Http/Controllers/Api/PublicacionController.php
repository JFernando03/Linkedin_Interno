<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StorePublicacionRequest;
use App\Http\Requests\UpdatePublicacionRequest;
use App\Models\Publicacion;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class PublicacionController extends Controller
{
    public function index(Request $request){
        $publicaciones = Publicacion::with(['usuario.alumno', 'usuario.empresa'])
            ->orderBy('updated_at', 'desc')
            ->paginate(10);

        $usuarioId = $request->user()->idUsuario;
        $publicaciones->getCollection()->transform(function ($publicacion) use ($usuarioId) {
            $publicacion->setAttribute('esMia', (int) $publicacion->idUsuario === (int) $usuarioId);
            return $publicacion;
        });

        return response()->json([
            'success' => true,
            'message' => 'Publicaciones obtenidas correctamente',
            'publicaciones' => $publicaciones
        ], 200);
    }

    public function store(StorePublicacionRequest $request){
        try{
            $data = $request->validated();
            $data['idUsuario'] = $request->user()->idUsuario;

            //Manejar imagen o video, si viene en el request
            if($request->hasFile('multimedia')){
                $data['multimedia'] = $request->file('multimedia')->store('publicaciones','public');
            }

            //Crear publicacion
            $publicacion = Publicacion::create($data);

            return response()->json([
                'success' => true,
                'message' => 'Publicacion creada exitosamente',
                'publicacion' => $publicacion,
            ],201);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Ocurrió un error en el servidor',
                'error' => $e->getMessage(),
            ],500);
        }
    }

    public function update(UpdatePublicacionRequest $request, $idPublicacion){
        try{
            // Buscar la publicación
            $publicacion = Publicacion::find($idPublicacion);

            if(!$publicacion){
                return response()->json([
                    'success' => false,
                    'message' => 'Publicación no encontrada',
                ], 404);
            }

            $usuario = $request->user();
            $esAdmin = (int) $usuario->idRol === 3;
            $esOwner = (int) $publicacion->idUsuario === (int) $usuario->idUsuario;

            // Verificar que el usuario autenticado sea el dueño o un Administrador
            if (!$esAdmin && !$esOwner) {
                return response()->json([
                    'success' => false,
                    'message' => 'No tienes autorización para editar esta publicación',
                ], 403);
            }

            $data = $request->validated();

            // Manejar el archivo multimedia si se envía uno nuevo
            if ($request->hasFile('multimedia')) {
                // Si tenía un archivo anterior, lo eliminamos del Storage público
                if ($publicacion->multimedia && Storage::disk('public')->exists($publicacion->multimedia)) {
                    Storage::disk('public')->delete($publicacion->multimedia);
                }

                // Guardar nueva multimedia
                $data['multimedia'] = $request->file('multimedia')->store('publicaciones', 'public');
            }

            // Actualizar publicación con los datos validados
            $publicacion->update($data);

            return response()->json([
                'success' => true,
                'message' => 'Publicación actualizada exitosamente',
                'publicacion' => $publicacion,
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Ocurrió un error en el servidor',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function destroy(Request $request, $idPublicacion){
        try{
            // Buscar la publicación
            $publicacion = Publicacion::find($idPublicacion);

            if (!$publicacion) {
                return response()->json([
                    'success' => false,
                    'message' => 'Publicación no encontrada',
                ], 404);
            }

            $usuario = $request->user();
            $esAdmin = (int) $usuario->idRol === 3;
            $esOwner = (int) $publicacion->idUsuario === (int) $usuario->idUsuario;

            // Verificar permisos (solo el dueño o un Administrador)
            if (!$esAdmin && !$esOwner) {
                return response()->json([
                    'success' => false,
                    'message' => 'No tienes autorización para eliminar esta publicación',
                ], 403);
            }

            // Si tiene un archivo multimedia, eliminarlo del Storage público
            if ($publicacion->multimedia && Storage::disk('public')->exists($publicacion->multimedia)) {
                Storage::disk('public')->delete($publicacion->multimedia);
            }
            
            // Eliminar el registro de la base de datos
            $publicacion->delete();

            return response()->json([
                'success' => true,
                'message' => 'Eliminación de publicacion exitosa',
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Ocurrio un error en el servidor',
                'error' => $e->getMessage(),
            ], 500);
        }
    }
}
