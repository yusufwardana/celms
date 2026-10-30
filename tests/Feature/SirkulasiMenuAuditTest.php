<?php

namespace Tests\Feature;

use App\Models\DetailPeminjaman;
use App\Models\DokumenAdministrasi;
use App\Models\Eksemplar;
use App\Models\Menu;
use App\Models\Peminjaman;
use App\Models\User;
use App\Services\PermissionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Permission;

class SirkulasiMenuAuditTest extends TestCase
{
    use RefreshDatabase;

    public function test_sirkulasi_menu_routes_are_registered(): void
    {
        $routes = [
            'sirkulasi' => 'sirkulasi.index',
            'sirkulasi.peminjaman' => 'permohonan.admin.index',
            'sirkulasi.pengembalian' => 'permohonan.admin.pengembalian.form',
            'sirkulasi.reservasi' => 'sirkulasi.reservasi.index',
            'sirkulasi.denda' => 'sirkulasi.denda.index',
            'sirkulasi.pengunjung' => 'sirkulasi.pengunjung.index',
        ];

        foreach ($routes as $key => $routeName) {
            Menu::create([
                'key' => $key,
                'title' => $key,
                'route' => $routeName,
                'is_active' => true,
            ]);

            $this->assertTrue(Route::has($routeName), $key);
            $this->assertSame($routeName, Menu::where('key', $key)->value('route'));
        }
    }

    public function test_sidebar_only_contains_sirkulasi_children_the_user_can_view(): void
    {
        foreach ([
            'sirkulasi.view',
            'sirkulasi.peminjaman.view',
            'sirkulasi.pengembalian.view',
            'sirkulasi.reservasi.view',
            'sirkulasi.denda.view',
            'sirkulasi.pengunjung.view',
        ] as $permissionName) {
            Permission::findOrCreate($permissionName, 'web');
        }

        $parent = Menu::create([
            'key' => 'sirkulasi',
            'title' => 'Sirkulasi',
            'route' => 'sirkulasi.index',
            'is_active' => true,
        ]);

        foreach (['peminjaman', 'pengembalian', 'reservasi', 'denda', 'pengunjung'] as $key) {
            Menu::create([
                'parent_id' => $parent->id,
                'key' => 'sirkulasi.'.$key,
                'title' => $key,
                'route' => 'sirkulasi.'.$key.'.index',
                'is_active' => true,
            ]);
        }

        $user = User::factory()->create();
        $user->givePermissionTo('sirkulasi.reservasi.view');

        $sirkulasi = collect(app(PermissionService::class)->sidebarFor($user))
            ->firstWhere('key', 'sirkulasi');

        $this->assertNotNull($sirkulasi);
        $this->assertSame(['sirkulasi.reservasi'], collect($sirkulasi['children'])->pluck('key')->all());
    }

    public function test_return_form_can_process_a_borrowed_book(): void
    {
        Permission::findOrCreate('permohonan.admin.approve', 'web');
        $admin = User::factory()->create();
        $admin->givePermissionTo('permohonan.admin.approve');
        $peminjaman = Peminjaman::factory()->borrowed()->create();
        $eksemplar = Eksemplar::factory()->dipinjam()->create();
        $detail = DetailPeminjaman::factory()->create([
            'peminjaman_id' => $peminjaman->id,
            'eksemplar_id' => $eksemplar->id,
            'buku_id' => $eksemplar->buku_id,
            'status' => 'dipinjam',
        ]);

        $this->actingAs($admin)
            ->get(route('permohonan.admin.pengembalian.form', ['trx' => $peminjaman->nomor_transaksi]))
            ->assertOk()
            ->assertSee(route('permohonan.admin.pengembalian.proses', $peminjaman->id), false);

        $this->actingAs($admin)
            ->post(route('permohonan.admin.pengembalian.proses', $peminjaman->id), [
                'detail' => [
                    $detail->id => [
                        'kembalikan' => 1,
                        'kondisi_kembali' => 'baik',
                    ],
                ],
            ])
            ->assertRedirect(route('permohonan.admin.index'));

        $this->assertSame('dikembalikan', $detail->fresh()->status);
        $this->assertSame(Peminjaman::STATUS_RETURNED, $peminjaman->fresh()->status);
    }

    public function test_return_form_reports_validation_errors_when_no_book_is_selected(): void
    {
        Permission::findOrCreate('permohonan.admin.approve', 'web');
        $admin = User::factory()->create();
        $admin->givePermissionTo('permohonan.admin.approve');
        $peminjaman = Peminjaman::factory()->borrowed()->create();

        $this->actingAs($admin)
            ->from(route('permohonan.admin.pengembalian.form', $peminjaman->nomor_transaksi))
            ->post(route('permohonan.admin.pengembalian.proses', $peminjaman->id))
            ->assertSessionHasErrors('detail');
    }

    public function test_sarpras_route_redirects_to_existing_inventory_page(): void
    {
        Permission::findOrCreate('sarpras.view', 'web');
        $user = User::factory()->create();
        $user->givePermissionTo('sarpras.view');

        $this->actingAs($user)
            ->get(route('sarpras.index'))
            ->assertRedirect(route('koleksi.inventaris.index'));
    }

    public function test_sop_view_permission_allows_document_details_without_general_administrasi_permission(): void
    {
        Permission::findOrCreate('administrasi.sop.view', 'web');
        Permission::findOrCreate('administrasi.view', 'web');
        $user = User::factory()->create();
        $user->givePermissionTo('administrasi.sop.view');
        $document = DokumenAdministrasi::create([
            'judul' => 'SOP Layanan',
            'kategori_dokumen' => 'sop',
            'file_path' => 'private/administrasi/sop/sop.pdf',
            'tipe_file' => 'pdf',
            'ukuran_file' => 10,
            'status' => 'aktif',
            'user_id' => $user->id,
        ]);

        $this->actingAs($user)
            ->get(route('administrasi.show', ['kategori' => 'sop', 'dokuman' => $document->id]))
            ->assertOk()
            ->assertSee('SOP Layanan');

        $this->actingAs($user)
            ->get(route('administrasi.show', ['kategori' => 'tata_tertib', 'dokuman' => $document->id]))
            ->assertForbidden();
    }
}
