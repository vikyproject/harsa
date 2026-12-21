<?php

namespace App\Policies;

use App\Models\CommitteeMember;
use App\Models\Event;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class EventPolicy
{
    /** Semua pengguna login boleh membuka daftar; isinya disaring di controller. */
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Event $event): Response
    {
        return $user->isAdmin() || $this->hasPosition($user, $event)
            ? Response::allow()
            : Response::deny('Kamu bukan panitia event ini.');
    }

    public function create(User $user): Response
    {
        return $user->isAdmin()
            ? Response::allow()
            : Response::deny('Hanya Admin yang dapat membuat event.');
    }

    /** Dipakai juga untuk ubah status, mengelola panitia, kesepakatan sponsor, dan risiko. */
    public function update(User $user, Event $event): Response
    {
        return $user->isAdmin() || $this->hasPosition($user, $event, CommitteeMember::MANAGER_POSITIONS)
            ? Response::allow()
            : Response::deny('Hanya Admin, ketua, atau koordinator event ini yang dapat melakukannya.');
    }

    public function delete(User $user, Event $event): Response
    {
        return $user->isAdmin()
            ? Response::allow()
            : Response::deny('Hanya Admin yang dapat menghapus event.');
    }

    /** Mengatur anggaran dan mencatat transaksi: Admin dan bendahara event ini. */
    public function manageFinance(User $user, Event $event): Response
    {
        return $user->isAdmin() || $this->hasPosition($user, $event, [CommitteeMember::POSITION_BENDAHARA])
            ? Response::allow()
            : Response::deny('Hanya Admin atau bendahara event ini yang dapat mengelola keuangan.');
    }

    /** Menyetujui atau menolak transaksi: Admin dan ketua atau koordinator event ini. */
    public function approveTransactions(User $user, Event $event): Response
    {
        return $user->isAdmin() || $this->hasPosition($user, $event, CommitteeMember::MANAGER_POSITIONS)
            ? Response::allow()
            : Response::deny('Hanya Admin, ketua, atau koordinator event ini yang dapat menyetujui transaksi.');
    }

    /** Riwayat perubahan transaksi: Admin, ketua, koordinator, dan bendahara event ini. */
    public function viewTransactionLogs(User $user, Event $event): Response
    {
        $positions = [...CommitteeMember::MANAGER_POSITIONS, CommitteeMember::POSITION_BENDAHARA];

        return $user->isAdmin() || $this->hasPosition($user, $event, $positions)
            ? Response::allow()
            : Response::deny('Riwayat transaksi hanya untuk Admin, ketua, koordinator, dan bendahara event ini.');
    }

    /** Mengelola turnamen, tim, dan bagan: Admin, ketua, koordinator, dan sekretaris event ini. */
    public function manageTournament(User $user, Event $event): Response
    {
        $positions = [...CommitteeMember::MANAGER_POSITIONS, CommitteeMember::POSITION_SEKRETARIS];

        return $user->isAdmin() || $this->hasPosition($user, $event, $positions)
            ? Response::allow()
            : Response::deny('Hanya Admin, ketua, koordinator, atau sekretaris event ini yang dapat mengelola turnamen.');
    }

    /** Apakah pengguna panitia event ini (dengan salah satu jabatan bila $positions diisi). */
    private function hasPosition(User $user, Event $event, ?array $positions = null): bool
    {
        return $event->committeeMembers()
            ->where('user_id', $user->user_id)
            ->when($positions, fn ($query) => $query->whereIn('position', $positions))
            ->exists();
    }
}