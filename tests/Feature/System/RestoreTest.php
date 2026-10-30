<?php

namespace Tests\Feature\System;

use App\Models\Backup;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;
use Spatie\Permission\Models\Permission;

class RestoreTest extends TestCase
{
    use RefreshDatabase;

    public function test_restore_page_requires_view_permission(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('system.restore.index'))
            ->assertForbidden();
    }

    public function test_restore_page_lists_database_backups_for_authorized_user(): void
    {
        $user = $this->authorizedUser('sistem.restore.view');
        Backup::create([
            'nama_file' => 'backup_db_20260913_120000.zip',
            'tipe' => 'database',
            'ukuran_mb' => 1,
            'user_id' => $user->id,
            'status' => 'completed',
        ]);

        $this->actingAs($user)
            ->get(route('system.restore.index'))
            ->assertOk()
            ->assertViewIs('system.restore.index')
            ->assertSee('backup_db_20260913_120000.zip');
    }

    public function test_restore_action_requires_restore_permission(): void
    {
        $user = $this->authorizedUser('sistem.restore.view');
        $backup = Backup::create([
            'nama_file' => 'backup_db_20260913_120000.zip',
            'tipe' => 'database',
            'ukuran_mb' => 1,
            'user_id' => $user->id,
            'status' => 'completed',
        ]);

        $this->actingAs($user)
            ->post(route('system.restore.process', $backup))
            ->assertForbidden();
    }

    private function authorizedUser(string $permission): User
    {
        Permission::findOrCreate($permission, 'web');
        $user = User::factory()->create();
        $user->givePermissionTo($permission);

        return $user;
    }
}
