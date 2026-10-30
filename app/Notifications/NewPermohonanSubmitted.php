<?php

namespace App\Notifications;

use App\Models\Peminjaman;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class NewPermohonanSubmitted extends Notification
{
    use Queueable;

    public function __construct(
        public Peminjaman $peminjaman,
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'new_permohonan',
            'peminjaman_id' => $this->peminjaman->id,
            'nomor_transaksi' => $this->peminjaman->nomor_transaksi,
            'title' => 'Permohonan Baru',
            'message' => "Permohonan {$this->peminjaman->nomor_transaksi} menunggu review.",
            'url' => route('permohonan.admin.review', $this->peminjaman->id),
        ];
    }
}
