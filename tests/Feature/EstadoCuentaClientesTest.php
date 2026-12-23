<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class EstadoCuentaClientesTest extends TestCase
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

    public function test_requires_authentication_and_permission_module_29(): void
    {
        $this->getJson('/api/reportes/estado-cuenta-clientes')->assertUnauthorized();

        $this->autenticar(false);
        $this->getJson('/api/reportes/estado-cuenta-clientes')->assertForbidden();
    }

    public function test_returns_only_company_customers_with_matching_movements_and_totals(): void
    {
        $this->autenticar();
        $this->crearCliente(1, 'C-0015', 'Empresa SA de CV', [
            'nombre_comercial' => 'Empresa',
            'telef1' => '9961234567',
            'calle' => '20',
            'num_ext' => '45',
            'cruzamiento' => '21',
            'colonia' => 'CENTRO',
            'ciudad' => 'Calkiní',
            'municipio' => 'Calkiní',
            'saldo' => 1520.5,
            'email' => 'contacto@empresa.mx',
        ]);
        $this->crearCliente(2, 'C-0016', 'Sin movimientos', ['saldo' => 50]);
        $this->crearCliente(3, 'C-0017', 'Otra empresa', ['id_company' => 2, 'saldo' => 900]);
        $this->movimiento(1, '2026-11-10 10:00:00');
        $this->movimiento(3, '2026-11-10 11:00:00');

        $this->getJson('/api/reportes/estado-cuenta-clientes?company_id=2')
            ->assertOk()
            ->assertJsonPath('titulo', 'Estado de cuenta de clientes')
            ->assertJsonPath('filtros.clave', null)
            ->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.id', 1)
            ->assertJsonPath('items.0.direccion', 'C-20 #45 X 21 COL. CENTRO, Calkiní, Calkiní')
            ->assertJsonPath('items.0.saldo', 1520.5)
            ->assertJsonPath('totales.clientes', 1)
            ->assertJsonPath('totales.saldo', 1520.5)
            ->assertDontSee('Otra empresa');
    }

    public function test_applies_movement_date_range_and_returns_empty_totals(): void
    {
        $this->autenticar();
        $this->crearCliente(1, 'C-01', 'Cliente A', ['saldo' => 12]);
        $this->movimiento(1, '2026-11-10 23:59:59');

        $this->getJson('/api/reportes/estado-cuenta-clientes?desde=2026-11-11&hasta=2026-11-11')
            ->assertOk()
            ->assertJsonCount(0, 'items')
            ->assertJsonPath('totales.clientes', 0)
            ->assertJsonPath('totales.saldo', 0);

        $this->getJson('/api/reportes/estado-cuenta-clientes?desde=2026-11-10&hasta=2026-11-10')
            ->assertOk()
            ->assertJsonCount(1, 'items')
            ->assertJsonPath('filtros.desde', '2026-11-10');
    }

    public function test_applies_partial_combined_filters_and_escapes_like_wildcards(): void
    {
        $this->autenticar();
        $this->crearCliente(1, 'ABC_15', 'Empresa Especial SA', ['telef1' => '1234567890']);
        $this->crearCliente(2, 'ABC-16', 'Empresa Especial SA', ['telef1' => '1234567000']);
        $this->movimiento(1, '2026-11-10 10:00:00');
        $this->movimiento(2, '2026-11-10 10:00:00');

        $this->getJson(
            '/api/reportes/estado-cuenta-clientes?clave=ABC&razon_social=Especial&telefono=123456789'
        )->assertOk()->assertJsonCount(1, 'items')->assertJsonPath('items.0.id', 1);

        $this->getJson('/api/reportes/estado-cuenta-clientes?clave=%')
            ->assertOk()->assertJsonCount(0, 'items');
    }

    public function test_exports_pdf_and_excel_using_the_report_service(): void
    {
        $this->autenticar();
        $this->crearCliente(1, 'C-01', 'Cliente A', ['saldo' => 12]);
        $this->movimiento(1, '2026-11-10 10:00:00');
        $base = '/api/reportes/estado-cuenta-clientes?formato=';

        $this->get($base . 'pdf')
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf')
            ->assertHeader(
                'content-disposition',
                'attachment; filename=estado-cuenta-clientes_todos_todos.pdf'
            );
        $this->get($base . 'excel')
            ->assertOk()
            ->assertHeader(
                'content-type',
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
            )
            ->assertHeader(
                'content-disposition',
                'attachment; filename=estado-cuenta-clientes_todos_todos.xlsx'
            );
    }

    public function test_rejects_invalid_and_reversed_dates_and_builds_address_without_empty_parts(): void
    {
        $this->autenticar();
        $this->getJson('/api/reportes/estado-cuenta-clientes?desde=2026-11-12&hasta=2026-11-10')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['hasta']);
        $this->getJson('/api/reportes/estado-cuenta-clientes?desde=2026-02-30')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['desde']);

        $this->crearCliente(1, 'C-01', 'Cliente A', ['ciudad' => 'Mérida']);
        $this->movimiento(1, '2026-11-10 10:00:00');
        $this->getJson('/api/reportes/estado-cuenta-clientes')
            ->assertOk()
            ->assertJsonPath('items.0.direccion', 'Mérida')
            ->assertJsonPath('items.0.telefono', null);
    }

    private function autenticar(bool $conPermiso = true): void
    {
        DB::table('roles')->insert(['id' => 2, 'name' => 'Usuario']);
        if ($conPermiso) {
            DB::table('role_permissions')->insert([
                'role_id' => 2,
                'module' => '29',
                'view' => true,
                'create' => false,
                'edit' => false,
                'delete' => false,
            ]);
        }
        DB::table('sucursales')->insert(['id' => 1, 'id_company' => 1]);
        $usuario = User::create([
            'name' => 'Usuario de prueba',
            'email' => 'usuario@example.test',
            'password' => 'password',
            'role_id' => 2,
            'rol_id' => 2,
            'sucursal_id' => 1,
        ]);
        Sanctum::actingAs($usuario);
    }

    private function crearCliente(int $id, string $clave, string $razonSocial, array $extras = []): void
    {
        DB::table('customers')->insert(array_merge([
            'id' => $id,
            'num_cliente' => $clave,
            'razon_social' => $razonSocial,
            'nombre_comercial' => null,
            'telef1' => null,
            'calle' => null,
            'num_ext' => null,
            'cruzamiento' => null,
            'colonia' => null,
            'ciudad' => null,
            'municipio' => null,
            'email' => null,
            'saldo' => 0,
            'id_company' => 1,
        ], $extras));
    }

    private function movimiento(int $clienteId, string $fecha): void
    {
        DB::table('movimientos_cuentas_clientes')->insert([
            'id_cliente' => $clienteId,
            'tipo_pago' => 1,
            'fecha' => $fecha,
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
        Schema::create('role_permissions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('role_id');
            $table->string('module');
            $table->boolean('view')->default(false);
            $table->boolean('create')->default(false);
            $table->boolean('edit')->default(false);
            $table->boolean('delete')->default(false);
        });
        Schema::create('sucursales', function (Blueprint $table): void {
            $table->integer('id')->primary();
            $table->integer('id_company');
        });
        Schema::create('customers', function (Blueprint $table): void {
            $table->integer('id')->primary();
            $table->string('num_cliente')->nullable();
            $table->string('razon_social')->nullable();
            $table->string('nombre_comercial')->nullable();
            $table->string('telef1')->nullable();
            $table->string('calle')->nullable();
            $table->string('num_ext')->nullable();
            $table->string('cruzamiento')->nullable();
            $table->string('colonia')->nullable();
            $table->string('ciudad')->nullable();
            $table->string('municipio')->nullable();
            $table->string('email')->nullable();
            $table->decimal('saldo', 10, 3)->nullable();
            $table->integer('id_company');
        });
        Schema::create('tipos_pago', function (Blueprint $table): void {
            $table->increments('id');
        });
        Schema::create('movimientos_cuentas_clientes', function (Blueprint $table): void {
            $table->increments('id');
            $table->integer('id_cliente');
            $table->dateTime('fecha')->nullable();
            $table->tinyInteger('tipo_pago')->default(0);
        });
        DB::table('tipos_pago')->insert(['id' => 1]);
    }
}
