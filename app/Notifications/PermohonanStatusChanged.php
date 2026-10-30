<?php

namespace App\Notifications;

use App\Models\Peminjaman;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class PermohonanStatusChanged extends Notification
{
    use Queueable;

    public function __construct(
        public Peminjaman $peminjaman,
        public string $title,
        public string $message,
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'permohonan_status',
            'peminjaman_id' => $this->peminjaman->id,
            'nomor_transaksi' => $this->peminjaman->nomor_transaksi,
            'status' => $this->peminjaman->status,
            'title' => $this->title,
            'message' => $this->message,
            'url' => route('permohonan.show', $this->peminjaman->id),
        ];
    }
}
