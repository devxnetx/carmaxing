<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class AppLoginCode
{
    public function issue(User $user): string
    {
        $code = Str::random(64);

        Cache::put($this->key($code), $user->id, now()->addMinutes(2));

        return $code;
    }

    public function pullUserId(string $code): ?int
    {
        $id = Cache::pull($this->key($code));

        return is_numeric($id) ? (int) $id : null;
    }

    private function key(string $code): string
    {
        return 'app-login:'.hash('sha256', $code);
    }
}
