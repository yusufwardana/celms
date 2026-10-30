<?php

namespace Tests\Feature\Koleksi;

use App\Models\Inventaris;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;
use Spatie\Permission\Models\Role;

/**
 * Batch 18 regression: locks the Inventaris master-data CRUD contract,
 * the nomor_inventaris uniqueness rule, and the kondisi enum whitelist.
 */
class InventarisTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);

        $user = User::factory()->create();
        $user->assignRole('super_admin');

        return $user;
    }

    private function validPayload(array $overrides = []): array
    {
        return array_merge([
            'nomor_inventaris' => 'INV-0001',
            'nama_barang' => 'Meja Baca',
            'kategori_barang' => 'Furnitur',
            'jumlah' => 5,
            'kondisi' => 'baik',
            'tahun_pengadaan' => 2020,
            'sumber_dana' => 'BOS',
            'keterangan' => null,
        ], $overrides);
    }

    public function test_user_can_create_inventaris(): void
    {
        $this->actingAs($this->admin())
            ->postJson(route('koleksi.inventaris.store'), $this->validPayload())
            ->assertCreated()
            ->assertJson(['success' => true]);

        $this->assertDatabaseHas('inventaris', [
            'nomor_inventaris' => 'INV-0001',
            'jumlah' => 5,
            'kondisi' => 'baik',
        ]);
    }

    public function test_user_can_update_inventaris(): void
    {
        $inventaris = Inventaris::create($this->validPayload());

        $this->actingAs($this->admin())
            ->putJson(route('koleksi.inventaris.update', $inventaris), $this->validPayload([
                'nama_barang' => 'Kursi Baca',
                'kondisi' => 'rusak_ringan',
            ]))
            ->assertOk()
            ->assertJson(['success' => true]);

        $this->assertDatabaseHas('inventaris', [
            'id' => $inventaris->id,
            'nama_barang' => 'Kursi Baca',
            'kondisi' => 'rusak_ringan',
        ]);
    }

    public function test_user_can_delete_inventaris(): void
    {
        $inventaris = Inventaris::create($this->validPayload());

        $this->actingAs($this->admin())
            ->deleteJson(route('koleksi.inventaris.destroy', $inventaris))
            ->assertOk()
            ->assertJson(['success' => true]);

        $this->assertSoftDeleted($inventaris);
    }

    public function test_duplicate_nomor_inventaris_is_rejected(): void
    {
        Inventaris::create($this->validPayload());

        $this->actingAs($this->admin())
            ->postJson(route('koleksi.inventaris.store'), $this->validPayload())
            ->assertStatus(422)
            ->assertJsonValidationErrors('nomor_inventaris');

        $this->assertSame(1, Inventaris::where('nomor_inventaris', 'INV-0001')->count());
    }

    public function test_invalid_kondisi_is_rejected(): void
    {
        $this->actingAs($this->admin())
            ->postJson(route('koleksi.inventaris.store'), $this->validPayload([
                'kondisi' => 'hancur_lebur',
            ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('kondisi');

        $this->assertDatabaseMissing('inventaris', ['nomor_inventaris' => 'INV-0001']);
    }

    public function test_non_positive_jumlah_is_rejected(): void
    {
        $this->actingAs($this->admin())
            ->postJson(route('koleksi.inventaris.store'), $this->validPayload([
                'jumlah' => 0,
            ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('jumlah');
    }
}
