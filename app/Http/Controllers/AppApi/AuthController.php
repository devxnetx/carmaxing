<?php

namespace App\Http\Controllers\AppApi;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AppLoginCode;
use App\Support\AppApi\ListingPayload;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = User::query()->where('email', $credentials['email'])->first();

        if (! $user || ! is_string($user->password) || $user->password === '' || ! Hash::check($credentials['password'], $user->password)) {
            throw ValidationException::withMessages([
                'email' => __('messages.login_failed'),
            ]);
        }

        $token = $user->createToken('app')->plainTextToken;

        return response()->json([
            'token' => $token,
            'token_type' => 'Bearer',
            'user' => ListingPayload::user($user),
        ]);
    }

    public function google(Request $request, AppLoginCode $codes): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'min:32', 'max:200'],
        ]);

        $userId = $codes->pullUserId($data['code']);
        $user = $userId ? User::query()->find($userId) : null;

        if (! $user) {
            throw ValidationException::withMessages([
                'code' => __('messages.login_failed'),
            ]);
        }

        return response()->json([
            'token' => $user->createToken('app')->plainTextToken,
            'token_type' => 'Bearer',
            'user' => ListingPayload::user($user),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()?->currentAccessToken()?->delete();

        return response()->json(['message' => 'Logged out.']);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json([
            'data' => ListingPayload::user($request->user()),
        ]);
    }
}
