<?php
declare(strict_types=1);
require_once __DIR__ . '/../PrismaWebLayout.php';
require_once PrismaWebLayout::path('inc/PrismaPayUrls.php');

/**
 * PAY-only pack course summary. Builds the read-only checkout description
 * from the authoritative legacy curs + amigable rows, not from Info.php.
 * Pricing and permission decisions still belong to PackPaymentGate.
 */
final class PayPackEditionSummary
{
    private string $title;
    private string $path;
    private int $hours;
    private \DateTimeImmutable $starts;
    private \DateTimeImmutable $ends;

    public function __construct(
        string $title,
        string $path,
        int $hours,
        string $starts,
        string $ends
    ) {
        $title = trim($title);
        if ($title === '' || strlen($title) > 2048 || preg_match('//u', $title) !== 1) {
            throw new \RuntimeException('PACK_COURSE_TITLE_INVALID');
        }
        $path = trim($path);
        // Restrict generated links to the public WWW site. Never trust a
        // DB-driven absolute URL, protocol-relative URL or injected query.
        if (preg_match('~^/(?!/)[A-Za-z0-9/_%-]+/?$~D', $path) !== 1
            || str_contains($path, '..') || str_contains($path, '%')
            || $hours < 1 || $hours > 2000) {
            throw new \RuntimeException('PACK_COURSE_PUBLIC_LINK_INVALID');
        }
        $startsDate = self::parseDate($starts);
        $endsDate = self::parseDate($ends);
        if ($endsDate < $startsDate) {
            throw new \RuntimeException('PACK_COURSE_DATES_INVALID');
        }
        $this->title = $title;
        $this->path = $path;
        $this->hours = $hours;
        $this->starts = $startsDate;
        $this->ends = $endsDate;
    }

    private static function parseDate(string $raw): \DateTimeImmutable
    {
        $value = substr(trim($raw), 0, 10);
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value) !== 1) {
            throw new \RuntimeException('PACK_COURSE_DATE_INVALID');
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        if (!$date || $date->format('Y-m-d') !== $value) {
            throw new \RuntimeException('PACK_COURSE_DATE_INVALID');
        }
        return $date;
    }

    private static function longDate(\DateTimeImmutable $date): string
    {
        $months = [
            1 => 'gener', 2 => 'febrer', 3 => 'març', 4 => 'abril',
            5 => 'maig', 6 => 'juny', 7 => 'juliol', 8 => 'agost',
            9 => 'setembre', 10 => 'octubre', 11 => 'novembre', 12 => 'desembre',
        ];
        $month = (int) $date->format('n');
        $article = in_array($month, [4, 8, 10], true) ? "d'" : 'de ';
        return (int) $date->format('j') . ' ' . $article . $months[$month] .
            ' del ' . $date->format('Y');
    }

    public function mostrarEdicioPagamentPack(): string
    {
        $start = self::longDate($this->starts);
        $end = self::longDate($this->ends);
        $endDay = (int) $this->ends->format('j');
        $endPrefix = in_array($endDay, [1, 11], true) ? " a l'" : ' al ';
        $url = htmlspecialchars((PrismaPayUrls::webBase()) . $this->path, ENT_QUOTES, 'UTF-8');
        $title = htmlspecialchars($this->title, ENT_QUOTES, 'UTF-8');
        return '<a class="font-weight-bold" href="' . $url .
            '" target="_blank" rel="noopener noreferrer">' . $title .
            '</a>: del dia ' . $start . $endPrefix . $end . '.';
    }
}
