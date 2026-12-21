<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\Activity\ActivityEvents;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;
use App\Rules\StrongPassword;

class AuthController extends Controller
{
    public function login(Request $request, ActivityEvents $activity): JsonResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
        ]);

        $user = User::where('email', $credentials['email'])->first();

        if (! $user || ! Hash::check($credentials['password'], $user->password)) {
            // Alasan hanya masuk ke log untuk Admin; pengguna tetap menerima pesan yang sama untuk kedua kasus
            $activity->loginFailed($credentials['email'], $user ? 'kata sandi salah' : 'email tidak terdaftar');

            throw ValidationException::withMessages([
                'email' => ['Email atau kata sandi salah.'],
            ]);
        }

        if (! $user->is_active) {
            $activity->loginFailed($credentials['email'], 'akun dinonaktifkan');

            return response()->json([
                'message' => 'Akun ini dinonaktifkan. Hubungi admin organisasi.',
            ], 403);
        }

        $user->load('committeeMemberships.event:event_id,name');
        $activity->loginSucceeded($user);

        return response()->json([
            'data' => [
                'token' => $user->createToken('web')->plainTextToken,
                'token_type' => 'Bearer',
                'user' => (new UserResource($user))->resolve(),
            ],
        ]);
    }

    public function logout(Request $request, ActivityEvents $activity): JsonResponse
    {
        $user = $request->user();
        $token = $user->currentAccessToken();

        $activity->loggedOut($user);

        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        }

        return response()->json(['message' => 'Berhasil keluar.']);
    }

    public function me(Request $request): UserResource
    {
        return new UserResource($request->user()->load('committeeMemberships.event:event_id,name'));
    }

    public function updatePassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'current_password:sanctum'],
            'password' => ['required', 'string', new StrongPassword, 'confirmed'],
        ]);

        $user = $request->user();
        $user->update(['password' => $data['password']]);

        // Keluarkan perangkat lain, pertahankan sesi yang sedang dipakai
        $current = $user->currentAccessToken();
        $user->tokens()
            ->when($current instanceof PersonalAccessToken, fn ($query) => $query->where('id', '!=', $current->id))
            ->delete();

        return response()->json(['message' => 'Kata sandi berhasil diubah.']);
    }
}