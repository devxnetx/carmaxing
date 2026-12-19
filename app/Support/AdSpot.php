<?php

namespace App\Support;

enum AdSpot: string
{
    case HomeAboveSearch = 'home_above_search';
    case HomeBelowSearch = 'home_below_search';
    case BetweenListingCards = 'between_listing_cards';

    public function label(): string
    {
        return __('ads.spot_'.$this->value);
    }

    public function desktopWidth(): int
    {
        return match ($this) {
            self::HomeAboveSearch => 970,
            self::HomeBelowSearch, self::BetweenListingCards => 728,
        };
    }

    public function desktopHeight(): int
    {
        return match ($this) {
            self::HomeAboveSearch => 250,
            self::HomeBelowSearch, self::BetweenListingCards => 90,
        };
    }

    public function mobileWidth(): int
    {
        return 300;
    }

    public function mobileHeight(): int
    {
        return 250;
    }

    public function desktopSizeLabel(): string
    {
        return $this->desktopWidth().'×'.$this->desktopHeight();
    }

    public function mobileSizeLabel(): string
    {
        return $this->mobileWidth().'×'.$this->mobileHeight();
    }

    /** @return array<int, self> */
    public static function options(): array
    {
        return self::cases();
    }
}
