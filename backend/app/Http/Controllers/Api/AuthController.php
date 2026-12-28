<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Presenters\Present;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'device' => ['nullable', 'string', 'max:100'],
        ]);

        // Emails match whatever the capital letters or spaces.
        $user = User::whereRaw('lower(email) = ?', [strtolower(trim($data['email']))])->first();

        if (! $user || ! Hash::check($data['password'], $user->password) || $user->status !== 'active') {
            throw ValidationException::withMessages(['email' => 'Email or password is wrong.']);
        }

        $user->update(['presence' => 'online']);

        return response()->json([
            'token' => $user->createToken($data['device'] ?? 'dashboard')->plainTextToken,
            'user' => Present::rep($user),
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json(Present::rep($request->user()));
    }

    public function presence(Request $request): JsonResponse
    {
        $data = $request->validate(['presence' => ['required', 'in:online,away,offline']]);
        $request->user()->update($data);

        return response()->json(Present::rep($request->user()));
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->update(['presence' => 'offline']);
        $request->user()->currentAccessToken()->delete();

        return response()->json(['ok' => true]);
    }
}
