<?php

namespace App\Support;

use App\Models\Company;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** The short answers a company keeps for its chats. The whole team uses the same ones. */
class QuickReplies
{
    public const LIMIT = 5;

    public const LENGTH = 300;

    /** @return list<string>|null Null when the person is not acting for a company. */
    public static function for(User $user): ?array
    {
        $company = ActingProfile::company($user);

        return $company ? array_values($company->quick_replies ?? []) : null;
    }

    /** @return list<string> */
    public static function save(Request $request): array
    {
        $company = ActingProfile::company($request->user());
        abort_unless($company instanceof Company, 403);

        $data = $request->validate([
            'replies' => ['present', 'array', 'max:'.self::LIMIT],
            'replies.*' => ['nullable', 'string', 'max:'.self::LENGTH],
        ], [
            'replies.max' => __('messages.quick_replies_limit', ['count' => self::LIMIT]),
            'replies.*.max' => __('messages.quick_replies_length', ['count' => self::LENGTH]),
        ]);

        $replies = collect($data['replies'])
            ->map(fn (?string $reply) => Str::squish((string) $reply))
            ->filter()
            ->unique()
            ->values()
            ->all();

        $company->update(['quick_replies' => $replies]);

        return $replies;
    }
}
