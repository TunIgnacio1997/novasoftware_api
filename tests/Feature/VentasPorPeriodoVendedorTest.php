<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class VentasPorPeriodoVendedorTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.foreign_key_constraints' => false,
        ]);
        DB::purge('sqlite');
        DB::setDefaultConnection('sqlite');

        $this->crearEsquema();
    }

    public function test_rejects_invalid_date_range_and_format_in_spanish(): void
    {
        $this->autenticar();

        $this->getJson('/api/reportes/ventas-periodo-vendedor?desde=2026-11-11&hasta=2026-11-10')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['hasta']);

        $this->getJson(
            '/api/reportes/ventas-periodo-vendedor?desde=2025-11-01&hasta=2026-11-03'
        )->assertUnprocessable()
            ->assertJsonValidationErrors(['hasta']);

        $this->getJson(
            '/api/reportes/ventas-periodo-vendedor?desde=2026-11-10&hasta=2026-11-10&formato=csv'
        )->assertUnprocessable()
            ->assertJsonValidationErrors(['formato']);
    }

    public function test_groups_by_day_and_month_filters_seller_and_branch_and_excludes_cancelled_sales(): void
    {
        $this->autenticar();

        $this->getJson(
            '/api/reportes/ventas-periodo-vendedor?desde=2026-11-10&hasta=2026-11-11&sucursal_id=1&vendedor_id=11'
        )->assertOk()
            ->assertJsonPath('filtros.agrupar', 'dia')
            ->assertJsonPath('filtros.sucursal', 'Sucursal Centro')
            ->assertJsonPath('filtros.vendedor', 'Vendedor Uno')
            ->assertJsonCount(2, 'filas')
            ->assertJsonPath('filas.0.periodo', '2026-11-10')
            ->assertJsonPath('filas.0.num_ventas', 1)
            ->assertJsonPath('filas.1.num_ventas', 0)
            ->assertJsonPath('totales.num_ventas', 1);

        $this->getJson(
            '/api/reportes/ventas-periodo-vendedor?desde=2026-11-10&hasta=2026-11-11&agrupar=mes&sucursal_id=1&vendedor_id=11'
        )->assertOk()
            ->assertJsonPath('filas.0.periodo', 'Noviembre 2026')
            ->assertJsonPath('totales.num_ventas', 1);

        $this->getJson(
            '/api/reportes/ventas-periodo-vendedor?desde=2026-11-10&hasta=2026-11-11&agrupar=semana&sucursal_id=1&vendedor_id=11'
        )->assertOk()
            ->assertJsonCount(1, 'filas')
            ->assertJsonPath('filas.0.periodo', 'Semana 46 (2026-11-09 a 2026-11-15)')
            ->assertJsonPath('totales.num_ventas', 1);

        $this->getJson(
            '/api/reportes/ventas-periodo-vendedor?desde=2026-11-10&hasta=2026-11-11&sucursal_id=2&vendedor_id=12'
        )->assertOk()
            ->assertJsonPath('filtros.sucursal', 'Sucursal Norte')
            ->assertJsonPath('totales.num_ventas', 1)
            ->assertJsonPath('filas.0.vendedor', 'Vendedor Dos');
    }

    public function test_calculates_net_sales_and_sql_totals_and_returns_empty_rows_with_zero_totals(): void
    {
        $this->autenticar();

        $this->getJson(
            '/api/reportes/ventas-periodo-vendedor?desde=2026-11-10&hasta=2026-11-10&sucursal_id=1&vendedor_id=11'
        )->assertOk()
            ->assertJsonPath('filas.0.subtotal', 100.0)
            ->assertJsonPath('filas.0.descuentos', 10.0)
            ->assertJsonPath('filas.0.impuestos', 20.0)
            ->assertJsonPath('filas.0.total', 110.0)
            ->assertJsonPath('filas.0.ticket_promedio', 110.0)
            ->assertJsonPath('filas.0.devoluciones', 20.0)
            ->assertJsonPath('filas.0.notas_credito', 5.0)
            ->assertJsonPath('filas.0.ventas_netas', 85.0)
            ->assertJsonPath('totales.ventas_netas', 85.0);

        $this->getJson(
            '/api/reportes/ventas-periodo-vendedor?desde=2026-11-12&hasta=2026-11-12&sucursal_id=1&vendedor_id=11'
        )->assertOk()
            ->assertJsonCount(1, 'filas')
            ->assertJsonPath('filas.0.num_ventas', 0)
            ->assertJsonPath('totales.num_ventas', 0)
            ->assertJsonPath('totales.ventas_netas', 0.0);

        $this->getJson(
            '/api/reportes/ventas-periodo-vendedor?desde=2026-11-12&hasta=2026-11-12&sucursal_id=1'
        )->assertOk()
            ->assertExactJsonStructure([
                'titulo',
                'filtros',
                'columnas',
                'filas',
                'totales',
                'generado_en',
            ])
            ->assertJsonCount(0, 'filas')
            ->assertJsonPath('totales.num_ventas', 0);
    }

    public function test_rounds_money_after_summing_all_periods(): void
    {
        $this->autenticar();

        foreach ([
            [200, '2026-11-12'],
            [201, '2026-11-13'],
            [202, '2026-11-14'],
        ] as [$id, $fecha]) {
            DB::table('ventas')->insert([
                'id_venta' => $id,
                'fecha_registro' => $fecha . ' 10:00:00',
                'importe' => 0.004,
                'iva_aplicado' => 16,
                'descuento' => 0,
                'id_vendedor' => 11,
                'id_sucursal' => 1,
                'id_estatus' => 1,
            ]);
            DB::table('detalle_venta')->insert([
                'id_venta' => $id,
                'id_producto' => 503,
                'cantidad' => 1,
                'precio_unitario' => 0.004,
            ]);
        }

        $this->getJson(
            '/api/reportes/ventas-periodo-vendedor?desde=2026-11-12&hasta=2026-11-14&vendedor_id=11'
        )->assertOk()
            ->assertJsonPath('totales.subtotal', 0.01)
            ->assertJsonPath('totales.total', 0.01)
            ->assertJsonPath('totales.num_ventas', 3);
    }

    public function test_attributes_unlinked_returns_and_credit_notes_by_their_date_and_creator_seller(): void
    {
        $this->autenticar();
        DB::table('devoluciones')->insert([
            [
                'id' => 2,
                'id_almacen' => 1,
                'id_usuario' => 101,
                'fecha' => '2026-11-12 10:00:00',
                'id_orden' => 999,
                'tipo' => 2,
                'estatus' => 1,
            ],
        ]);
        DB::table('detalle_devolucion')->insert([
            ['id' => 2, 'id_devolucion' => 2, 'id_producto' => 501, 'cantidad_devuelta' => 2, 'precio' => 5],
        ]);
        DB::table('movimientos_cuentas_clientes')->insert([
            [
                'id' => 2,
                'estatus' => 'A',
                'fecha' => '2026-11-12 11:00:00',
                'id_venta' => 0,
                'id_sucursal' => 1,
                'id_usuario' => 101,
                'nota_credito' => true,
                'abono' => 3,
            ],
        ]);

        $this->getJson(
            '/api/reportes/ventas-periodo-vendedor?desde=2026-11-12&hasta=2026-11-12&sucursal_id=1&vendedor_id=11'
        )->assertOk()
            ->assertJsonPath('filas.0.num_ventas', 0)
            ->assertJsonPath('filas.0.devoluciones', 10.0)
            ->assertJsonPath('filas.0.notas_credito', 3.0)
            ->assertJsonPath('filas.0.ventas_netas', -13.0);
    }

    public function test_restricts_non_admin_users_to_their_assigned_branch(): void
    {
        DB::table('roles')->insert(['id' => 2, 'name' => 'Vendedor']);
        DB::table('role_permissions')->insert([
            'role_id' => 2,
            'module' => 'reportes',
            'view' => true,
        ]);
        $usuario = User::create([
            'name' => 'Usuario de sucursal',
            'email' => 'branch@example.test',
            'password' => 'password',
            'rol_id' => 2,
            'role_id' => 2,
            'sucursal_id' => 1,
        ]);
        Sanctum::actingAs($usuario);

        $this->getJson(
            '/api/reportes/ventas-periodo-vendedor?desde=2026-11-10&hasta=2026-11-11'
        )->assertOk()
            ->assertJsonPath('filtros.sucursal', 'Sucursal Centro')
            ->assertJsonPath('totales.num_ventas', 1);

        $this->getJson(
            '/api/reportes/ventas-periodo-vendedor?desde=2026-11-10&hasta=2026-11-11&sucursal_id=2'
        )->assertForbidden();
    }

    public function test_downloads_pdf_and_excel_with_correct_content_types(): void
    {
        $this->autenticar();

        $base = '/api/reportes/ventas-periodo-vendedor?desde=2026-11-10&hasta=2026-11-10&sucursal_id=1&vendedor_id=11';

        $this->get($base . '&formato=pdf')
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf')
            ->assertHeader(
                'content-disposition',
                'attachment; filename=ventas-periodo-vendedor_2026-11-10_2026-11-10.pdf'
            );

        $this->get($base . '&formato=excel')
            ->assertOk()
            ->assertHeader(
                'content-type',
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
            )
            ->assertHeader(
                'content-disposition',
                'attachment; filename=ventas-periodo-vendedor_2026-11-10_2026-11-10.xlsx'
            );
    }

    private function autenticar(): void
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

    private function crearEsquema(): void
    {
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email');
            $table->string('password');
            $table->unsignedBigInteger('rol_id')->nullable();
            $table->unsignedBigInteger('role_id')->nullable();
            $table->unsignedBigInteger('sucursal_id')->nullable();
            $table->timestamps();
        });
        Schema::create('roles', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
        });
        Schema::create('role_permissions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('role_id');
            $table->string('module');
            $table->boolean('view');
        });
        Schema::create('sucursales', function (Blueprint $table): void {
            $table->integer('id')->primary();
            $table->string('nombre');
        });
        Schema::create('vendedores', function (Blueprint $table): void {
            $table->integer('id')->primary();
            $table->string('nombre');
            $table->unsignedBigInteger('id_users')->nullable();
            $table->unsignedBigInteger('id_usuario')->nullable();
            $table->integer('id_sucursal');
        });
        Schema::create('estatus', function (Blueprint $table): void {
            $table->integer('id')->primary();
            $table->string('descripcion')->nullable();
            $table->string('tipo')->nullable();
        });
        Schema::create('ventas', function (Blueprint $table): void {
            $table->integer('id_venta')->primary();
            $table->dateTime('fecha_registro');
            $table->decimal('importe', 10, 3);
            $table->decimal('iva_aplicado', 10, 3);
            $table->decimal('descuento', 10, 0)->nullable();
            $table->integer('id_vendedor');
            $table->integer('id_sucursal');
            $table->integer('id_estatus');
        });
        Schema::create('detalle_venta', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('id_venta');
            $table->unsignedInteger('id_producto');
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
            $table->dateTime('fecha');
            $table->integer('id_venta');
            $table->integer('id_sucursal');
            $table->integer('id_usuario');
            $table->boolean('nota_credito');
            $table->decimal('abono', 10, 3);
        });

        DB::table('sucursales')->insert([
            ['id' => 1, 'nombre' => 'Sucursal Centro'],
            ['id' => 2, 'nombre' => 'Sucursal Norte'],
        ]);
        DB::table('vendedores')->insert([
            ['id' => 11, 'nombre' => 'Vendedor Uno', 'id_users' => 101, 'id_usuario' => 101, 'id_sucursal' => 1],
            ['id' => 12, 'nombre' => 'Vendedor Dos', 'id_users' => 102, 'id_usuario' => 102, 'id_sucursal' => 2],
        ]);
        DB::table('estatus')->insert([
            ['id' => 0, 'descripcion' => 'Cancelado', 'tipo' => 'venta'],
            ['id' => 1, 'descripcion' => 'Completado', 'tipo' => 'venta'],
        ]);
        DB::table('ventas')->insert([
            [
                'id_venta' => 100,
                'fecha_registro' => '2026-11-10 10:00:00',
                'importe' => 110,
                'iva_aplicado' => 16,
                'descuento' => 10,
                'id_vendedor' => 11,
                'id_sucursal' => 1,
                'id_estatus' => 1,
            ],
            [
                'id_venta' => 101,
                'fecha_registro' => '2026-11-10 11:00:00',
                'importe' => 990,
                'iva_aplicado' => 16,
                'descuento' => 0,
                'id_vendedor' => 11,
                'id_sucursal' => 1,
                'id_estatus' => 0,
            ],
            [
                'id_venta' => 102,
                'fecha_registro' => '2026-11-11 12:00:00',
                'importe' => 50,
                'iva_aplicado' => 16,
                'descuento' => 0,
                'id_vendedor' => 12,
                'id_sucursal' => 2,
                'id_estatus' => 1,
            ],
        ]);
        DB::table('detalle_venta')->insert([
            ['id_venta' => 100, 'id_producto' => 501, 'cantidad' => 2, 'precio_unitario' => 50],
            ['id_venta' => 102, 'id_producto' => 502, 'cantidad' => 1, 'precio_unitario' => 50],
        ]);
        DB::table('almacenes')->insert(['clave' => 1, 'id_sucursal' => 1]);
        DB::table('devoluciones')->insert([
            [
                'id' => 1,
                'id_almacen' => 1,
                'id_usuario' => 101,
                'fecha' => '2026-11-11 10:00:00',
                'id_orden' => 100,
                'tipo' => 2,
                'estatus' => 1,
            ],
        ]);
        DB::table('detalle_devolucion')->insert([
            ['id' => 1, 'id_devolucion' => 1, 'id_producto' => 501, 'cantidad_devuelta' => 1, 'precio' => 20],
        ]);
        DB::table('movimientos_cuentas_clientes')->insert([
            [
                'id' => 1,
                'estatus' => 'A',
                'fecha' => '2026-11-10 12:00:00',
                'id_venta' => 100,
                'id_sucursal' => 1,
                'id_usuario' => 101,
                'nota_credito' => true,
                'abono' => 5,
            ],
        ]);
    }
}
