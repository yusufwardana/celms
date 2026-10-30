<?php

namespace Tests\Feature\Koleksi;

use App\Models\Buku;
use App\Models\Eksemplar;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;
use Spatie\Permission\Models\Role;

class EksemplarTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);

        $user = User::factory()->create();
        $user->assignRole('super_admin');

        return $user;
    }

    public function test_user_can_create_eksemplar(): void
    {
        $buku = Buku::factory()->create();

        $this->actingAs($this->admin())
            ->post(route('koleksi.buku.eksemplar.store', $buku), [
                'nomor_barcode' => 'BK-0001',
                'kondisi' => 'baik',
                'status_sirkulasi' => 'tersedia',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('eksemplar', [
            'buku_id' => $buku->id,
            'nomor_barcode' => 'BK-0001',
        ]);
    }

    public function test_user_can_update_eksemplar(): void
    {
        $buku = Buku::factory()->create();
        $eksemplar = Eksemplar::factory()->create(['buku_id' => $buku->id]);

        $this->actingAs($this->admin())
            ->put(route('koleksi.buku.eksemplar.update', [$buku, $eksemplar]), [
                'nomor_barcode' => 'BK-0002',
                'kondisi' => 'rusak_ringan',
                'status_sirkulasi' => 'dipinjam',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('eksemplar', [
            'id' => $eksemplar->id,
            'nomor_barcode' => 'BK-0002',
            'kondisi' => 'rusak_ringan',
            'status_sirkulasi' => 'dipinjam',
        ]);
    }

    public function test_user_can_delete_eksemplar(): void
    {
        $buku = Buku::factory()->create();
        $eksemplar = Eksemplar::factory()->create(['buku_id' => $buku->id]);

        $this->actingAs($this->admin())
            ->delete(route('koleksi.buku.eksemplar.destroy', [$buku, $eksemplar]))
            ->assertOk();

        $this->assertSoftDeleted('eksemplar', ['id' => $eksemplar->id]);
    }

    public function test_barcode_is_unique(): void
    {
        $buku = Buku::factory()->create();
        Eksemplar::factory()->create(['buku_id' => $buku->id, 'nomor_barcode' => 'BK-0001']);

        $this->actingAs($this->admin())
            ->from(route('koleksi.buku.eksemplar.index', $buku))
            ->post(route('koleksi.buku.eksemplar.store', $buku), [
                'nomor_barcode' => 'BK-0001',
                'kondisi' => 'baik',
                'status_sirkulasi' => 'tersedia',
            ])
            ->assertSessionHasErrors('nomor_barcode');
    }
}
