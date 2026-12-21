<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\GameMatchResource;
use App\Models\Event;
use App\Models\GameMatch;
use App\Models\Tournament;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class MatchController extends Controller
{
    /** Memulai pertandingan (status berlangsung) atau mengembalikannya ke menunggu. */
    public function status(Request $request, GameMatch $match): GameMatchResource
    {
        $event = $this->eventOf($match);
        Gate::authorize('manageTournament', $event);

        $data = $request->validate([
            'status' => ['required', Rule::in([GameMatch::STATUS_MENUNGGU, GameMatch::STATUS_BERLANGSUNG])],
        ], [
            'status.required' => 'Status wajib diisi.',
            'status.in' => 'Status harus menunggu atau berlangsung. Untuk menyelesaikan pertandingan, isi skornya.',
        ]);

        if ($match->is_bye) {
            $this->fail('status', 'Pertandingan bye tidak bisa dimulai.');
        }
        if ($match->status === GameMatch::STATUS_SELESAI) {
            $this->fail('status', 'Pertandingan sudah selesai. Ubah hasilnya lewat input skor.');
        }
        if ($data['status'] === GameMatch::STATUS_BERLANGSUNG && ! $this->isReady($match)) {
            $this->fail('status', 'Kedua tim belum lengkap, pertandingan belum bisa dimulai.');
        }

        $match->update(['status' => $data['status']]);

        return $this->respond($match);
    }

    /** Mengisi atau mengoreksi hasil. Pemenang otomatis maju ke pertandingan berikutnya. */
    public function result(Request $request, GameMatch $match): GameMatchResource
    {
        $event = $this->eventOf($match);
        Gate::authorize('manageTournament', $event);

        $data = $request->validate([
            'score_a' => ['required', 'integer', 'min:0', 'max:999'],
            'score_b' => ['required', 'integer', 'min:0', 'max:999'],
        ], [
            'score_a.required' => 'Skor tim pertama wajib diisi.',
            'score_a.integer' => 'Skor harus berupa angka.',
            'score_a.min' => 'Skor tidak boleh negatif.',
            'score_a.max' => 'Skor maksimal 999.',
            'score_b.required' => 'Skor tim kedua wajib diisi.',
            'score_b.integer' => 'Skor harus berupa angka.',
            'score_b.min' => 'Skor tidak boleh negatif.',
            'score_b.max' => 'Skor maksimal 999.',
        ]);

        if ($match->is_bye) {
            $this->fail('score_a', 'Pertandingan bye tidak punya hasil.');
        }
        if (! $this->isReady($match)) {
            $this->fail('score_a', 'Kedua tim belum lengkap, hasil belum bisa diisi.');
        }
        if ($data['score_a'] === $data['score_b']) {
            $this->fail('score_b', 'Skor tidak boleh seri. Turnamen gugur membutuhkan satu pemenang.');
        }

        $winnerId = $data['score_a'] > $data['score_b'] ? $match->team_a_id : $match->team_b_id;
        $next = $match->next_match_id ? GameMatch::find($match->next_match_id) : null;

        // Mengganti pemenang hanya boleh selama pertandingan berikutnya belum dimulai
        $winnerChanged = $match->winner_id !== null && (int) $match->winner_id !== (int) $winnerId;
        if ($winnerChanged && $next && $next->status !== GameMatch::STATUS_MENUNGGU) {
            $this->fail('score_a', 'Pemenang tidak bisa diganti karena pertandingan berikutnya sudah dimulai.');
        }

        DB::transaction(function () use ($match, $data, $winnerId, $next) {
            $match->update([
                'score_a' => $data['score_a'],
                'score_b' => $data['score_b'],
                'winner_id' => $winnerId,
                'status' => GameMatch::STATUS_SELESAI,
            ]);

            if ($next) {
                $next->update([$match->next_slot === GameMatch::SLOT_A ? 'team_a_id' : 'team_b_id' => $winnerId]);
            } else {
                // Final selesai: turnamen selesai
                $match->tournament->update(['status' => Tournament::STATUS_SELESAI]);
            }
        });

        return $this->respond($match);
    }

    /** Mengatur jadwal (waktu setempat). Kirim null untuk mengosongkan. */
    public function schedule(Request $request, GameMatch $match): GameMatchResource
    {
        $event = $this->eventOf($match);
        Gate::authorize('manageTournament', $event);

        $data = $request->validate([
            'scheduled_at' => ['present', 'nullable', 'date_format:Y-m-d\TH:i'],
        ], [
            'scheduled_at.present' => 'Jadwal wajib dikirim (boleh kosong).',
            'scheduled_at.date_format' => 'Format jadwal harus YYYY-MM-DDTHH:MM, misalnya 2026-10-18T14:30.',
        ]);

        if ($match->is_bye) {
            $this->fail('scheduled_at', 'Pertandingan bye tidak perlu dijadwalkan.');
        }

        $match->update(['scheduled_at' => $data['scheduled_at']]);

        return $this->respond($match);
    }

    private function eventOf(GameMatch $match): Event
    {
        $event = $match->tournament->event;
        abort_if(! $event, 404); // event-nya sudah dihapus

        return $event;
    }

    private function isReady(GameMatch $match): bool
    {
        return $match->team_a_id !== null && $match->team_b_id !== null && ! $match->is_bye;
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => [$message]]);
    }

    private function respond(GameMatch $match): GameMatchResource
    {
        return new GameMatchResource(
            $match->refresh()->load(['teamA:team_id,name,seed', 'teamB:team_id,name,seed', 'winner:team_id,name,seed'])
        );
    }
}