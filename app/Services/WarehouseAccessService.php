<?php

namespace App\Services;

use App\Models\Almacen;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

class WarehouseAccessService
{
    private const ADMIN_ROLE_NAMES = [
        'admin',
        'administrador',
        'super admin',
        'super administrador',
    ];

    public function isAdministrator(User $user): bool
    {
        $roleName = strtolower(trim($user->rol?->name ?? $user->role?->name ?? ''));

        return (int) ($user->rol_id ?? $user->role_id) === 1
            || in_array($roleName, self::ADMIN_ROLE_NAMES, true);
    }

    public function queryAccessibleWarehouses(User $user): Builder
    {
        if ($this->isAdministrator($user)) {
            return Almacen::query();
        }

        $branchId = (int) $user->sucursal_id;
        if ($branchId < 1) {
            throw new AuthorizationException('El usuario no tiene una sucursal asignada.');
        }

        $this->principalWarehouse($branchId);

        return Almacen::query()
            ->where('id_sucursal', $branchId)
            ->where(function (Builder $query) use ($user): void {
                $query->where('principal', true)
                    ->orWhereHas('usuariosAutorizados', function (Builder $users) use ($user): void {
                        $users->whereKey($user->getKey());
                    });
            });
    }

    public function resolveRequestedWarehouse(User $user, ?int $warehouseId): Almacen
    {
        if ($warehouseId === null) {
            if ($user->sucursal_id === null) {
                throw ValidationException::withMessages([
                    'almacen' => 'Indica el almacén para esta operación.',
                ]);
            }

            return $this->principalWarehouse((int) $user->sucursal_id);
        }

        $warehouse = Almacen::query()->findOrFail($warehouseId);
        $this->authorizeWarehouse($user, $warehouse);

        return $warehouse;
    }

    public function authorizeWarehouse(User $user, Almacen $warehouse): void
    {
        if ($this->isAdministrator($user)) {
            return;
        }

        if (
            $user->sucursal_id === null
            || (int) $warehouse->id_sucursal !== (int) $user->sucursal_id
        ) {
            throw new AuthorizationException('No tienes acceso a almacenes de otra sucursal.');
        }

        $this->principalWarehouse((int) $user->sucursal_id);

        if (
            ! $warehouse->principal
            && ! $user->almacenesAutorizados()
                ->where('almacenes.clave', $warehouse->getKey())
                ->exists()
        ) {
            throw new AuthorizationException('No tienes permiso para usar este almacén.');
        }
    }

    private function principalWarehouse(int $branchId): Almacen
    {
        $warehouse = Almacen::query()
            ->where('id_sucursal', $branchId)
            ->where('principal', true)
            ->first();

        if ($warehouse === null) {
            throw ValidationException::withMessages([
                'almacen' => 'La sucursal del usuario no tiene un almacén principal configurado.',
            ]);
        }

        return $warehouse;
    }
}
