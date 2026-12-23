<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DashboardVentasTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.foreign_key_constraints' => false,
            'cache.default' => 'array',
        ]);
        DB::purge('sqlite');
        DB::setDefaultConnection('sqlite');
        Cache::store('array')->flush();

        $this->crearEsquema();
    }

    public function test_dashboard_requires_valid_dates_and_limits_range_to_366_days(): void
    {
        $this->autenticarAdministrador();

        $this->getJson('/api/dashboard/ventas')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['desde', 'hasta']);

        $this->getJson('/api/dashboard/ventas?desde=2026-11-11&hasta=2026-11-10')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['hasta']);

        $this->getJson('/api/dashboard/ventas?desde=2025-11-01&hasta=2026-11-03')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['hasta']);

        $this->getJson('/api/dashboard/ventas?desde=2026-11-10&hasta=2026-11-11&sucursal_id=999')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['sucursal_id']);
    }

    public function test_dashboard_returns_kpis_and_excludes_cancelled_and_quotation_sales(): void
    {
        $this->autenticarAdministrador();

        DB::table('devoluciones')->insert([
            [
                'id' => 1,
                'id_almacen' => 1,
                'id_usuario' => 1,
                'fecha' => '2026-11-25 10:00:00',
                'id_orden' => 1,
                'tipo' => 2,
                'estatus' => 1,
            ],
            [
                'id' => 2,
                'id_almacen' => 1,
                'id_usuario' => 1,
                'fecha' => '2026-11-11 10:00:00',
                'id_orden' => 999,
                'tipo' => 2,
                'estatus' => 1,
            ],
        ]);
        DB::table('detalle_devolucion')->insert([
            ['id' => 1, 'id_devolucion' => 1, 'id_producto' => 1, 'cantidad_devuelta' => 1, 'precio' => 10],
            ['id' => 2, 'id_devolucion' => 2, 'id_producto' => 1, 'cantidad_devuelta' => 3, 'precio' => 2],
        ]);
        DB::table('movimientos_cuentas_clientes')->insert([
            [
                'id' => 1,
                'estatus' => 'A',
                'id_cliente' => 1,
                'fecha' => '2026-11-25 11:00:00',
                'id_venta' => 2,
                'abono' => 5,
                'nota_credito' => true,
                'id_usuario' => 1,
                'id_sucursal' => 1,
            ],
            [
                'id' => 2,
                'estatus' => 'A',
                'id_cliente' => 1,
                'fecha' => '2026-11-11 12:00:00',
                'id_venta' => 0,
                'abono' => 4,
                'nota_credito' => true,
                'id_usuario' => 1,
                'id_sucursal' => 1,
            ],
        ]);

        $this->getJson('/api/dashboard/ventas?desde=2026-11-10&hasta=2026-11-11&sucursal_id=1')
            ->assertOk()
            ->assertJsonPath('kpis.ventas_totales', 300)
            ->assertJsonPath('kpis.numero_ventas', 2)
            ->assertJsonPath('kpis.ticket_promedio', 150)
            ->assertJsonPath('kpis.ventas_netas', 275)
            ->assertJsonPath('kpis.variacion_porcentaje', 275);
    }

    public function test_dashboard_groups_family_sales_and_limits_to_top_eight_plus_others(): void
    {
        $this->autenticarAdministrador();

        for ($i = 3; $i <= 9; $i++) {
            DB::table('familias')->insert(['id' => $i, 'nombre' => 'Familia ' . $i]);
            DB::table('productos')->insert([
                'id' => $i,
                'familia' => 'Familia ' . $i,
                'id_familia' => $i,
            ]);
            $this->agregarVenta($i + 10, '2026-11-10 13:00:00', 1);
            DB::table('detalle_venta')->insert([
                'id_venta' => $i + 10,
                'id_producto' => $i,
                'cantidad' => 1,
                'precio_unitario' => 1,
            ]);
        }

        $respuesta = $this->getJson('/api/dashboard/ventas?desde=2026-11-10&hasta=2026-11-11')
            ->assertOk()
            ->assertJsonCount(9, 'por_familia');

        $this->assertSame('Otras', $respuesta->json('por_familia.8.familia'));
        $this->assertEquals(1, $respuesta->json('por_familia.8.ventas'));
    }

    public function test_dashboard_fills_zero_days_and_returns_twelve_month_positions_and_top_clients(): void
    {
        $this->autenticarAdministrador();

        $this->agregarVenta(20, '2026-11-05 09:00:00', 25);
        $this->agregarVenta(21, '2026-01-15 09:00:00', 40, 1, 1);
        $this->agregarVenta(22, '2025-01-15 09:00:00', 20, 2, 1);
        $this->agregarVenta(23, '2026-05-10 09:00:00', 1000, 1, 1);
        $this->agregarVenta(24, '2026-05-12 09:00:00', 75, 2, 1);

        $respuesta = $this->getJson('/api/dashboard/ventas?desde=2026-11-10&hasta=2026-11-11')
            ->assertOk()
            ->assertJsonCount(12, 'mejores_meses')
            ->assertJsonCount(2, 'semanal_vendedor')
            ->assertJsonPath('semanal_vendedor.0.dias.0.fecha', '2026-11-05')
            ->assertJsonPath('semanal_vendedor.0.dias.1.ventas', 0);

        $this->assertEquals(40, $respuesta->json('mejores_meses.0.ventas_actual'));
        $this->assertEquals(20, $respuesta->json('mejores_meses.0.ventas_anterior'));
        $this->assertEquals(275, $respuesta->json('mejores_clientes.0.ventas'));
    }

    public function test_dashboard_returns_empty_or_zero_data_and_caches_results(): void
    {
        $this->autenticarAdministrador();

        $url = '/api/dashboard/ventas?desde=2024-12-01&hasta=2024-12-02';
        $primera = $this->getJson($url)
            ->assertOk()
            ->assertJsonPath('kpis.ventas_totales', 0)
            ->assertJsonPath('kpis.numero_ventas', 0)
            ->assertJsonCount(0, 'por_familia')
            ->assertJsonCount(0, 'semanal_vendedor')
            ->assertJsonCount(0, 'mejores_clientes');

        $this->agregarVenta(50, '2024-12-01 09:00:00', 500);

        $this->getJson($url)
            ->assertOk()
            ->assertJsonPath('kpis.ventas_totales', $primera->json('kpis.ventas_totales'));
    }

    public function test_non_admin_is_limited_to_own_branch_and_sales(): void
    {
        DB::table('roles')->insert(['id' => 2, 'name' => 'Vendedor']);
        $usuario = User::create([
            'name' => 'Usuario de sucursal',
            'email' => 'sucursal@example.test',
            'password' => 'password',
            'role_id' => 2,
            'rol_id' => 2,
            'sucursal_id' => 1,
        ]);
        Sanctum::actingAs($usuario);
        DB::table('ventas')->update(['id_usuario' => 999]);
        $this->agregarVenta(30, '2026-11-10 10:00:00', 100, 1, 1, 1, $usuario->id);
        $this->agregarVenta(31, '2026-11-10 11:00:00', 500, 1, 1, 1, 999);

        $this->getJson('/api/dashboard/ventas?desde=2026-11-10&hasta=2026-11-10')
            ->assertOk()
            ->assertJsonPath('kpis.ventas_totales', 100);

        $this->getJson('/api/dashboard/ventas?desde=2026-11-10&hasta=2026-11-10&sucursal_id=2')
            ->assertForbidden();
    }

    private function autenticarAdministrador(): void
    {
        DB::table('roles')->insert(['id' => 1, 'name' => 'Super Administrador']);
        $usuario = User::create([
            'name' => 'Administrador',
            'email' => 'admin@example.test',
            'password' => 'password',
            'rol_id' => 1,
        ]);

        Sanctum::actingAs($usuario);
    }

    private function agregarVenta(
        int $id,
        string $fecha,
        float $importe,
        int $cliente = 1,
        int $sucursal = 1,
        int $vendedor = 1,
        int $usuario = 1,
        int $estatus = 1
    ): void {
        DB::table('ventas')->insert([
            'id_venta' => $id,
            'id_cliente' => $cliente,
            'id_estatus' => $estatus,
            'fecha_registro' => $fecha,
            'importe' => $importe,
            'id_usuario' => $usuario,
            'id_sucursal' => $sucursal,
            'id_vendedor' => $vendedor,
        ]);
    }

    private function crearEsquema(): void
    {
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email');
            $table->string('password');
            $table->unsignedBigInteger('role_id')->nullable();
            $table->unsignedBigInteger('rol_id')->nullable();
            $table->unsignedBigInteger('sucursal_id')->nullable();
            $table->timestamps();
        });
        Schema::create('roles', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
        });
        Schema::create('sucursales', function (Blueprint $table): void {
            $table->integer('id')->primary();
            $table->string('nombre');
        });
        Schema::create('estatus', function (Blueprint $table): void {
            $table->integer('id')->primary();
            $table->string('descripcion')->nullable();
            $table->string('tipo')->nullable();
        });
        Schema::create('familias', function (Blueprint $table): void {
            $table->bigInteger('id')->primary();
            $table->string('nombre');
        });
        Schema::create('productos', function (Blueprint $table): void {
            $table->integer('id')->primary();
            $table->string('familia')->nullable();
            $table->bigInteger('id_familia')->nullable();
        });
        Schema::create('customers', function (Blueprint $table): void {
            $table->integer('id')->primary();
            $table->string('nombre_comercial')->nullable();
            $table->string('razon_social')->nullable();
        });
        Schema::create('vendedores', function (Blueprint $table): void {
            $table->integer('id')->primary();
            $table->string('nombre');
            $table->unsignedBigInteger('id_users')->nullable();
            $table->unsignedBigInteger('id_usuario')->nullable();
            $table->integer('id_sucursal');
        });
        Schema::create('ventas', function (Blueprint $table): void {
            $table->integer('id_venta')->primary();
            $table->integer('id_cliente');
            $table->integer('id_estatus');
            $table->dateTime('fecha_registro');
            $table->decimal('importe', 10, 3);
            $table->integer('id_usuario');
            $table->integer('id_sucursal');
            $table->integer('id_vendedor');
        });
        Schema::create('detalle_venta', function (Blueprint $table): void {
            $table->increments('id');
            $table->integer('id_venta');
            $table->integer('id_producto');
            $table->decimal('cantidad', 10, 3);
            $table->decimal('precio_unitario', 10, 3);
        });
        Schema::create('almacenes', function (Blueprint $table): void {
            $table->integer('clave')->primary();
            $table->integer('id_sucursal');
        });
        Schema::create('devoluciones', function (Blueprint $table): void {
            $table->integer('id')->primary();
            $table->integer('id_almacen');
            $table->integer('id_usuario');
            $table->dateTime('fecha');
            $table->integer('id_orden');
            $table->integer('tipo');
            $table->boolean('estatus');
        });
        Schema::create('detalle_devolucion', function (Blueprint $table): void {
            $table->integer('id')->primary();
            $table->integer('id_devolucion');
            $table->integer('id_producto');
            $table->decimal('cantidad_devuelta', 10, 0);
            $table->decimal('precio', 10, 2)->nullable();
        });
        Schema::create('movimientos_cuentas_clientes', function (Blueprint $table): void {
            $table->integer('id')->primary();
            $table->string('estatus', 10);
            $table->integer('id_cliente');
            $table->dateTime('fecha')->nullable();
            $table->integer('id_venta')->default(0);
            $table->decimal('abono', 10, 3);
            $table->boolean('nota_credito');
            $table->integer('id_usuario');
            $table->integer('id_sucursal');
        });

        DB::table('sucursales')->insert([
            ['id' => 1, 'nombre' => 'Centro'],
            ['id' => 2, 'nombre' => 'Norte'],
        ]);
        DB::table('estatus')->insert([
            ['id' => 0, 'descripcion' => 'Cancelado', 'tipo' => 'venta'],
            ['id' => 1, 'descripcion' => 'Completado', 'tipo' => 'venta'],
            ['id' => 2, 'descripcion' => 'Cotización', 'tipo' => 'venta'],
        ]);
        DB::table('familias')->insert([
            ['id' => 1, 'nombre' => 'Familia Uno'],
            ['id' => 2, 'nombre' => 'Familia Dos'],
        ]);
        DB::table('productos')->insert([
            ['id' => 1, 'familia' => 'Familia Uno', 'id_familia' => 1],
            ['id' => 2, 'familia' => 'Familia Dos', 'id_familia' => 2],
        ]);
        DB::table('customers')->insert([
            ['id' => 1, 'nombre_comercial' => 'Cliente Uno', 'razon_social' => 'Cliente Uno S.A.'],
            ['id' => 2, 'nombre_comercial' => 'Cliente Dos', 'razon_social' => 'Cliente Dos S.A.'],
        ]);
        DB::table('vendedores')->insert([
            ['id' => 1, 'nombre' => 'Vendedor Uno', 'id_users' => 1, 'id_usuario' => 1, 'id_sucursal' => 1],
            ['id' => 2, 'nombre' => 'Vendedor Dos', 'id_users' => 2, 'id_usuario' => 2, 'id_sucursal' => 1],
        ]);
        DB::table('almacenes')->insert(['clave' => 1, 'id_sucursal' => 1]);
        $this->agregarVenta(1, '2026-11-10 10:00:00', 100, 1, 1, 1);
        $this->agregarVenta(2, '2026-11-11 10:00:00', 200, 2, 1, 2);
        $this->agregarVenta(3, '2026-11-09 10:00:00', 50);
        $this->agregarVenta(4, '2026-11-08 10:00:00', 30);
        $this->agregarVenta(5, '2026-11-10 12:00:00', 999, 1, 1, 1, 1, 0);
        $this->agregarVenta(6, '2026-11-10 13:00:00', 888, 1, 1, 1, 1, 2);
        DB::table('detalle_venta')->insert([
            ['id_venta' => 1, 'id_producto' => 1, 'cantidad' => 2, 'precio_unitario' => 50],
            ['id_venta' => 2, 'id_producto' => 2, 'cantidad' => 2, 'precio_unitario' => 100],
        ]);
    }
}
