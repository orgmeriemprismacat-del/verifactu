<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

/** Bridge to the existing WEB template mirrored into the private PAY checkout. */
final class PaidGiftCardRenderer
{
    public function __invoke(array $card): string
    {
        $configured = trim((string) getenv('SIF_PAY_WEB_ROOT'));
        $root = $configured !== '' ? realpath($configured) : false;
        $public = realpath(dirname(__DIR__, 2) . '/public');
        if ($root === false || $public === false || !is_dir($root)
            || $root === $public
            || str_starts_with($root, $public . DIRECTORY_SEPARATOR)
            || str_starts_with($public, $root . DIRECTORY_SEPARATOR)) {
            throw new \RuntimeException('Private PAY gift renderer root is unavailable');
        }
        foreach (['GiftCardPdfGenerator.php', 'inc/PrismaPayUrls.php'] as $name) {
            $file = $root . DIRECTORY_SEPARATOR . $name;
            if (is_link($file) || !is_file($file) || realpath($file) !== $file) {
                throw new \RuntimeException('Private gift renderer dependency is unavailable');
            }
            require_once $file;
        }
        return \GiftCardPdfGenerator::renderPdf(
            $card['course_code'], $card['course_title'], $card['style'],
            $card['recipient'], $card['dedication'], $card['sender'], $card['code'],
            \PrismaPayUrls::webBase()
        );
    }
}
