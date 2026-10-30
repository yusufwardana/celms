<?php

return [
    'kepala_sekolah' => [
        'allowed' => [],
        'denied' => [
            'system.settings.update',
            'system.users.store',
            'system.users.update',
            'system.users.destroy',
            'system.roles.store',
            'system.roles.update',
            'system.roles.destroy',
            'sirkulasi.denda.bayar',
            'sirkulasi.denda.waive',
            'permohonan.admin.approve',
            'permohonan.admin.reject',
            'permohonan.admin.handover',
            'permohonan.admin.pengembalian.proses',
            'permohonan.admin.perpanjang',
        ],
    ],
    'pustakawan' => [
        'allowed' => [
            'koleksi.buku.store',
            'koleksi.buku.update',
            'koleksi.buku.eksemplar.store',
            'anggota.store',
            'permohonan.admin.approve',
            'sirkulasi.denda.bayar',
            'sirkulasi.reservasi.fulfill',
        ],
        'denied' => [
            'system.settings.update',
            'system.update.install',
            'system.users.store',
            'system.roles.store',
        ],
    ],
    'kepala_perpustakaan' => [
        'allowed' => [
            'koleksi.buku.store',
            'anggota.store',
            'permohonan.admin.approve',
            'sirkulasi.denda.waive',
        ],
        'denied' => [
            'system.update.install',
            'system.settings.update',
            'system.users.store',
            'system.roles.store',
        ],
    ],
    'super_admin' => [
        'allowed' => ['*'],
        'denied' => [],
    ],
];
