<?php
namespace Prisma\Sif\Tests\Support;

/** Source contracts complement, and never replace, the HTTP/MySQL suites. */
final class UsocCanonicalSource
{
    public static function read(string $relative): string
    {
        $source = file_get_contents(dirname(__DIR__,3) . '/' . $relative);
        if (!is_string($source)) throw new \RuntimeException('Missing canonical contract source: '.$relative);
        return $source;
    }
    public static function contains(string $relative,array $markers): string
    {
        $source=self::read($relative);
        foreach ($markers as $marker) Assert::stringContainsString($marker,$source);
        return $source;
    }
    public static function ordered(string $source,array $markers): void
    {
        $offset=0;
        foreach ($markers as $marker) {
            $at=strpos($source,$marker,$offset);
            if ($at===false) throw new \RuntimeException('Missing or incorrectly ordered boundary: '.$marker);
            $offset=$at+strlen($marker);
        }
    }
}
