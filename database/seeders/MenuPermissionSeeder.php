<?php

namespace Database\Seeders;

use App\Models\Menu;
use App\Models\MenuPermission;
use App\Services\PermissionService;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * MenuPermissionSeeder
 *
 * Menyiapkan seluruh data modul "Pengaturan Hak Akses Menu":
 *  1. Membuat 7 role RBAC (super_admin s/d guest).
 *  2. Membangun pohon menu (tree) sesuai struktur pada spesifikasi.
 *  3. Mendaftarkan aksi/hak akses (view, create, dst) untuk tiap menu.
 *  4. Menjalankan PermissionService::rebuild() untuk membuat permission Spatie.
 *  5. Memberikan default permission untuk tiap role sesuai contoh spesifikasi.
 *
 * Idempotent — memakai firstOrCreate/updateOrCreate sehingga aman diulang dan
 * tidak menimpa data yang sudah dikustomisasi Super Admin.
 */
class MenuPermissionSeeder extends Seeder
{
    /**
     * Definisi pohon menu. Format tiap node:
     *   [key, title, icon, route|null, [actions...], [children...]]
     * Jika actions kosong, default = ['view'].
     */
    private function menuDefinitions(): array
    {
        $crud = ['view', 'create', 'edit', 'delete'];
        $crudExport = array_merge($crud, ['export_pdf', 'export_excel', 'import_excel', 'print']);

        return [
            ['dashboard', 'Dashboard', 'fa-solid fa-grid-2', 'dashboard', ['view'], []],
            ['landing', 'Beranda', 'fa-solid fa-house', 'landing', ['view', 'edit'], []],

            ['koleksi', 'Koleksi', 'fa-solid fa-book', 'koleksi.buku.index', ['view'], [
                ['koleksi.buku', 'Buku', 'fa-solid fa-book', 'koleksi.buku.index', $crudExport, []],
                ['koleksi.kategori', 'Kategori', 'fa-solid fa-tags', 'koleksi.kategori.index', $crud, []],
                ['koleksi.rak', 'Rak', 'fa-solid fa-layer-group', 'koleksi.rak.index', $crud, []],
                ['koleksi.penulis', 'Penulis', 'fa-solid fa-user-pen', 'koleksi.penulis.index', $crud, []],
                ['koleksi.penerbit', 'Penerbit', 'fa-solid fa-building', 'koleksi.penerbit.index', $crud, []],
                ['koleksi.inventaris', 'Inventaris', 'fa-solid fa-boxes-stacked', 'koleksi.inventaris.index', $crudExport, []],
            ]],

            ['anggota', 'Keanggotaan', 'fa-solid fa-users', 'anggota.index', $crudExport, []],

            ['sirkulasi', 'Sirkulasi', 'fa-solid fa-right-left', 'sirkulasi.index', ['view'], [
                ['sirkulasi.peminjaman', 'Peminjaman', 'fa-solid fa-hand-holding', 'permohonan.admin.index', array_merge($crud, ['approve', 'print']), []],
                ['sirkulasi.pengembalian', 'Pengembalian', 'fa-solid fa-rotate-left', 'permohonan.admin.pengembalian.form', array_merge($crud, ['approve', 'print']), []],
                ['sirkulasi.reservasi', 'Reservasi', 'fa-solid fa-calendar-check', 'sirkulasi.reservasi.index', array_merge($crud, ['approve']), []],
                ['sirkulasi.denda', 'Denda', 'fa-solid fa-money-bill-wave', 'sirkulasi.denda.index', array_merge($crud, ['approve', 'print']), []],
                ['sirkulasi.pengunjung', 'Pengunjung', 'fa-solid fa-user-check', 'sirkulasi.pengunjung.index', array_merge($crud, ['export_excel']), []],
            ]],

            ['permohonan', 'Permohonan Peminjaman', 'fa-solid fa-cart-shopping', 'permohonan.admin.index', ['view'], [
                ['permohonan.katalog', 'Katalog Buku', 'fa-solid fa-book', 'permohonan.katalog', ['view', 'create'], []],
                ['permohonan.admin', 'Dashboard Admin', 'fa-solid fa-gauge-high', 'permohonan.admin.index', ['view', 'approve'], []],
            ]],

            ['dokumen', 'Dokumen', 'fa-solid fa-file', 'dokumen.index', array_merge($crud, ['download', 'upload']), []],
            ['laporan', 'Laporan', 'fa-solid fa-chart-pie', 'laporan.index', ['view', 'export_pdf', 'export_excel', 'print'], []],
            ['literasi', 'Literasi', 'fa-solid fa-book-open-reader', 'gls.dashboard', array_merge($crud, ['approve', 'export_excel', 'upload', 'peserta', 'jurnal', 'finalisasi']), []],
            ['sarpras', 'Sarpras', 'fa-solid fa-chair', 'sarpras.index', $crud, []],

            ['administrasi', 'Administrasi', 'fa-solid fa-folder-open', 'administrasi.sop', ['view'], [
                ['administrasi.sop', 'SOP', 'fa-solid fa-file-lines', 'administrasi.sop', $crudExport, []],
                ['administrasi.tata_tertib', 'Tata Tertib', 'fa-solid fa-scroll', 'administrasi.tata_tertib', $crudExport, []],
                ['administrasi.struktur', 'Struktur Organisasi', 'fa-solid fa-sitemap', 'administrasi.struktur', $crudExport, []],
            ]],

            ['sistem', 'System Management', 'fa-solid fa-gear', null, ['view'], [
                ['sistem.user', 'User', 'fa-solid fa-users', 'system.users.index', array_merge($crud, ['manage']), []],
                ['sistem.role', 'Role', 'fa-solid fa-user-shield', 'system.roles.index', array_merge($crud, ['manage']), []],
                ['sistem.permission', 'Menu Permission', 'fa-solid fa-user-lock', 'system.permissions.index', ['view', 'edit'], []],
                ['sistem.backup', 'Backup', 'fa-solid fa-database', 'system.backup.index', ['view', 'create', 'download'], []],
                ['sistem.restore', 'Restore', 'fa-solid fa-clock-rotate-left', 'system.restore.index', ['view', 'restore'], []],
                ['sistem.update', 'Update', 'fa-solid fa-cloud-arrow-up', 'system.update', ['view', 'upload'], []],
                ['sistem.setting', 'Setting', 'fa-solid fa-sliders', 'system.settings.index', ['view', 'edit'], []],
                ['sistem.contents', 'Landing Content', 'fa-solid fa-newspaper', 'system.contents.index', ['view', 'create', 'edit', 'delete', 'upload'], []],
                ['sistem.menus', 'Menu Manager', 'fa-solid fa-list', 'system.menus.index', ['view', 'create', 'edit', 'delete'], []],
                ['sistem.media', 'Media Manager', 'fa-solid fa-photo-film', 'system.media.index', ['view', 'create', 'delete'], []],
                ['sistem.demo', 'Demo Data', 'fa-solid fa-flask', 'system.demo.index', ['view', 'import'], []],
                ['sistem.license', 'License', 'fa-solid fa-key', 'system.license.index', ['view', 'activate'], []],
                ['sistem.info', 'System Info', 'fa-solid fa-circle-info', 'system.info.index', ['view'], []],
                ['sistem.theme', 'Theme', 'fa-solid fa-palette', 'system.theme.index', ['view', 'edit'], []],
                ['sistem.activity_log', 'Activity Log', 'fa-solid fa-list-check', 'system.activity-log.index', ['view', 'export_excel'], []],
                ['sistem.audit_log', 'Audit Log', 'fa-solid fa-shield-halved', 'system.permissions.audit', ['view', 'export_excel'], []],
            ]],
        ];
    }

    public function run(): void
    {
        // 1. Pastikan seluruh role RBAC ada.
        foreach (array_keys(PermissionService::roles()) as $roleName) {
            Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
        }

        // 2. Bangun pohon menu + aksi.
        $sort = 0;
        foreach ($this->menuDefinitions() as $node) {
            $this->createMenu($node, null, $sort);
            $sort++;
        }

        // 3. Buat permission Spatie dari definisi menu.
        $service = app(PermissionService::class);
        $service->rebuild();

        // 4. Default permission per role sesuai contoh spesifikasi.
        $this->assignDefaultRolePermissions();

        $service->clearCache();
    }

    /**
     * Buat satu node menu beserta submenu dan aksinya secara rekursif.
     */
    private function createMenu(array $node, ?int $parentId, int $sort): void
    {
        [$key, $title, $icon, $route, $actions, $children] = $node;

        $menu = Menu::updateOrCreate(
            ['key' => $key],
            [
                'parent_id' => $parentId,
                'title' => $title,
                'icon' => $icon,
                'route' => $route,
                'sort' => $sort,
                'is_active' => true,
            ]
        );

        $actions = $actions ?: ['view'];
        $labels = PermissionService::actions();

        foreach ($actions as $action) {
            MenuPermission::updateOrCreate(
                ['menu_id' => $menu->id, 'action' => $action],
                ['label' => $labels[$action] ?? ucfirst($action)]
            );
        }

        $childSort = 0;
        foreach ($children as $child) {
            $this->createMenu($child, $menu->id, $childSort);
            $childSort++;
        }
    }

    /**
     * Berikan default permission untuk tiap role sesuai contoh pada spesifikasi.
     * Super Admin tidak perlu diberi permission eksplisit (lolos via Gate::before).
     */
    private function assignDefaultRolePermissions(): void
    {
        $grants = [
            'kepala_sekolah' => [
                'dashboard.view', 'landing.view',
                'laporan.view', 'laporan.export_pdf', 'laporan.export_excel', 'laporan.print',
                'literasi.view',
            ],
            'kepala_perpustakaan' => [
                'dashboard.view', 'landing.view',
                'koleksi.view', 'koleksi.buku.view', 'koleksi.buku.create', 'koleksi.buku.edit', 'koleksi.buku.delete',
                'koleksi.kategori.view', 'koleksi.rak.view', 'koleksi.penulis.view', 'koleksi.penerbit.view',
                'anggota.view', 'anggota.create', 'anggota.edit', 'anggota.delete',
                'sirkulasi.view', 'sirkulasi.peminjaman.view', 'sirkulasi.peminjaman.create', 'sirkulasi.peminjaman.approve',
                'sirkulasi.pengembalian.view', 'sirkulasi.pengembalian.create', 'sirkulasi.denda.view', 'sirkulasi.denda.approve',
                'dokumen.view', 'dokumen.create', 'dokumen.edit', 'dokumen.delete', 'dokumen.download',
                'laporan.view', 'laporan.export_pdf', 'laporan.export_excel', 'laporan.print',
                'literasi.view',
                'sistem.view', 'sistem.setting.view', 'sistem.backup.view', 'sistem.user.view', 'sistem.role.view',
                'sistem.contents.view', 'sistem.menus.view', 'sistem.media.view', 'sistem.license.view', 'sistem.info.view',
            ],
            'pustakawan' => [
                'dashboard.view',
                'koleksi.view', 'koleksi.buku.view', 'koleksi.buku.create', 'koleksi.buku.edit',
                'koleksi.kategori.view', 'koleksi.rak.view', 'koleksi.penulis.view', 'koleksi.penerbit.view',
                'koleksi.inventaris.view',
                'anggota.view', 'anggota.create', 'anggota.edit', 'anggota.delete',
                'sirkulasi.view', 'sirkulasi.peminjaman.view', 'sirkulasi.peminjaman.create',
                'sirkulasi.pengembalian.view', 'sirkulasi.pengembalian.create',
                'sirkulasi.reservasi.view', 'sirkulasi.denda.view', 'sirkulasi.pengunjung.view',
                'permohonan.view', 'permohonan.admin.view', 'permohonan.admin.approve',
                'dokumen.view', 'dokumen.create', 'dokumen.edit', 'dokumen.download',
                'laporan.view',
                'literasi.view',
            ],
            'guru' => [
                'dashboard.view',
                'koleksi.view', 'koleksi.buku.view',
                'literasi.view', 'literasi.create', 'literasi.edit',
            ],
            'siswa' => [
                'dashboard.view',
                'koleksi.view', 'koleksi.buku.view',
                'permohonan.view', 'permohonan.katalog.view', 'permohonan.katalog.create',
                'literasi.view',
            ],
            'tendik' => [
                'dashboard.view', 'koleksi.view', 'koleksi.buku.view',
                'permohonan.view', 'permohonan.katalog.view', 'permohonan.katalog.create',
            ],
            'anggota' => [
                'dashboard.view', 'koleksi.view', 'koleksi.buku.view',
                'permohonan.view', 'permohonan.katalog.view', 'permohonan.katalog.create',
            ],
            'guest' => [
                'landing.view',
            ],
        ];

        foreach ($grants as $roleName => $permissions) {
            $role = Role::where('name', $roleName)->first();
            if (! $role) {
                continue;
            }

            // Hanya berikan permission yang benar-benar ada (hasil rebuild).
            $existing = Permission::whereIn('name', $permissions)
                ->pluck('name')
                ->all();

            // Gabungkan dengan permission lama agar kustomisasi tidak hilang.
            $merged = array_values(array_unique(array_merge(
                $role->permissions->pluck('name')->all(),
                $existing
            )));

            $role->syncPermissions($merged);
        }
    }
}
