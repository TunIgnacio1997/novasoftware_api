<?php

namespace App\Http\Controllers;

use App\Http\Requests\DashboardVentasRequest;
use App\Services\DashboardVentasService;

class DashboardVentasController extends Controller
{
    public function ventas(
        DashboardVentasRequest $request,
        DashboardVentasService $dashboard
    ) {
        $usuario = $request->user();
        $filtros = $request->validated();
        $rol = mb_strtolower(trim(($usuario->role ?? $usuario->rol)?->name ?? ''));
        $esAdministrador = in_array($rol, [
            'admin',
            'administrador',
            'super admin',
            'super administrador',
        ], true);

        if (! $esAdministrador) {
            $sucursalPermitida = (int) ($usuario->sucursal_id ?? 0);

            abort_if($sucursalPermitida < 1, 403, 'El usuario no tiene una sucursal asignada.');
            abort_if(
                isset($filtros['sucursal_id'])
                    && (int) $filtros['sucursal_id'] !== $sucursalPermitida,
                403,
                'No tiene acceso a la sucursal solicitada.'
            );

            $filtros['sucursal_id'] = $sucursalPermitida;
            $filtros['usuario_id'] = (int) $usuario->getAuthIdentifier();
        }

        $filtros['desde'] = \Illuminate\Support\Carbon::parse($filtros['desde'])->toDateString();
        $filtros['hasta'] = \Illuminate\Support\Carbon::parse($filtros['hasta'])->toDateString();

        return response()->json($dashboard->obtener($filtros));
    }
}
