<?php

namespace App\Enums;

enum SearchScope: string
{
    case Listings = 'listings';
    case Imports = 'imports';
    case Auctions = 'auctions';
    case Parts = 'parts';

    public function resultsRouteName(): string
    {
        return match ($this) {
            self::Listings => 'search',
            self::Imports => 'search.imports',
            self::Auctions => 'search.auctions',
            self::Parts => 'search.parts',
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Listings => __('messages.search_scope_listings'),
            self::Imports => __('messages.search_scope_imports'),
            self::Auctions => __('messages.search_scope_auctions'),
            self::Parts => __('messages.search_scope_parts'),
        };
    }

    public static function fromRequest(mixed $value): self
    {
        return match ($value) {
            // 'imports' => self::Imports,
            'auctions' => self::Auctions,
            'parts' => self::Parts,
            default => self::Listings,
        };
    }

    /** @return list<self> */
    public static function casesOrdered(): array
    {
        return [
            self::Listings,
            // self::Imports,
            self::Auctions,
            self::Parts,
        ];
    }
}
