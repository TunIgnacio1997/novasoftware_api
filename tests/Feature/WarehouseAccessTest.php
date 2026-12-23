<?php

namespace Tests\Feature;

use App\Models\Producto;
use App\Models\User;
use App\Models\Venta;
use App\Services\InventoryService;
use App\Services\SaleService;
use DomainException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class WarehouseAccessTest extends TestCase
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

        $this->createSchema();
        DB::table('roles')->insert([
            ['id' => 1, 'name' => 'Super Administrador'],
            ['id' => 2, 'name' => 'Vendedor'],
        ]);
        DB::table('almacenes')->insert([
            ['clave' => 2, 'nombre' => 'Principal Centro', 'id_company' => 1, 'id_sucursal' => 1, 'principal' => true],
            ['clave' => 4, 'nombre' => 'Alterno Centro', 'id_company' => 1, 'id_sucursal' => 1, 'principal' => false],
            ['clave' => 5, 'nombre' => 'Principal Norte', 'id_company' => 1, 'id_sucursal' => 2, 'principal' => true],
        ]);
    }

    public function test_seller_sees_only_branch_primary_and_assigned_alternates(): void
    {
        $seller = $this->createUser('Vendedor', 2, 1);
        DB::table('user_almacenes')->insert([
            'user_id' => $seller->id,
            'almacen_id' => 4,
        ]);
        Sanctum::actingAs($seller);

        $this->getJson('/api/getAlmacenes?itemPage=100')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonFragment(['clave' => 2])
            ->assertJsonFragment(['clave' => 4])
            ->assertJsonMissing(['clave' => 5]);
    }

    public function test_seller_cannot_create_a_sale_from_another_branch(): void
    {
        Sanctum::actingAs($this->createUser('Vendedor', 2, 1));

        $this->postJson('/api/createVenta', [
            'almacen' => 5,
            'cliente' => ['id' => 1],
            'total' => 10,
            'productos' => [[
                'id' => 1,
                'totalqty' => 1,
                'punitario' => 10,
                'total' => 10,
                'um' => 'Pieza',
            ]],
            'tiposPago' => [],
        ])->assertForbidden();
    }

    public function test_seller_cannot_use_an_unassigned_secondary_warehouse(): void
    {
        Sanctum::actingAs($this->createUser('Vendedor', 2, 1));

        $this->postJson('/api/createVenta', [
            'almacen' => 4,
            'cliente' => ['id' => 1],
            'total' => 10,
            'productos' => [[
                'id' => 1,
                'totalqty' => 1,
                'punitario' => 10,
                'total' => 10,
                'um' => 'Pieza',
            ]],
            'tiposPago' => [],
        ])->assertForbidden();
    }

    public function test_assigned_alternate_sale_uses_the_authenticated_seller_and_branch(): void
    {
        $seller = $this->createUser('Vendedor', 2, 1);
        DB::table('user_almacenes')->insert([
            'user_id' => $seller->id,
            'almacen_id' => 4,
        ]);
        Sanctum::actingAs($seller);

        $saleService = \Mockery::mock(SaleService::class);
        $saleService->shouldReceive('crearVenta')
            ->once()
            ->withArgs(function (array $data) use ($seller): bool {
                return $data['almacen'] === 4
                    && $data['vendedor']['id'] === $seller->id
                    && $data['vendedor']['sucursal_id'] === 1
                    && $data['productos'][0]['um'] === 'Pieza';
            })
            ->andReturn(new Venta);
        $this->app->instance(SaleService::class, $saleService);

        $this->postJson('/api/createVenta', [
            'almacen' => 4,
            'vendedor' => ['id' => 999, 'sucursal_id' => 2],
            'cliente' => ['id' => 1],
            'total' => 10,
            'productos' => [[
                'id' => 1,
                'totalqty' => 1,
                'punitario' => 10,
                'total' => 10,
                'um' => 'Pieza',
                'producto' => ['id_unidad_medida' => 1, 'unit_m' => 'Pieza'],
            ]],
            'tiposPago' => [['id' => 1, 'descripcion' => 'EFECTIVO', 'paga' => 10]],
        ])->assertOk()
            ->assertJsonPath('success', true);
    }

    public function test_stock_shortage_is_rejected_without_decrementing_inventory(): void
    {
        DB::table('existencias')->insert([
            'id_producto' => 1,
            'id_almacen' => 2,
            'cantidad' => 2,
        ]);

        try {
            DB::transaction(function (): void {
                app(InventoryService::class)->removeStock([
                    'id' => 1,
                    'totalqty' => 3,
                ], 2);
            });
            $this->fail('Expected insufficient inventory to reject the stock removal.');
        } catch (DomainException $exception) {
            $this->assertSame(
                'Existencia insuficiente para completar la venta.',
                $exception->getMessage()
            );
        }

        $this->assertDatabaseHas('existencias', [
            'id_producto' => 1,
            'id_almacen' => 2,
            'cantidad' => 2,
        ]);
    }

    public function test_product_stock_is_scoped_to_the_sellers_primary_warehouse(): void
    {
        DB::table('productos')->insert([
            'id' => 1,
            'item_name' => 'Producto de prueba',
            'item_number' => 'PR-1',
            'familia' => 'General',
        ]);
        DB::table('existencias')->insert([
            ['id_producto' => 1, 'id_almacen' => 2, 'cantidad' => 3],
            ['id_producto' => 1, 'id_almacen' => 5, 'cantidad' => 8],
        ]);
        Sanctum::actingAs($this->createUser('Vendedor', 2, 1));

        $this->getJson('/api/buscarProductoVenta?search=Producto')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.stock', 3);

        $this->assertEquals(3, Producto::findOrFail(1)->stock);
    }

    public function test_admin_can_assign_an_alternate_warehouse_only_in_the_users_branch(): void
    {
        Sanctum::actingAs($this->createUser('Administrador', 1, null));
        $seller = $this->createUser('Vendedor', 2, 1);

        $this->putJson("/api/users/{$seller->id}/almacenes", ['almacenes' => [4]])
            ->assertOk()
            ->assertJsonPath('user_id', $seller->id)
            ->assertJsonFragment(['clave' => 4]);

        $this->putJson("/api/users/{$seller->id}/almacenes", ['almacenes' => [5]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['almacenes']);

        $this->assertDatabaseHas('user_almacenes', [
            'user_id' => $seller->id,
            'almacen_id' => 4,
        ]);
        $this->assertDatabaseMissing('user_almacenes', [
            'user_id' => $seller->id,
            'almacen_id' => 5,
        ]);
    }

    public function test_non_admin_cannot_change_warehouse_assignments(): void
    {
        Sanctum::actingAs($this->createUser('Vendedor', 2, 1));
        $target = $this->createUser('Otro vendedor', 2, 1);

        $this->putJson("/api/users/{$target->id}/almacenes", ['almacenes' => [4]])
            ->assertForbidden();
    }

    public function test_warehouse_list_requires_authentication(): void
    {
        $this->getJson('/api/getAlmacenes')->assertUnauthorized();
    }

    public function test_seller_gets_validation_error_when_branch_has_no_primary_warehouse(): void
    {
        DB::table('almacenes')->where('clave', 2)->delete();
        Sanctum::actingAs($this->createUser('Vendedor', 2, 1));

        $this->getJson('/api/getAlmacenes')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['almacen']);
    }

    private function createUser(string $name, int $roleId, ?int $branchId): User
    {
        return User::create([
            'name' => $name,
            'email' => strtolower($name).$roleId.($branchId ?? 'admin').'@example.test',
            'password' => 'password',
            'role_id' => $roleId,
            'rol_id' => $roleId,
            'sucursal_id' => $branchId,
        ]);
    }

    private function createSchema(): void
    {
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email');
            $table->string('password');
            $table->unsignedBigInteger('role_id')->nullable();
            $table->unsignedBigInteger('rol_id')->nullable();
            $table->integer('sucursal_id')->nullable();
            $table->timestamps();
        });
        Schema::create('roles', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
        });
        Schema::create('almacenes', function (Blueprint $table): void {
            $table->integer('clave')->primary();
            $table->string('nombre');
            $table->integer('id_company');
            $table->integer('id_sucursal');
            $table->boolean('principal');
        });
        $migration = require base_path(
            'database/migrations/2026_12_23_000001_create_user_almacenes_table.php'
        );
        $migration->up();

        Schema::create('productos', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->string('item_name');
            $table->string('item_number');
            $table->string('familia')->nullable();
        });
        Schema::create('existencias', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->bigInteger('id_producto');
            $table->bigInteger('id_almacen');
            $table->decimal('cantidad', 10, 0);
            $table->timestamps();
        });
        Schema::create('imagenes_producto', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('id_producto');
            $table->text('imagen');
            $table->timestamps();
        });
        Schema::create('vendedores', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('id_users')->nullable();
        });
    }
}
