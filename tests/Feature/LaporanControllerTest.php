<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;
use Spatie\Permission\Models\Permission;

class LaporanControllerTest extends TestCase
{
    use RefreshDatabase;

    private function userWith(array $permissions): User
    {
        foreach ($permissions as $name) {
            Permission::findOrCreate($name, 'web');
        }
        $user = User::factory()->create();
        $user->givePermissionTo($permissions);

        return $user;
    }

    public function test_generate_rejects_invalid_tipe(): void
    {
        $user = $this->userWith(['laporan.view']);

        $this->actingAs($user)
            ->get(route('laporan.generate', ['tipe_laporan' => 'hacker']))
            ->assertSessionHasErrors('tipe_laporan');
    }

    public function test_peminjaman_requires_date_range(): void
    {
        $user = $this->userWith(['laporan.view']);

        $this->actingAs($user)
            ->get(route('laporan.generate', ['tipe_laporan' => 'peminjaman']))
            ->assertSessionHasErrors('start_date');
    }

    public function test_export_without_permission_is_forbidden(): void
    {
        $user = $this->userWith(['laporan.view']);

        $this->actingAs($user)
            ->get(route('laporan.generate', [
                'tipe_laporan' => 'koleksi',
                'export' => 'excel',
            ]))
            ->assertForbidden();
    }

    public function test_koleksi_report_renders_for_viewer(): void
    {
        $user = $this->userWith(['laporan.view']);

        $this->actingAs($user)
            ->get(route('laporan.generate', ['tipe_laporan' => 'koleksi']))
            ->assertOk();
    }

    public function test_index_exposes_category_filter_options(): void
    {
        $user = $this->userWith(['laporan.view']);

        $this->actingAs($user)
            ->get(route('laporan.index'))
            ->assertOk()
            ->assertViewHas('filterOptions')
            ->assertSee('laporanFilterOptions', false);
    }

    public function test_generate_accepts_category_filter(): void
    {
        $user = $this->userWith(['laporan.view']);

        $this->actingAs($user)
            ->get(route('laporan.generate', ['tipe_laporan' => 'koleksi', 'kategori' => '1']))
            ->assertOk();
    }
}
