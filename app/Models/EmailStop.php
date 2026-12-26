<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** An address that must never get offers, news or invitations again, with or without an account. */
class EmailStop extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['email_hash', 'source'];

    public static function has(string $email): bool
    {
        return self::query()->where('email_hash', self::hash($email))->exists();
    }

    public static function add(string $email, string $source): void
    {
        self::query()->firstOrCreate(['email_hash' => self::hash($email)], ['source' => $source]);
    }

    public static function lift(string $email): void
    {
        self::query()->where('email_hash', self::hash($email))->delete();
    }

    private static function hash(string $email): string
    {
        return hash('sha256', mb_strtolower(trim($email)));
    }
}
