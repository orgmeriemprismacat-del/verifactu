<?php
declare(strict_types=1);

/** Only the local, originally published portrait directory and public slugs. */
final class PublicPeoplePresentation
{
    public static function profilePath(string $url): ?string
    {
        $url = trim($url);
        return preg_match('~^/(?:docents|autors)/[a-z0-9][a-z0-9-]{1,99}/?$~D', $url) === 1
            ? rtrim($url, '/') : null;
    }

    public static function imagePath(string $url, string $version = ''): ?string
    {
        $url = trim($url);
        $url = preg_replace('~^https?://(?:(?:www|web-dev|web-pre)\.)?prisma\.cat(?=/)~i', '', $url) ?? '';
        if (str_starts_with($url, 'img/docents/')) $url = '/' . $url;
        if (str_contains($url, '..') || preg_match('~^/img/docents/(?:[A-Za-z0-9_-]+/)*[A-Za-z0-9_.-]+\.(?:png|jpe?g|webp|gif|avif)$~iD', $url) !== 1) return null;
        return $url . (preg_match('~^[0-9]+(?:\.[0-9]+)*$~D', $version) === 1 ? '?ver=' . $version : '');
    }
}
