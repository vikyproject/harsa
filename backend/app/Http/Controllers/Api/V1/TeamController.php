<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\ImportTeamsRequest;
use App\Http\Requests\StoreTeamRequest;
use App\Http\Requests\UpdateTeamRequest;
use App\Http\Resources\TeamResource;
use App\Models\Team;
use App\Models\Tournament;
use App\Services\TeamImport;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TeamController extends Controller
{
    public function store(StoreTeamRequest $request, Tournament $tournament): JsonResponse
    {
        $this->ensurePreparing($tournament, 'Tim hanya bisa ditambahkan sebelum bagan disusun.');

        if ($tournament->teams()->count() >= Tournament::MAX_TEAMS) {
            throw ValidationException::withMessages([
                'name' => ['Jumlah tim sudah mencapai batas '.Tournament::MAX_TEAMS.'.'],
            ]);
        }

        $team = $tournament->teams()->create($request->validated());

        return (new TeamResource($team))->response()->setStatusCode(201);
    }

    public function update(UpdateTeamRequest $request, Team $team): TeamResource
    {
        $data = $request->validated();

        // Nomor unggulan memengaruhi susunan bagan, jadi terkunci setelah bagan disusun
        if (array_key_exists('seed', $data) && $data['seed'] !== $team->seed) {
            $this->ensurePreparing($team->tournament, 'Nomor unggulan tidak bisa diubah setelah bagan disusun.', 'seed');
        }

        $team->update($data);

        return new TeamResource($team->refresh());
    }

    public function destroy(Team $team): JsonResponse
    {
        $event = $team->tournament->event;
        abort_if(! $event, 404);
        Gate::authorize('manageTournament', $event);

        $this->ensurePreparing($team->tournament, 'Tim tidak bisa dihapus setelah bagan disusun.', 'team');

        $team->delete();

        return response()->json(['message' => 'Tim dihapus.']);
    }

    /** Mengunduh template Excel untuk impor tim. */
    public function template(Tournament $tournament, TeamImport $import): StreamedResponse
    {
        $event = $tournament->event;
        abort_if(! $event, 404);
        Gate::authorize('manageTournament', $event);

        $spreadsheet = $import->template($tournament);

        return response()->streamDownload(
            fn () => (new Xlsx($spreadsheet))->save('php://output'),
            'template-import-tim.xlsx',
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
        );
    }

    /**
     * Mengimpor tim dari berkas Excel.
     * Dengan preview=1 hanya memeriksa dan menampilkan hasilnya; tanpa itu, menyimpan bila semua baris valid.
     */
    public function import(ImportTeamsRequest $request, Tournament $tournament, TeamImport $import): JsonResponse
    {
        $this->ensurePreparing($tournament, 'Tim hanya bisa ditambahkan sebelum bagan disusun.', 'file');

        $result = $import->parse($request->file('file')->getRealPath(), $tournament);

        if ($request->boolean('preview')) {
            return response()->json(['data' => $result]);
        }

        if (! $result['can_import']) {
            throw ValidationException::withMessages([
                'file' => ['Impor dibatalkan karena masih ada baris yang salah. Perbaiki berkasnya lalu coba lagi.'],
            ]);
        }

        DB::transaction(function () use ($tournament, $result) {
            foreach ($result['rows'] as $row) {
                $tournament->teams()->create([
                    'name' => $row['name'],
                    'captain_name' => $row['captain_name'],
                    'seed' => $row['seed'],
                ]);
            }
        });

        return response()->json([
            'data' => [
                'created' => count($result['rows']),
                'teams_count' => $tournament->teams()->count(),
            ],
        ], 201);
    }

    private function ensurePreparing(Tournament $tournament, string $message, string $field = 'name'): void
    {
        if ($tournament->status !== Tournament::STATUS_PERSIAPAN) {
            throw ValidationException::withMessages([$field => [$message]]);
        }
    }
}