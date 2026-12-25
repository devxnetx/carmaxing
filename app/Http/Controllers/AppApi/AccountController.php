<?php

namespace App\Http\Controllers\AppApi;

use App\Http\Controllers\Controller;
use App\Services\AccountDeletion;
use App\Support\AppApi\PublicUrl;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;

class AccountController extends Controller
{
    public function __construct(private AccountDeletion $deletion) {}

    public function summary(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->deletion->summary($request->user())]);
    }

    public function sendCode(Request $request): JsonResponse
    {
        $this->deletion->sendCode($request->user());

        return response()->json(['message' => 'sent']);
    }

    public function destroy(Request $request): JsonResponse
    {
        $this->deletion->confirm($request->user(), $request->only(['password', 'code']));

        return response()->json(['message' => __('messages.account_deleted')]);
    }

    public function dataLink(Request $request): JsonResponse
    {
        $path = URL::temporarySignedRoute('app.account.data', now()->addMinutes(10), ['user' => $request->user()->id], absolute: false);

        return response()->json(['url' => PublicUrl::page($path)]);
    }
}
