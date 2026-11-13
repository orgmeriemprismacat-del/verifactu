<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Repository\NotificationOutboxRepository;

/**
 * Academic text for payment mails is frozen from the signed, confirmed
 * checkout snapshot, never re-read from mutable WEB course records at send.
 *
 * No student names, email addresses or individual group participant data
 * are stored in notification_outbox by this enrichment.
 */
final class OriginalPaymentMailSnapshot
{
    /** @return array{start_date:string,end_date:string}|array{} */
    public static function course(array $course): array
    {
        return self::dates($course);
    }

    /** @return array{courses:list<array<string,string>>}|array{} */
    public static function pack(array $items): array
    {
        if ($items === [] || count($items) > 100) {
            return [];
        }
        $courses = [];
        foreach ($items as $item) {
            if (!is_array($item) || !is_array($item['course'] ?? null)) {
                return [];
            }
            $course = $item['course'];
            $title = self::title($course);
            if ($title === '') {
                return []; // Do not claim a complete pack list when one is missing.
            }
            $courses[] = ['title' => $title] + self::dates($course);
        }
        return ['courses' => $courses];
    }

    /** @return array<string,string> */
    public static function group(array $items): array
    {
        if ($items === [] || count($items) > 2000) {
            return [];
        }
        $frozen = null;
        foreach ($items as $item) {
            if (!is_array($item) || !is_array($item['course'] ?? null)) {
                return [];
            }
            $course = $item['course'];
            $title = self::title($course);
            if ($title === '') {
                return [];
            }
            $current = ['course_title' => $title] + self::dates($course);
            // A receipt for several different academic editions must not
            // claim that everyone paid for one arbitrary course or date.
            if ($frozen !== null && $frozen !== $current) {
                return [];
            }
            $frozen = $current;
        }
        return $frozen ?? [];
    }

    /**
     * A historic outbox (including SENT) without mail_details remains byte-for-
     * byte compatible on replay. Never edit a previously committed payload
     * merely to improve a later renderer; repository retains strict identity.
     */
    public static function preserveLegacyPayload(
        \PDO $db,
        NotificationOutboxRepository $outbox,
        array $message
    ): array {
        if (!array_key_exists('mail_details', $message['payload'] ?? [])) {
            return $message;
        }
        $existing = $outbox->findByIdempotencyKey(
            $db, (string) $message['idempotency_key']
        );
        if ($existing === null) {
            return $message;
        }
        $stored = json_decode((string) ($existing['PAYLOAD_JSON'] ?? ''), true);
        if (!is_array($stored)) {
            throw new \RuntimeException('Stored payment notification payload is invalid');
        }
        if (!array_key_exists('mail_details', $stored)) {
            unset($message['payload']['mail_details']);
        }
        return $message;
    }

    private static function dates(array $course): array
    {
        $from = self::date($course['DATAI'] ?? $course['datai'] ?? null);
        $to = self::date($course['DATAF'] ?? $course['dataf'] ?? null);
        if ($from === '' || $to === '' || strcmp($from, $to) > 0) {
            return [];
        }
        return ['start_date' => $from, 'end_date' => $to];
    }

    private static function date(mixed $raw): string
    {
        if (!is_string($raw)
            || preg_match('/^(\d{4}-\d{2}-\d{2})(?:[ T]\d{2}:\d{2}:\d{2})?$/D', trim($raw), $match) !== 1) {
            return '';
        }
        [$year, $month, $day] = array_map('intval', explode('-', $match[1]));
        return checkdate($month, $day, $year) ? $match[1] : '';
    }

    private static function title(array $course): string
    {
        $raw = $course['NOM_CURS'] ?? $course['nom_curs']
            ?? $course['TITOL'] ?? $course['title'] ?? null;
        if (!is_string($raw)) {
            return '';
        }
        $value = trim($raw);
        if ($value === '' || strlen($value) > 500
            || preg_match('/[\x00-\x1F\x7F]/', $value) === 1) {
            return '';
        }
        return $value;
    }
}
