<?php

use App\Models\Activity;
use App\Models\Almacen;
use App\Models\Cliente;
use App\Models\Cobratario;
use App\Models\Contact;
use App\Models\Estatus;
use App\Models\Familias;
use App\Models\Producto;
use App\Models\Proveedor;
use App\Models\SubFamilia;
use App\Models\Sucursal;
use App\Models\TipoPago;
use App\Models\UnidadMedida;
use App\Models\User;
use App\Models\Vendedor;

return [
    'familias' => [
        'model' => Familias::class,
        'columnas' => ['id', 'nombre', 'comision'],
        'encabezados' => ['ID', 'Nombre', 'Comisión'],
        'titulo' => 'Catálogo de Familias',
    ],
    'subfamilias' => [
        'model' => SubFamilia::class,
        'columnas' => ['id', 'nombre', 'id_familia'],
        'encabezados' => ['ID', 'Nombre', 'ID de familia'],
        'titulo' => 'Catálogo de Subfamilias',
    ],
    'unidades-medida' => [
        'model' => UnidadMedida::class,
        'columnas' => ['id', 'nombre', 'created_at'],
        'encabezados' => ['ID', 'Nombre', 'Fecha de creación'],
        'titulo' => 'Catálogo de Unidades de Medida',
    ],
    'sucursales' => [
        'model' => Sucursal::class,
        'columnas' => ['id', 'nombre', 'tel', 'correo', 'direccion', 'ciudad', 'estado', 'id_company'],
        'encabezados' => ['ID', 'Nombre', 'Teléfono', 'Correo', 'Dirección', 'Ciudad', 'Estado', 'ID de empresa'],
        'titulo' => 'Catálogo de Sucursales',
    ],
    'almacenes' => [
        'model' => Almacen::class,
        'columnas' => ['clave', 'nombre', 'id_sucursal', 'principal'],
        'encabezados' => ['Clave', 'Nombre', 'ID de sucursal', 'Principal'],
        'titulo' => 'Catálogo de Almacenes',
    ],
    'productos' => [
        'model' => Producto::class,
        'columnas' => ['id', 'item_number', 'item_name', 'unit_m', 'unit_price', 'familia', 'sub_familia', 'supplier_id', 'estatus'],
        'encabezados' => ['ID', 'Número de artículo', 'Nombre', 'Unidad', 'Precio', 'Familia', 'Subfamilia', 'ID de proveedor', 'Estatus'],
        'titulo' => 'Catálogo de Productos',
    ],
    'clientes' => [
        'model' => Cliente::class,
        'columnas' => ['id', 'num_cliente', 'razon_social', 'nombre_comercial', 'telef1', 'email', 'rfc', 'saldo', 'estatus'],
        'encabezados' => ['ID', 'Número de cliente', 'Razón social', 'Nombre comercial', 'Teléfono', 'Correo', 'RFC', 'Saldo', 'Estatus'],
        'titulo' => 'Catálogo de Clientes',
    ],
    'contactos' => [
        'model' => Contact::class,
        'columnas' => ['id', 'contactable_type', 'contactable_id', 'first_name', 'father_last_name', 'phone', 'mobile_whatsapp', 'email'],
        'encabezados' => ['ID', 'Tipo relacionado', 'ID relacionado', 'Nombre', 'Apellido paterno', 'Teléfono', 'Celular', 'Correo'],
        'titulo' => 'Catálogo de Contactos',
    ],
    'actividades' => [
        'model' => Activity::class,
        'columnas' => ['id', 'title', 'type', 'status', 'scheduled_at', 'completed_at', 'user_id'],
        'encabezados' => ['ID', 'Título', 'Tipo', 'Estatus', 'Fecha programada', 'Fecha de conclusión', 'ID de usuario'],
        'titulo' => 'Catálogo de Actividades',
    ],
    'proveedores' => [
        'model' => Proveedor::class,
        'columnas' => ['id', 'num_proveedor', 'nombre_comercial', 'razon_social', 'telef1', 'email', 'rfc', 'saldo', 'estatus'],
        'encabezados' => ['ID', 'Número de proveedor', 'Nombre comercial', 'Razón social', 'Teléfono', 'Correo', 'RFC', 'Saldo', 'Estatus'],
        'titulo' => 'Catálogo de Proveedores',
    ],
    'vendedores' => [
        'model' => Vendedor::class,
        'columnas' => ['id', 'clave', 'nombre', 'telef', 'email', 'comision', 'tipo', 'id_sucursal'],
        'encabezados' => ['ID', 'Clave', 'Nombre', 'Teléfono', 'Correo', 'Comisión', 'Tipo', 'ID de sucursal'],
        'titulo' => 'Catálogo de Vendedores',
    ],
    'cobratarios' => [
        'model' => Cobratario::class,
        'columnas' => ['id', 'clave', 'nombre', 'telef', 'email', 'id_sucursal', 'comision', 'estatus'],
        'encabezados' => ['ID', 'Clave', 'Nombre', 'Teléfono', 'Correo', 'ID de sucursal', 'Comisión', 'Estatus'],
        'titulo' => 'Catálogo de Cobratarios',
    ],
    'estatus' => [
        'model' => Estatus::class,
        'columnas' => ['id', 'descripcion', 'tipo'],
        'encabezados' => ['ID', 'Descripción', 'Tipo'],
        'titulo' => 'Catálogo de Estatus',
    ],
    'tipos-pago' => [
        'model' => TipoPago::class,
        'columnas' => ['id', 'descripcion', 'controlado', 'descripcion2', 'orden'],
        'encabezados' => ['ID', 'Descripción', 'Controlado', 'Descripción adicional', 'Orden'],
        'titulo' => 'Catálogo de Tipos de Pago',
    ],
    'usuarios' => [
        'model' => User::class,
        'columnas' => ['id', 'name', 'user', 'email', 'sucursal_id', 'rol_id', 'role_id'],
        'encabezados' => ['ID', 'Nombre', 'Usuario', 'Correo', 'ID de sucursal', 'ID de rol', 'ID de perfil'],
        'titulo' => 'Catálogo de Usuarios',
    ],
];
