<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SystemUpdate extends Model
{
    protected $table = 'system_updates';

    protected $fillable = [
        'versi_lama', 'versi_baru', 'changelog', 'checksum', 'user_id', 'status', 'log',
        'version', 'previous_version', 'description', 'package_name',
        'backup_path', 'installed_by', 'installed_at', 'metadata',
    ];

    protected $casts = [
        'metadata' => 'array',
        'installed_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
