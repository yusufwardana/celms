<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Tests\TestCase;

class MemberLoginCompatibilityTest extends TestCase
{
    public function test_user_model_exposes_member_authentication_fields_without_hiding_admin_email(): void
    {
        $user = new User;

        $this->assertContains('username', $user->getFillable());
        $this->assertContains('email', $user->getFillable());
        $this->assertContains('must_change_password', $user->getFillable());
        $this->assertContains('password', $user->getHidden());
        $this->assertContains('remember_token', $user->getHidden());
        $serializedUser = $user->toArray();
        $this->assertArrayNotHasKey('password', $serializedUser);
        $this->assertArrayNotHasKey('remember_token', $serializedUser);
        $this->assertSame('boolean', $user->getCasts()['must_change_password']);
    }
}
