<?php

namespace App\Policies;

use App\Models\Document;
use App\Models\Event;
use App\Models\User;
use App\Services\DocumentAccess;
use Illuminate\Auth\Access\Response;

class DocumentPolicy
{
    public function __construct(private DocumentAccess $access) {}

    /** Semua pengguna login boleh membuka daftar; isinya disaring menurut tingkat akses. */
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Document $document): Response
    {
        return $this->access->canView($user, $document)
            ? Response::allow()
            : Response::deny('Kamu tidak punya akses ke dokumen ini.');
    }

    /** $event kosong berarti dokumen organisasi. */
    public function create(User $user, ?Event $event = null): Response
    {
        return $this->access->canCreate($user, $event)
            ? Response::allow()
            : Response::deny($event
                ? 'Hanya Admin atau sekretaris event ini yang dapat menambah dokumen.'
                : 'Hanya Admin atau sekretaris yang dapat menambah dokumen organisasi.');
    }

    public function update(User $user, Document $document): Response
    {
        return $this->access->canManage($user, $document)
            ? Response::allow()
            : Response::deny('Hanya Admin atau sekretaris yang dapat mengelola dokumen ini.');
    }

    public function delete(User $user, Document $document): Response
    {
        return $this->update($user, $document);
    }
}