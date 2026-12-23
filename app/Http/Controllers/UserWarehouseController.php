<?php

namespace App\Http\Controllers;

use App\Models\Almacen;
use App\Models\User;
use App\Services\WarehouseAccessService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class UserWarehouseController extends Controller
{
    public function sync(
        Request $request,
        User $user,
        WarehouseAccessService $warehouseAccess
    ): JsonResponse {
        abort_unless($warehouseAccess->isAdministrator($request->user()), 403);

        $data = $request->validate([
            'almacenes' => ['present', 'array'],
            'almacenes.*' => ['required', 'integer', 'distinct', 'exists:almacenes,clave'],
        ]);

        if ($user->sucursal_id === null) {
            throw ValidationException::withMessages([
                'user' => 'El usuario debe tener una sucursal asignada antes de autorizar almacenes.',
            ]);
        }

        $warehouses = Almacen::query()
            ->whereIn('clave', $data['almacenes'])
            ->get();

        foreach ($warehouses as $warehouse) {
            if ((int) $warehouse->id_sucursal !== (int) $user->sucursal_id) {
                throw ValidationException::withMessages([
                    'almacenes' => 'Solo se pueden autorizar almacenes de la sucursal del usuario.',
                ]);
            }

            if ($warehouse->principal) {
                throw ValidationException::withMessages([
                    'almacenes' => 'El almacén principal se autoriza automáticamente.',
                ]);
            }
        }

        $user->almacenesAutorizados()->sync($warehouses->modelKeys());

        return response()->json([
            'user_id' => $user->getKey(),
            'almacenes' => $user->almacenesAutorizados()->get(),
        ]);
    }
}
