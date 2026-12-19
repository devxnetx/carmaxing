<?php

namespace App\Support;

enum AdSpot: string
{
    case HomeAboveSearch = 'home_above_search';
    case HomeBelowSearch = 'home_below_search';
    case BetweenListingCards = 'between_listing_cards';
    case ListingSidebar = 'listing_sidebar';
    case RailLeft = 'rail_left';
    case RailRight = 'rail_right';

    public function label(): string
    {
        return __('ads.spot_'.$this->value);
    }

    public function desktopWidth(): int
    {
        return match ($this) {
            self::HomeAboveSearch => 970,
            self::HomeBelowSearch, self::BetweenListingCards => 728,
            self::ListingSidebar => 300,
            self::RailLeft, self::RailRight => 160,
        };
    }

    public function desktopHeight(): int
    {
        return match ($this) {
            self::HomeAboveSearch, self::ListingSidebar => 250,
            self::HomeBelowSearch, self::BetweenListingCards => 90,
            self::RailLeft, self::RailRight => 600,
        };
    }

    public function hasMobile(): bool
    {
        return ! $this->isRail() && $this !== self::ListingSidebar;
    }

    public function isRail(): bool
    {
        return $this === self::RailLeft || $this === self::RailRight;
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

    public function optionSizeLabel(): string
    {
        if (! $this->hasMobile()) {
            return $this->desktopSizeLabel();
        }

        return $this->desktopSizeLabel().' / '.$this->mobileSizeLabel();
    }

    /** @return array<int, self> */
    public static function options(): array
    {
        return self::cases();
    }
}
