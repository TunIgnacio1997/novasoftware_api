<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class EstadoCuentaClienteResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => data_get($this->resource, 'id'),
            'num_cliente' => data_get($this->resource, 'num_cliente'),
            'razon_social' => data_get($this->resource, 'razon_social'),
            'nombre_comercial' => data_get($this->resource, 'nombre_comercial'),
            'telefono' => data_get($this->resource, 'telefono'),
            'direccion' => data_get($this->resource, 'direccion'),
            'email' => data_get($this->resource, 'email'),
            'saldo' => (float) data_get($this->resource, 'saldo', 0),
        ];
    }
}
