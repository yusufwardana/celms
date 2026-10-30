<?php

namespace App\Services;

use App\Models\Anggota;
use App\Models\Setting;

class CirculationPolicyService
{
    /**
     * @return array{max_loans:int,loan_days:int,max_renewals:int,fine_rate:int}
     */
    public function for(Anggota $anggota): array
    {
        $defaults = [
            'max_loans' => (int) (Setting::get('maksimal_pinjam') ?: 3),
            'loan_days' => (int) (Setting::get('lama_pinjam_default') ?: 7),
            'max_renewals' => 1,
            'fine_rate' => (int) (Setting::get('denda_per_hari') ?: 1000),
        ];

        $configured = Setting::get('sirkulasi.kebijakan.'.$anggota->tipe_anggota, []);
        if (! is_array($configured)) {
            return $defaults;
        }

        return [
            'max_loans' => max(1, (int) ($configured['max_loans'] ?? $defaults['max_loans'])),
            'loan_days' => max(1, (int) ($configured['loan_days'] ?? $defaults['loan_days'])),
            'max_renewals' => max(0, (int) ($configured['max_renewals'] ?? $defaults['max_renewals'])),
            'fine_rate' => max(0, (int) ($configured['fine_rate'] ?? $defaults['fine_rate'])),
        ];
    }
}
