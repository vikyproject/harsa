<?php

namespace App\Services\Activity;

use App\Models\Budget;
use App\Models\CommitteeMember;
use App\Models\Document;
use App\Models\Event;
use App\Models\GameMatch;
use App\Models\Organization;
use App\Models\Risk;
use App\Models\Sponsor;
use App\Models\Sponsorship;
use App\Models\Team;
use App\Models\Tournament;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** Mengubah perubahan data menjadi kalimat Indonesia. $diff berisi nilai mentah: [kolom => ['old' => ..., 'new' => ...]]. */
class ActivityDescriber
{
    private const POSITIONS = [
        'ketua' => 'Ketua', 'koordinator' => 'Koordinator', 'sekretaris' => 'Sekretaris',
        'bendahara' => 'Bendahara', 'anggota' => 'Anggota',
    ];

    private array $memo = [];

    /** @return array<string, mixed>|null null = tidak dicatat */
    public function describe(string $event, Model $model, array $diff): ?array
    {
        return match (true) {
            $model instanceof Event => $this->event($event, $model, $diff),
            $model instanceof CommitteeMember => $this->member($event, $model, $diff),
            $model instanceof Transaction => $this->transaction($event, $model, $diff),
            $model instanceof Budget => $this->budget($event, $model),
            $model instanceof Sponsor => $this->sponsor($event, $model, $diff),
            $model instanceof Sponsorship => $this->sponsorship($event, $model, $diff),
            $model instanceof Document => $this->document($event, $model, $diff),
            $model instanceof Risk => $this->risk($event, $model, $diff),
            $model instanceof Tournament => $this->tournament($event, $model, $diff),
            $model instanceof Team => $this->team($event, $model, $diff),
            $model instanceof GameMatch => $this->match($event, $model, $diff),
            $model instanceof User => $this->user($event, $model, $diff),
            $model instanceof Organization => $this->organization($event, $model, $diff),
            default => null,
        };
    }

    // ---------------------------------------------------------------- data per jenis

    private function event(string $e, Event $m, array $d): array
    {
        $text = match (true) {
            $e === 'updated' && isset($d['status']) => "mengubah status event {$m->name} dari {$d['status']['old']} menjadi {$d['status']['new']}",
            $e === 'updated' => "mengubah event {$m->name} (".$this->changed($d).')',
            default => $this->verb($e)." event {$m->name}",
        };

        return $this->entry($e, 'event', 'event', $m->name, $m->getKey(), $text, $m);
    }

    private function member(string $e, CommitteeMember $m, array $d): array
    {
        $user = $this->userName($m->user_id) ?? 'pengguna';
        $event = $this->eventName($m->event_id) ?? '-';

        $text = match (true) {
            $e === 'created' => "menambahkan {$user} sebagai ".$this->position($m->position)." di {$event}",
            $e === 'updated' && isset($d['position']) => "mengubah jabatan {$user} di {$event} dari ".$this->position($d['position']['old']).' menjadi '.$this->position($d['position']['new']),
            $e === 'updated' => "mengubah panitia {$user} di {$event} (".$this->changed($d).')',
            $e === 'deleted' => "mengeluarkan {$user} dari panitia {$event}",
            default => $this->verb($e)." panitia {$user} di {$event}",
        };

        return $this->entry($e, 'panitia', 'panitia', $user, $m->event_id, $text, $m);
    }

    private function transaction(string $e, Transaction $m, array $d): array
    {
        $what = ($m->type === 'pemasukan' ? 'pemasukan' : 'pengeluaran').' '.$this->rupiah($m->amount)." ({$m->category})";
        $event = $this->eventName($m->event_id) ?? '-';
        $old = $d['status']['old'] ?? null;
        $new = $d['status']['new'] ?? null;

        [$action, $text] = match (true) {
            $e === 'created' => ['created', "mencatat {$what} di {$event}"],
            $e === 'updated' && $new === 'disetujui' => ['approved', "menyetujui transaksi {$what} di {$event}"],
            $e === 'updated' && $new === 'ditolak' => ['rejected', "menolak transaksi {$what} di {$event}"],
            $e === 'updated' && $old === 'ditolak' && $new === 'menunggu' => ['updated', "mengajukan ulang transaksi {$what} di {$event}"],
            $e === 'updated' => ['updated', "mengubah transaksi {$what} di {$event} (".$this->changed($d).')'],
            $e === 'deleted' => ['deleted', "menghapus transaksi {$what} di {$event}"],
            default => [$e, $this->verb($e)." transaksi {$what} di {$event}"],
        };

        return $this->entry($action, 'keuangan', 'transaksi', $what, $m->event_id, $text, $m);
    }

    private function budget(string $e, Budget $m): array
    {
        $label = "{$m->category} (".$this->rupiah($m->planned_amount).')';
        $text = $this->verb($e)." anggaran {$label} di ".($this->eventName($m->event_id) ?? '-');

        return $this->entry($e, 'keuangan', 'anggaran', $label, $m->event_id, $text, $m);
    }

    private function sponsor(string $e, Sponsor $m, array $d): array
    {
        $text = $this->verb($e)." sponsor {$m->name}".($e === 'updated' ? ' ('.$this->changed($d).')' : '');

        return $this->entry($e, 'sponsor', 'sponsor', $m->name, null, $text, $m);
    }

    private function sponsorship(string $e, Sponsorship $m, array $d): array
    {
        $sponsor = $this->sponsorName($m->sponsor_id) ?? 'sponsor';
        $event = $this->eventName($m->event_id) ?? '-';

        $text = match (true) {
            $e === 'created' => "menambahkan kesepakatan sponsor {$sponsor} ({$m->status}) di {$event}",
            $e === 'updated' && isset($d['status']) => "memindahkan kesepakatan {$sponsor} di {$event} dari {$d['status']['old']} ke {$d['status']['new']}",
            $e === 'updated' => "mengubah kesepakatan {$sponsor} di {$event} (".$this->changed($d).')',
            default => $this->verb($e)." kesepakatan sponsor {$sponsor} di {$event}",
        };

        return $this->entry($e, 'sponsor', 'kesepakatan', $sponsor, $m->event_id, $text, $m);
    }

    private function document(string $e, Document $m, array $d): ?array
    {
        $proof = $m->category === 'Bukti transaksi';
        $category = $proof ? 'keuangan' : 'dokumen';
        $noun = $proof ? 'bukti transaksi' : 'dokumen';
        $where = $m->event_id ? ' di '.($this->eventName($m->event_id) ?? '-') : '';
        $title = $m->title;

        if ($e === 'created') {
            // Dokumen berkas dibuat dulu tanpa berkas lalu diisi; catatannya dibuat saat berkasnya masuk
            if ($m->file_path === null && blank($m->content_text)) {
                return null;
            }
            $text = blank($m->file_path) ? "menulis materi {$title}{$where}" : "mengunggah {$noun} {$title}{$where}";

            return $this->entry('created', $category, 'dokumen', $title, $m->event_id, $text, $m);
        }

        if ($e === 'updated') {
            $text = match (true) {
                array_key_exists('file_path', $d) && $d['file_path']['old'] === null => "mengunggah {$noun} {$title}{$where}",
                array_key_exists('file_path', $d) => "mengunggah versi baru {$noun} {$title}{$where}",
                isset($d['is_confidential']) && (bool) $d['is_confidential']['new'] => "menandai dokumen {$title} sebagai rahasia{$where}",
                isset($d['is_confidential']) => "melepas tanda rahasia dokumen {$title}{$where}",
                isset($d['access_level']) => "mengubah tingkat akses dokumen {$title} dari {$d['access_level']['old']} menjadi {$d['access_level']['new']}{$where}",
                default => "mengubah {$noun} {$title}{$where} (".$this->changed($d).')',
            };

            $action = array_key_exists('file_path', $d) && $d['file_path']['old'] === null ? 'created' : 'updated';

            return $this->entry($action, $category, 'dokumen', $title, $m->event_id, $text, $m);
        }

        return $this->entry($e, $category, 'dokumen', $title, $m->event_id, $this->verb($e)." {$noun} {$title}{$where}", $m);
    }

    private function risk(string $e, Risk $m, array $d): array
    {
        $event = $this->eventName($m->event_id) ?? '-';
        $score = (int) $m->likelihood * (int) $m->impact;

        $text = match (true) {
            $e === 'created' => "menambahkan risiko {$m->title} (skor {$score}) di {$event}",
            $e === 'updated' && isset($d['status']) => "mengubah status risiko {$m->title} dari {$d['status']['old']} menjadi {$d['status']['new']} di {$event}",
            $e === 'updated' => "mengubah risiko {$m->title} di {$event} (".$this->changed($d).')',
            default => $this->verb($e)." risiko {$m->title} di {$event}",
        };

        return $this->entry($e, 'risiko', 'risiko', $m->title, $m->event_id, $text, $m);
    }

    private function tournament(string $e, Tournament $m, array $d): array
    {
        $event = $this->eventName($m->event_id) ?? '-';

        $text = match (true) {
            $e === 'updated' && isset($d['status']) => "mengubah status turnamen {$m->name} dari {$d['status']['old']} menjadi {$d['status']['new']} di {$event}",
            $e === 'updated' => "mengubah turnamen {$m->name} di {$event} (".$this->changed($d).')',
            default => $this->verb($e)." turnamen {$m->name} di {$event}",
        };

        return $this->entry($e, 'turnamen', 'turnamen', $m->name, $m->event_id, $text, $m);
    }

    private function team(string $e, Team $m, array $d): array
    {
        $tournament = $this->tournament_info($m->tournament_id);
        $text = $this->verb($e)." tim {$m->name} di turnamen ".($tournament['name'] ?? '-').($e === 'updated' ? ' ('.$this->changed($d).')' : '');

        return $this->entry($e, 'turnamen', 'tim', $m->name, $tournament['event_id'] ?? null, $text, $m);
    }

    /** Hanya perubahan pertandingan yang dicatat; penyusunan dan pengisian slot bagan tidak. */
    private function match(string $e, GameMatch $m, array $d): ?array
    {
        if ($e !== 'updated' || ! array_diff(array_keys($d), ['team_a_id', 'team_b_id'])) {
            return null;
        }

        $tournament = $this->tournament_info($m->tournament_id);
        $a = $this->teamName($m->team_a_id) ?? 'TBD';
        $b = $this->teamName($m->team_b_id) ?? 'TBD';
        $vs = "{$a} vs {$b}";
        $where = ' ('.($tournament['name'] ?? '-').')';

        $text = match (true) {
            ($d['status']['new'] ?? null) === 'berlangsung' => "memulai pertandingan {$vs}{$where}",
            isset($d['score_a']) || isset($d['score_b']) => (($d['status']['old'] ?? null) === 'selesai' ? 'mengoreksi' : 'mengisi').' hasil pertandingan '."{$a} {$m->score_a} - {$m->score_b} {$b}{$where}",
            isset($d['scheduled_at']) => "mengatur jadwal pertandingan {$vs}{$where}",
            isset($d['status']) => "mengubah status pertandingan {$vs} dari {$d['status']['old']} menjadi {$d['status']['new']}{$where}",
            default => "mengubah pertandingan {$vs}{$where} (".$this->changed($d).')',
        };

        return $this->entry('updated', 'turnamen', 'pertandingan', $vs, $tournament['event_id'] ?? null, $text, $m);
    }

    private function user(string $e, User $m, array $d): array
    {
        $text = match (true) {
            $e === 'created' => "membuat akun {$m->name} ({$m->role})",
            $e === 'updated' && isset($d['password']) => "mengubah kata sandi akun {$m->name}",
            $e === 'updated' && isset($d['role']) => "mengubah peran akun {$m->name} dari {$d['role']['old']} menjadi {$d['role']['new']}",
            $e === 'updated' && isset($d['is_active']) => ((bool) $d['is_active']['new'] ? 'mengaktifkan' : 'menonaktifkan')." akun {$m->name}",
            $e === 'updated' => "mengubah akun {$m->name} (".$this->changed($d).')',
            default => $this->verb($e)." akun {$m->name}",
        };

        return $this->entry($e, 'akun', 'akun', $m->name, null, $text, $m);
    }

    private function organization(string $e, Organization $m, array $d): array
    {
        $text = $e === 'updated' ? 'mengubah profil organisasi ('.$this->changed($d).')' : $this->verb($e).' profil organisasi';

        return $this->entry($e, 'organisasi', 'organisasi', $m->name ?? null, null, $text, $m);
    }

    // ---------------------------------------------------------------- pembantu

    private function entry(string $action, string $category, string $type, ?string $label, ?int $eventId, string $description, Model $subject): array
    {
        return [
            'action' => $action,
            'category' => $category,
            'subject_type' => $type,
            'subject_id' => $subject->getKey(),
            'subject_label' => $label,
            'event_id' => $eventId,
            'event_name' => $eventId ? $this->eventName($eventId) : null,
            'description' => $description,
        ];
    }

    private function verb(string $event): string
    {
        return ['created' => 'menambahkan', 'updated' => 'mengubah', 'deleted' => 'menghapus', 'restored' => 'memulihkan'][$event] ?? $event;
    }

    private function changed(array $diff): string
    {
        return implode(', ', array_map(fn ($key) => mb_strtolower($this->label($key)), array_keys($diff)));
    }

    public function label(string $key): string
    {
        return config("activity.labels.{$key}", str_replace('_', ' ', $key));
    }

    private function position(?string $value): string
    {
        return self::POSITIONS[$value] ?? (string) $value;
    }

    private function rupiah(mixed $value): string
    {
        return 'Rp '.number_format((float) $value, 0, ',', '.');
    }

    private function eventName(?int $id): ?string
    {
        return $id ? $this->memo("event:{$id}", fn () => Event::withTrashed()->whereKey($id)->value('name')) : null;
    }

    private function userName(?int $id): ?string
    {
        return $id ? $this->memo("user:{$id}", fn () => User::query()->whereKey($id)->value('name')) : null;
    }

    private function sponsorName(?int $id): ?string
    {
        return $id ? $this->memo("sponsor:{$id}", fn () => Sponsor::query()->whereKey($id)->value('name')) : null;
    }

    private function teamName(?int $id): ?string
    {
        return $id ? $this->memo("team:{$id}", fn () => Team::query()->whereKey($id)->value('name')) : null;
    }

    /** @return array{name: ?string, event_id: ?int} */
    private function tournament_info(?int $id): array
    {
        if (! $id) {
            return ['name' => null, 'event_id' => null];
        }

        return $this->memo("tournament:{$id}", function () use ($id) {
            $row = Tournament::query()->whereKey($id)->first(['name', 'event_id']);

            return ['name' => $row?->name, 'event_id' => $row?->event_id];
        });
    }

    /** Hasil pencarian disimpan selama satu permintaan, supaya satu nama tidak dicari berulang. */
    private function memo(string $key, callable $resolve): mixed
    {
        return $this->memo[$key] ??= $resolve();
    }
}