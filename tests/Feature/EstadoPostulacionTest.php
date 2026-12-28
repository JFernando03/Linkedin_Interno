<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class EstadoPostulacionTest extends TestCase
{
    use RefreshDatabase;

    private function crearEstadoPostulacion(int $idEstado, string $nombre): void
    {
        DB::table('estadosPostulaciones')->insert([
            'idEstadoPostulacion' => $idEstado,
            'nombre' => $nombre,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_puede_listar_los_estados_de_postulacion_ordenados_por_id()
    {
        $this->crearEstadoPostulacion(3, 'Aceptada');
        $this->crearEstadoPostulacion(1, 'Pendiente');
        $this->crearEstadoPostulacion(2, 'En revisión');

        $response = $this->getJson('/api/estados-postulaciones');

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
            ])
            ->assertJsonCount(3, 'estados')
            ->assertJsonPath('estados.0.idEstadoPostulacion', 1)
            ->assertJsonPath('estados.0.nombre', 'Pendiente')
            ->assertJsonPath('estados.1.idEstadoPostulacion', 2)
            ->assertJsonPath('estados.1.nombre', 'En revisión')
            ->assertJsonPath('estados.2.idEstadoPostulacion', 3)
            ->assertJsonPath('estados.2.nombre', 'Aceptada')
            ->assertJsonStructure([
                'success',
                'estados' => [
                    '*' => [
                        'idEstadoPostulacion',
                        'nombre',
                    ],
                ],
            ]);
    }

    public function test_retorna_lista_vacia_si_no_hay_estados_de_postulacion()
    {
        $this->getJson('/api/estados-postulaciones')
            ->assertStatus(200)
            ->assertJson([
                'success' => true,
                'estados' => [],
            ]);
    }
}