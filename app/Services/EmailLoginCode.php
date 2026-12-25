<?php

namespace App\Services;

use App\Mail\LoginCodeMail;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;

class EmailLoginCode
{
    public function send(string $email): void
    {
        $email = $this->normalize($email);
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $expires = now()->addMinutes(10);

        Cache::put($this->key($email), [
            'hash' => hash('sha256', $code),
            'attempts' => 0,
            'expires' => $expires->getTimestamp(),
        ], $expires);

        Mail::to($email)->send($this->mail($code));
    }

    public function verify(string $email, string $code): bool
    {
        $email = $this->normalize($email);
        $key = $this->key($email);
        $payload = Cache::get($key);

        if (! is_array($payload) || ! isset($payload['hash'], $payload['expires'])) {
            return false;
        }

        $attempts = (int) ($payload['attempts'] ?? 0);

        if ($attempts >= 5) {
            Cache::forget($key);

            return false;
        }

        $digits = preg_replace('/\D+/', '', $code) ?? '';
        $matches = hash_equals((string) $payload['hash'], hash('sha256', $digits));

        if (! $matches) {
            $payload['attempts'] = $attempts + 1;
            Cache::put($key, $payload, now()->createFromTimestamp((int) $payload['expires']));

            return false;
        }

        Cache::forget($key);

        return true;
    }

    protected function mail(string $code): Mailable
    {
        return new LoginCodeMail($code);
    }

    private function normalize(string $email): string
    {
        return strtolower(trim($email));
    }

    protected function key(string $email): string
    {
        return 'email-login:'.hash('sha256', $email);
    }
}
