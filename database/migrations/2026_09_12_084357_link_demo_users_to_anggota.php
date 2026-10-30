<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $links = [
            'demo_user_siswa' => 'demo_anggota_001',
            'demo_user_guru' => 'demo_anggota_005',
            'demo_user_tendik' => 'demo_anggota_007',
        ];

        foreach ($links as $userDemoId => $memberDemoId) {
            $userId = DB::table('users')->where('demo_id', $userDemoId)->value('id');
            $memberQuery = DB::table('anggota')->where('demo_id', $memberDemoId)->whereNull('user_id');

            if ($userId !== null && $memberQuery->exists()) {
                $memberQuery->update(['user_id' => $userId, 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        DB::table('anggota')
            ->whereIn('demo_id', ['demo_anggota_001', 'demo_anggota_005', 'demo_anggota_007'])
            ->update(['user_id' => null, 'updated_at' => now()]);
    }
};
