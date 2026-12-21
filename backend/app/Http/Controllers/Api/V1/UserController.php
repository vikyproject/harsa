<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreUserRequest;
use App\Http\Requests\UpdateUserRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\ValidationException;

class UserController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $perPage = max(1, min($request->integer('per_page', 10), 100));

        $users = User::query()
            // Jumlah event yang diikuti (event yang sudah dihapus tidak dihitung)
            ->withCount(['committeeMemberships' => fn ($query) => $query->whereHas('event')])
            ->when($request->filled('q'), function ($query) use ($request) {
                $term = '%'.$request->input('q').'%';
                $query->where(fn ($w) => $w->where('name', 'like', $term)->orWhere('email', 'like', $term));
            })
            ->when($request->filled('role'), fn ($query) => $query->where('role', $request->input('role')))
            ->when($request->filled('status'), fn ($query) => $query->where('is_active', $request->input('status') === 'aktif'))
            ->orderBy('name')
            ->paginate($perPage);

        return UserResource::collection($users);
    }

    public function store(StoreUserRequest $request): JsonResponse
    {
        $user = User::create($request->validated());

        return (new UserResource($user))->response()->setStatusCode(201);
    }

    public function show(User $user): UserResource
    {
        return new UserResource($user);
    }

    public function update(UpdateUserRequest $request, User $user): UserResource
    {
        $data = $request->validated();
        $isSelf = $request->user()->is($user);

        // Cegah admin mengunci dirinya sendiri
        if ($isSelf && array_key_exists('role', $data) && $data['role'] !== $user->role) {
            throw ValidationException::withMessages(['role' => ['Kamu tidak dapat mengubah peran akunmu sendiri.']]);
        }
        if ($isSelf && array_key_exists('is_active', $data) && ! $data['is_active']) {
            throw ValidationException::withMessages(['is_active' => ['Kamu tidak dapat menonaktifkan akunmu sendiri.']]);
        }

        // Kata sandi kosong berarti tidak diubah
        if (empty($data['password'])) {
            unset($data['password']);
        }

        $user->update($data);

        // Akun yang dinonaktifkan atau diatur ulang sandinya harus masuk kembali
        if (array_key_exists('password', $data) || (array_key_exists('is_active', $data) && ! $data['is_active'])) {
            $user->tokens()->delete();
        }

        return new UserResource($user->refresh());
    }

    public function updateStatus(Request $request, User $user): UserResource
    {
        $data = $request->validate(['is_active' => ['required', 'boolean']]);

        if ($request->user()->is($user) && ! $data['is_active']) {
            throw ValidationException::withMessages(['is_active' => ['Kamu tidak dapat menonaktifkan akunmu sendiri.']]);
        }

        $user->update(['is_active' => $data['is_active']]);

        if (! $user->is_active) {
            $user->tokens()->delete();
        }

        return new UserResource($user->refresh());
    }

    /** Daftar ringkas untuk memilih anggota panitia atau penanggung jawab. */
    public function options(Request $request): JsonResponse
    {
        abort_unless(
            $request->user()->canManageAnywhere(),
            403,
            'Hanya Admin, ketua, atau koordinator yang dapat melihat daftar pengguna.'
        );

        $users = User::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['user_id', 'name', 'email']);

        return response()->json(['data' => $users]);
    }
}