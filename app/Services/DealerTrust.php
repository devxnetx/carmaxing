<?php

namespace App\Services;

use App\Enums\ListingStatus;
use App\Models\Company;
use App\Models\Conversation;
use App\Models\Listing;
use Illuminate\Support\Carbon;

class DealerTrust
{
    /** @var array<int, array{reply_rate: int, sold_count: int}|null> */
    private array $memo = [];

    /** @return array{reply_rate: int, sold_count: int}|null */
    public function forCompany(?Company $company): ?array
    {
        if (! $company?->user_id) {
            return null;
        }

        if (array_key_exists($company->id, $this->memo)) {
            return $this->memo[$company->id];
        }

        return $this->memo[$company->id] = $this->calculate($company);
    }

    /** @return array{reply_rate: int, sold_count: int}|null */
    private function calculate(Company $company): ?array
    {
        $conversations = Conversation::query()
            ->where('seller_id', $company->user_id)
            ->whereHas('messages', fn ($query) => $query->where('user_id', '!=', $company->user_id))
            ->latest('id')
            ->limit(30)
            ->with(['messages' => fn ($query) => $query->orderBy('id')])
            ->get();

        if ($conversations->count() < 5) {
            return null;
        }

        $replied = $conversations->filter(function (Conversation $conversation) use ($company) {
            $buyer = $conversation->messages->first(fn ($message) => (int) $message->user_id !== (int) $company->user_id);

            if (! $buyer?->created_at) {
                return false;
            }

            $seller = $conversation->messages->first(function ($message) use ($company, $buyer) {
                return (int) $message->user_id === (int) $company->user_id
                    && $message->created_at
                    && $message->created_at->greaterThanOrEqualTo($buyer->created_at);
            });

            return $seller?->created_at
                && $seller->created_at->getTimestamp() <= $this->deadline($buyer->created_at);
        })->count();

        return [
            'reply_rate' => (int) round($replied / $conversations->count() * 100),
            'sold_count' => Listing::query()
                ->where('company_id', $company->id)
                ->where('status', ListingStatus::Sold)
                ->where('for_parts', false)
                ->where('archived_at', '>=', now()->subYear())
                ->count(),
        ];
    }

    private function deadline(Carbon $from): int
    {
        $end = $from->copy()->timezone('Europe/Sofia')->addHours(24);

        while ($end->isWeekend()) {
            $end->addDay();
        }

        return $end->getTimestamp();
    }
}
