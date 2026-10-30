<?php

namespace App\Services;

use App\Models\Denda;
use App\Models\Peminjaman;
use App\Models\User;
use App\Notifications\LoanReminderNotification;
use Illuminate\Support\Carbon;

class LoanNotificationService
{
    public function syncForUser(User $user): void
    {
        $anggota = $user->anggota;

        if (! $anggota) {
            return;
        }

        $loans = Peminjaman::query()
            ->where('anggota_id', $anggota->id)
            ->with('detailPeminjaman.buku')
            ->get();

        foreach ($loans as $loan) {
            $this->syncLoanReminder($user, $loan);
        }

        $unpaidFines = Denda::query()
            ->where('anggota_id', $anggota->id)
            ->where('status_pembayaran', 'belum_lunas')
            ->get();

        if ($unpaidFines->isNotEmpty()) {
            $total = (float) $unpaidFines->sum('total_denda');
            $this->sendOnce(
                $user,
                'unpaid-fines-'.$anggota->id.'-'.Carbon::now()->format('Y-m-d'),
                'Denda Belum Lunas',
                'Anda memiliki denda sebesar Rp '.number_format($total, 0, ',', '.').' yang belum lunas.',
                route('permohonan.riwayat'),
            );
        }
    }

    private function syncLoanReminder(User $user, Peminjaman $loan): void
    {
        $activeDetails = $loan->detailPeminjaman->where('status', 'dipinjam');

        foreach ($activeDetails as $detail) {
            $title = $detail->buku?->judul ?? 'Buku';
            $dueDate = $loan->due_date;

            if (! $dueDate) {
                continue;
            }

            if ($dueDate->isBefore(Carbon::today())) {
                $this->sendOnce(
                    $user,
                    "overdue-{$detail->id}-{$dueDate->toDateString()}",
                    'Buku Terlambat',
                    "Buku {$title} sudah melewati batas pengembalian.",
                    route('permohonan.show', $loan->id),
                );
            } elseif ($dueDate->between(Carbon::today(), Carbon::today()->copy()->addDays(2))) {
                $this->sendOnce(
                    $user,
                    "due-soon-{$detail->id}-{$dueDate->toDateString()}",
                    'Jatuh Tempo Dekat',
                    "Buku {$title} harus dikembalikan pada {$dueDate->format('d/m/Y')}.",
                    route('permohonan.show', $loan->id),
                );
            }
        }

        if ($loan->status !== Peminjaman::STATUS_DRAFT) {
            $this->sendOnce(
                $user,
                "status-{$loan->id}-{$loan->status}",
                'Status Permohonan: '.$loan->status_label,
                "Permohonan {$loan->nomor_transaksi} berstatus {$loan->status_label}.",
                route('permohonan.show', $loan->id),
            );
        }
    }

    private function sendOnce(User $user, string $identifier, string $title, string $message, string $url): void
    {
        $exists = $user->notifications()
            ->get()
            ->contains(fn ($notification) => ($notification->data['identifier'] ?? null) === $identifier);

        if (! $exists) {
            $user->notify(new LoanReminderNotification($identifier, $title, $message, $url));
        }
    }
}
