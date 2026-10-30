<?php

namespace Tests\Feature\Auth;

use App\Models\Anggota;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class MemberLoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_login_with_email_username_or_active_member_identity(): void
    {
        $user = User::factory()->create([
            'email' => 'admin@example.test',
            'username' => 'admin-user',
            'password' => Hash::make('secret'),
        ]);
        $member = User::factory()->create(['email' => null, 'password' => Hash::make('secret')]);
        Anggota::factory()->create(['user_id' => $member->id, 'no_identitas' => '0042', 'status' => 'aktif']);

        foreach (['admin@example.test', 'admin-user', '0042'] as $identifier) {
            $this->withSession(['url.intended' => '/keanggotaan/anggota'])
                ->post('/login', ['identifier' => $identifier, 'password' => 'secret'])
                ->assertRedirect('/dashboard');
            $this->post('/logout');
        }
    }

    public function test_invalid_identifier_is_rejected(): void
    {
        $this->from('/login')
            ->post('/login', ['identifier' => 'unknown', 'password' => 'secret'])
            ->assertRedirect('/login')
            ->assertSessionHasErrors('identifier');
    }
}
