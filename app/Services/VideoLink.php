<?php

namespace App\Services;

class VideoLink
{
    public static function normalize(?string $url): ?string
    {
        $url = trim((string) $url);

        if ($url === '' || strlen($url) > 255) {
            return null;
        }

        if (self::youtubeId($url) === null && self::vimeoId($url) === null) {
            return null;
        }

        return $url;
    }

    public static function embed(?string $url): ?string
    {
        $youtube = self::youtubeId($url);

        if ($youtube !== null) {
            return 'https://www.youtube-nocookie.com/embed/'.$youtube;
        }

        $vimeo = self::vimeoId($url);

        if ($vimeo !== null) {
            return 'https://player.vimeo.com/video/'.$vimeo;
        }

        return null;
    }

    public static function cleanPageUrl(?string $url): ?string
    {
        $url = trim((string) $url);

        if ($url === '' || strlen($url) > 255 || filter_var($url, FILTER_VALIDATE_URL) === false) {
            return null;
        }

        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        $host = parse_url($url, PHP_URL_HOST);

        if (! in_array($scheme, ['http', 'https'], true) || ! is_string($host) || $host === '') {
            return null;
        }

        return $url;
    }

    public static function youtubeId(?string $url): ?string
    {
        $host = self::host($url);

        if ($host === null || ! self::isYoutubeHost($host)) {
            return null;
        }

        $parts = parse_url((string) $url);
        $path = (string) ($parts['path'] ?? '');
        parse_str((string) ($parts['query'] ?? ''), $query);

        $candidate = match (true) {
            isset($query['v']) => (string) $query['v'],
            (bool) preg_match('#/(?:embed|shorts|live)/([A-Za-z0-9_-]{11})#', $path, $matches) => $matches[1],
            $host === 'youtu.be' && (bool) preg_match('#/([A-Za-z0-9_-]{11})#', $path, $matches) => $matches[1],
            default => '',
        };

        return preg_match('/^[A-Za-z0-9_-]{11}$/', $candidate) === 1 ? $candidate : null;
    }

    public static function vimeoId(?string $url): ?string
    {
        $host = self::host($url);

        if ($host === null || ! in_array($host, ['vimeo.com', 'player.vimeo.com'], true)) {
            return null;
        }

        $path = (string) parse_url((string) $url, PHP_URL_PATH);

        if (preg_match('#/(?:video/)?(\d+)#', $path, $matches) !== 1) {
            return null;
        }

        return $matches[1];
    }

    private static function host(?string $url): ?string
    {
        if ($url === null || trim($url) === '') {
            return null;
        }

        $host = parse_url(trim($url), PHP_URL_HOST);

        if (! is_string($host) || $host === '') {
            return null;
        }

        $host = strtolower($host);

        return str_starts_with($host, 'www.') ? substr($host, 4) : $host;
    }

    private static function isYoutubeHost(string $host): bool
    {
        return in_array($host, ['youtube.com', 'm.youtube.com', 'youtu.be'], true);
    }
}
