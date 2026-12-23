<?php

namespace Tests\Unit;

use App\Models\User;
use PHPUnit\Framework\TestCase;

class UserPermissionTest extends TestCase
{
    public function test_super_admin_has_every_valid_permission_without_role_permission_records(): void
    {
        $user = new User(['rol_id' => 1]);

        foreach (['view', 'create', 'edit', 'delete'] as $action) {
            $this->assertTrue($user->hasPermission('any-module', $action));
        }
    }

    public function test_super_admin_does_not_bypass_invalid_actions(): void
    {
        $user = new User(['rol_id' => 1]);

        $this->assertFalse($user->hasPermission('any-module', 'manage'));
    }

    public function test_user_without_super_admin_role_does_not_gain_permission_automatically(): void
    {
        $user = new User();
        $user->setRelation('role', null);
        $user->setRelation('rol', null);

        $this->assertFalse($user->hasPermission('any-module', 'view'));
    }
}
