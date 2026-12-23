<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class VentasClientesTest extends TestCase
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

    public function test_returns_each_applied_payment_and_totals_only_payments_for_completed_sales(): void
    {
        $this->autenticar();

        $this->getJson(
            '/api/reportes/ventas-clientes?desde=2026-11-10&hasta=2026-11-11&sucursal_id=1'
        )->assertOk()
            ->assertJsonPath('titulo', 'Ventas por cliente')
            ->assertJsonCount(3, 'grupos')
            ->assertJsonCount(1, 'grupos.0.filas')
            ->assertJsonPath('grupos.0.tipo_pago', 'Efectivo')
            ->assertJsonPath('grupos.0.subtotal.total', 60)
            ->assertJsonPath('grupos.1.subtotal.total', 40)
            ->assertJsonPath('grupos.2.subtotal.total', 0)
            ->assertJsonPath('resumen_tipos_pago.2.total', 0)
            ->assertJsonPath('totales.total', 100);
    }

    public function test_splits_each_payment_by_sale_tax_rate_and_honors_all_filters(): void
    {
        $this->autenticar();

        $this->getJson(
            '/api/reportes/ventas-clientes?desde=2026-11-10&hasta=2026-11-11&folio_venta=0001&cliente_id=1&nombre_cliente=Juan&tipo_pago_id=1&vendedor_id=1&sucursal_id=1'
        )->assertOk()
            ->assertJsonCount(1, 'grupos.0.filas')
            ->assertJsonPath('grupos.0.filas.0.fecha', '2026-11-10')
            ->assertJsonPath('grupos.0.filas.0.subtotal', 51.72)
            ->assertJsonPath('grupos.0.filas.0.iva', 8.28)
            ->assertJsonPath('grupos.0.filas.0.total_pago', 60)
            ->assertJsonPath('grupos.0.filas.0.cliente', 'Juan Perez')
            ->assertJsonPath('filtros.cliente', 'Juan Perez')
            ->assertJsonPath('filtros.tipo_pago', 'Efectivo')
            ->assertJsonPath('filtros.vendedor', 'Vendedor Uno')
            ->assertJsonPath('filtros.sucursal', 'Sucursal Centro')
            ->assertJsonPath('totales.total', 60);
    }

    public function test_payment_date_range_is_inclusive_and_empty_results_keep_all_payment_types_at_zero(): void
    {
        $this->autenticar();

        $this->getJson(
            '/api/reportes/ventas-clientes?desde=2026-11-10&hasta=2026-11-10&sucursal_id=1'
        )->assertOk()
            ->assertJsonCount(1, 'grupos.0.filas')
            ->assertJsonPath('totales.total', 60);

        $this->getJson(
            '/api/reportes/ventas-clientes?desde=2026-12-01&hasta=2026-12-02&sucursal_id=1'
        )->assertOk()
            ->assertJsonCount(3, 'grupos')
            ->assertJsonCount(0, 'grupos.0.filas')
            ->assertJsonPath('grupos.0.subtotal.total', 0)
            ->assertJsonPath('totales.subtotal', 0)
            ->assertJsonPath('totales.iva', 0)
            ->assertJsonPath('totales.total', 0);
    }

    public function test_validates_dates_and_filter_ids(): void
    {
        $this->autenticar();

        $this->getJson('/api/reportes/ventas-clientes?desde=2026-11-11&hasta=2026-11-10')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['hasta']);

        $this->getJson('/api/reportes/ventas-clientes?desde=2025-11-01&hasta=2026-11-03')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['hasta']);

        $this->getJson(
            '/api/reportes/ventas-clientes?desde=2026-11-10&hasta=2026-11-11&tipo_pago_id=999'
        )->assertUnprocessable()
            ->assertJsonValidationErrors(['tipo_pago_id']);
    }

    public function test_downloads_pdf_and_excel_with_report_filename_and_content_type(): void
    {
        $this->autenticar();
        $url = '/api/reportes/ventas-clientes?desde=2026-11-10&hasta=2026-11-11&sucursal_id=1&formato=';

        $this->get($url . 'pdf')
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf')
            ->assertHeader(
                'content-disposition',
                'attachment; filename=ventas-clientes_2026-11-10_2026-11-11.pdf'
            );

        $this->get($url . 'excel')
            ->assertOk()
            ->assertHeader(
                'content-type',
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
            )
            ->assertHeader(
                'content-disposition',
                'attachment; filename=ventas-clientes_2026-11-10_2026-11-11.xlsx'
            );
    }

    public function test_non_admin_cannot_select_another_branch(): void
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
            'role_id' => 2,
            'rol_id' => 2,
            'sucursal_id' => 1,
        ]);
        Sanctum::actingAs($usuario);

        $this->getJson(
            '/api/reportes/ventas-clientes?desde=2026-11-10&hasta=2026-11-11&sucursal_id=2'
        )->assertForbidden();
    }

    private function autenticar(): void
    {
        DB::table('roles')->insert(['id' => 1, 'name' => 'Super Administrador']);
        $usuario = User::create([
            'name' => 'Administrador',
            'email' => 'admin@example.test',
            'password' => 'password',
            'role_id' => 1,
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
            $table->unsignedBigInteger('role_id')->nullable();
            $table->unsignedBigInteger('rol_id')->nullable();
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
            $table->string('logo')->nullable();
            $table->string('tel')->nullable();
            $table->string('tel2')->nullable();
            $table->string('direccion')->nullable();
            $table->integer('id_company')->nullable();
        });
        Schema::create('company', function (Blueprint $table): void {
            $table->integer('id')->primary();
            $table->string('conceptnamecompany')->nullable();
            $table->string('direccion')->nullable();
            $table->text('logo')->nullable();
        });
        Schema::create('estatus', function (Blueprint $table): void {
            $table->integer('id')->primary();
            $table->string('descripcion')->nullable();
            $table->string('tipo')->nullable();
        });
        Schema::create('tipos_pago', function (Blueprint $table): void {
            $table->integer('id')->primary();
            $table->string('descripcion')->nullable();
            $table->boolean('controlado')->default(false);
            $table->string('descripcion2')->nullable();
            $table->integer('orden')->default(0);
        });
        Schema::create('customers', function (Blueprint $table): void {
            $table->integer('id')->primary();
            $table->string('nombre_comercial')->nullable();
            $table->string('razon_social')->nullable();
        });
        Schema::create('vendedores', function (Blueprint $table): void {
            $table->integer('id')->primary();
            $table->string('nombre');
        });
        Schema::create('ventas', function (Blueprint $table): void {
            $table->integer('id_venta')->primary();
            $table->string('folio_venta');
            $table->integer('id_cliente');
            $table->integer('id_estatus');
            $table->dateTime('fecha_registro');
            $table->decimal('importe', 10, 3);
            $table->decimal('iva_aplicado', 10, 3);
            $table->integer('id_usuario');
            $table->integer('id_sucursal');
            $table->integer('id_vendedor');
        });
        Schema::create('detalle_venta_pago', function (Blueprint $table): void {
            $table->integer('id')->primary();
            $table->integer('id_venta');
            $table->integer('id_metodo');
            $table->decimal('monto_aplicado', 10, 4);
            $table->dateTime('fecha');
            $table->string('notes')->nullable();
        });

        DB::table('company')->insert([
            'id' => 1,
            'conceptnamecompany' => 'Empresa de Prueba',
            'direccion' => 'Dirección configurada',
            'logo' => '',
        ]);
        DB::table('sucursales')->insert([
            [
                'id' => 1,
                'nombre' => 'Sucursal Centro',
                'logo' => '',
                'tel' => '5550000001',
                'tel2' => '5550000002',
                'direccion' => 'Dirección de sucursal',
                'id_company' => 1,
            ],
            [
                'id' => 2,
                'nombre' => 'Sucursal Norte',
                'logo' => '',
                'tel' => '5550000003',
                'tel2' => '',
                'direccion' => 'Otra dirección',
                'id_company' => 1,
            ],
        ]);
        DB::table('estatus')->insert([
            ['id' => 1, 'descripcion' => 'Completado', 'tipo' => 'venta'],
            ['id' => 2, 'descripcion' => 'Proceso', 'tipo' => 'venta'],
            ['id' => 3, 'descripcion' => 'Cancelado', 'tipo' => 'venta'],
            ['id' => 4, 'descripcion' => 'Cotización', 'tipo' => 'venta'],
        ]);
        DB::table('tipos_pago')->insert([
            ['id' => 1, 'descripcion' => 'Efectivo', 'controlado' => true, 'descripcion2' => 'Cash', 'orden' => 1],
            ['id' => 2, 'descripcion' => 'Tarjeta', 'controlado' => true, 'descripcion2' => 'Card', 'orden' => 2],
            ['id' => 3, 'descripcion' => 'Transferencia', 'controlado' => true, 'descripcion2' => 'Transfer', 'orden' => 3],
        ]);
        DB::table('customers')->insert([
            ['id' => 1, 'nombre_comercial' => 'Juan Perez', 'razon_social' => 'Juan Perez S.A.'],
            ['id' => 2, 'nombre_comercial' => 'Maria Lopez', 'razon_social' => 'Maria Lopez S.A.'],
        ]);
        DB::table('vendedores')->insert([
            ['id' => 1, 'nombre' => 'Vendedor Uno'],
            ['id' => 2, 'nombre' => 'Vendedor Dos'],
        ]);
        DB::table('ventas')->insert([
            [
                'id_venta' => 1,
                'folio_venta' => '0001',
                'id_cliente' => 1,
                'id_estatus' => 1,
                'fecha_registro' => '2026-11-10 12:00:00',
                'importe' => 100,
                'iva_aplicado' => 16,
                'id_usuario' => 1,
                'id_sucursal' => 1,
                'id_vendedor' => 1,
            ],
            [
                'id_venta' => 2,
                'folio_venta' => '0002',
                'id_cliente' => 2,
                'id_estatus' => 1,
                'fecha_registro' => '2026-11-11 12:00:00',
                'importe' => 100,
                'iva_aplicado' => 0,
                'id_usuario' => 1,
                'id_sucursal' => 2,
                'id_vendedor' => 2,
            ],
            [
                'id_venta' => 3,
                'folio_venta' => '0003',
                'id_cliente' => 1,
                'id_estatus' => 2,
                'fecha_registro' => '2026-11-10 13:00:00',
                'importe' => 99,
                'iva_aplicado' => 16,
                'id_usuario' => 1,
                'id_sucursal' => 1,
                'id_vendedor' => 1,
            ],
            [
                'id_venta' => 4,
                'folio_venta' => '0004',
                'id_cliente' => 1,
                'id_estatus' => 3,
                'fecha_registro' => '2026-11-10 14:00:00',
                'importe' => 999,
                'iva_aplicado' => 16,
                'id_usuario' => 1,
                'id_sucursal' => 1,
                'id_vendedor' => 1,
            ],
            [
                'id_venta' => 5,
                'folio_venta' => '0005',
                'id_cliente' => 1,
                'id_estatus' => 4,
                'fecha_registro' => '2026-11-10 15:00:00',
                'importe' => 888,
                'iva_aplicado' => 16,
                'id_usuario' => 1,
                'id_sucursal' => 1,
                'id_vendedor' => 1,
            ],
        ]);
        DB::table('detalle_venta_pago')->insert([
            [
                'id' => 1,
                'id_venta' => 1,
                'id_metodo' => 1,
                'monto_aplicado' => 60,
                'fecha' => '2026-11-10 23:59:59',
                'notes' => 'Pago en efectivo',
            ],
            [
                'id' => 2,
                'id_venta' => 1,
                'id_metodo' => 2,
                'monto_aplicado' => 40,
                'fecha' => '2026-11-11 00:00:00',
                'notes' => 'Pago con tarjeta',
            ],
            [
                'id' => 3,
                'id_venta' => 2,
                'id_metodo' => 1,
                'monto_aplicado' => 100,
                'fecha' => '2026-11-11 09:00:00',
                'notes' => 'Pago de sucursal norte',
            ],
            [
                'id' => 4,
                'id_venta' => 3,
                'id_metodo' => 1,
                'monto_aplicado' => 99,
                'fecha' => '2026-11-10 10:00:00',
                'notes' => 'Pago de venta pendiente',
            ],
            [
                'id' => 5,
                'id_venta' => 4,
                'id_metodo' => 1,
                'monto_aplicado' => 999,
                'fecha' => '2026-11-10 10:00:00',
                'notes' => 'Pago de venta cancelada',
            ],
            [
                'id' => 6,
                'id_venta' => 5,
                'id_metodo' => 1,
                'monto_aplicado' => 888,
                'fecha' => '2026-11-10 10:00:00',
                'notes' => 'Pago de cotización',
            ],
        ]);
    }
}
