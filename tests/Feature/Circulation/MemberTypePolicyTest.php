<?php

namespace Tests\Feature\Circulation;

use App\Models\Anggota;
use App\Models\Setting;
use App\Services\CirculationPolicyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;

class MemberTypePolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_policy_returns_distinct_rules_for_each_member_type(): void
    {
        Setting::set('sirkulasi.kebijakan.siswa', [
            'max_loans' => 2,
            'loan_days' => 7,
            'max_renewals' => 1,
            'fine_rate' => 1000,
        ]);
        Setting::set('sirkulasi.kebijakan.guru', [
            'max_loans' => 5,
            'loan_days' => 14,
            'max_renewals' => 2,
            'fine_rate' => 1500,
        ]);
        Setting::set('sirkulasi.kebijakan.tendik', [
            'max_loans' => 4,
            'loan_days' => 10,
            'max_renewals' => 1,
            'fine_rate' => 1250,
        ]);

        $service = app(CirculationPolicyService::class);
        $rules = [];
        foreach (['siswa', 'guru', 'tendik'] as $memberType) {
            $anggota = Anggota::factory()->create(['tipe_anggota' => $memberType]);
            $rules[$memberType] = $service->for($anggota);
        }

        $this->assertSame(2, $rules['siswa']['max_loans']);
        $this->assertSame(14, $rules['guru']['loan_days']);
        $this->assertSame(1250, $rules['tendik']['fine_rate']);
        $this->assertNotSame($rules['siswa'], $rules['guru']);
        $this->assertNotSame($rules['guru'], $rules['tendik']);
    }
}
