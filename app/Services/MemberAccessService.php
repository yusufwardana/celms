<?php

namespace App\Services;

use App\Models\User;

class MemberAccessService
{
    /**
     * Legacy roles remain accepted only while the user has a valid member profile.
     */
    public function isMember(User $user): bool
    {
        return $user->anggota !== null
            && ($user->hasRole('anggota') || $user->hasAnyRole(['siswa', 'guru', 'tendik']));
    }
}
