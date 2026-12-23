<?php

namespace Tests\Unit;

use App\DTO\EstadoCuentaClientesFiltros;
use App\Repositories\Contracts\EstadoCuentaClientesRepositoryInterface;
use App\Services\ObtenerEstadoCuentaClientes;
use Illuminate\Support\Collection;
use Tests\TestCase;

class ObtenerEstadoCuentaClientesTest extends TestCase
{
    public function test_maps_address_saldo_and_totals_from_the_repository_collection(): void
    {
        $cliente = (object) [
            'id' => 4,
            'num_cliente' => 'C-04',
            'razon_social' => 'Cliente',
            'nombre_comercial' => null,
            'telefono' => null,
            'calle' => '20',
            'num_ext' => '',
            'cruzamiento' => null,
            'colonia' => 'Centro',
            'ciudad' => 'Calkiní',
            'municipio' => '',
            'email' => null,
            'saldo' => '15.555',
        ];
        $repository = $this->createMock(EstadoCuentaClientesRepositoryInterface::class);
        $repository->expects($this->once())
            ->method('obtener')
            ->with($this->isInstanceOf(EstadoCuentaClientesFiltros::class))
            ->willReturn(new Collection([$cliente]));

        $resultado = (new ObtenerEstadoCuentaClientes($repository))->ejecutar(
            new EstadoCuentaClientesFiltros(null, null, null, null, null, 1)
        );

        $this->assertSame('C-20 COL. Centro, Calkiní', $resultado['items'][0]['direccion']);
        $this->assertSame(15.56, $resultado['items'][0]['saldo']);
        $this->assertSame(1, $resultado['totales']['clientes']);
        $this->assertSame(15.56, $resultado['totales']['saldo']);
        $this->assertNull($resultado['items'][0]['email']);
    }
}
