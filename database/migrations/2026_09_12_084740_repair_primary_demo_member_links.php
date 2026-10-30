<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $links = [
            ['user' => 'demo_user_siswa', 'type' => 'siswa'],
            ['user' => 'demo_user_guru', 'type' => 'guru'],
            ['user' => 'demo_user_tendik', 'type' => 'tendik'],
        ];

        foreach ($links as $link) {
            $userId = DB::table('users')->where('demo_id', $link['user'])->value('id');
            $member = DB::table('anggota')
                ->where('tipe_anggota', $link['type'])
                ->whereNull('user_id')
                ->orderBy('id')
                ->first();

            if ($userId !== null && $member !== null) {
                DB::table('anggota')->where('id', $member->id)->update([
                    'user_id' => $userId,
                    'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        DB::table('anggota')
            ->whereIn('user_id', DB::table('users')->whereIn('demo_id', [
                'demo_user_siswa', 'demo_user_guru', 'demo_user_tendik',
            ])->pluck('id'))
            ->update(['user_id' => null, 'updated_at' => now()]);
    }
};
