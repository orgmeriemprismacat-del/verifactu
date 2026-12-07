<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/** Typed UC035 read commands. Actor, grants, target URLs and SQL never come from input. */
final class FiscalAuditInput
{
    public const DEFAULT_LIMIT = 25;
    public const MAX_LIMIT = 100;
    public const MAX_CURSOR_BYTES = 3000;
    private const MAX_ID = '9223372036854775807';
    private const AEAT_STATES = ['PENDING', 'SENT', 'ACCEPTED', 'ACCEPTED_WITH_ERRORS',
        'REJECTED', 'ERROR', 'NO_VERIFACTU', 'HISTORICAL', 'REVIEW', 'UNCERTAIN'];

    public static function normalize(array $input): array
    {
        $action = $input['action'] ?? null;
        if (!is_string($action) || !in_array($action, ['search', 'history', 'record', 'chain', 'export'], true)) {
            throw SifException::validation('Unknown fiscal audit read action');
        }
        if ($action === 'search') {
            self::keys($input, ['action', 'filters', 'limit', 'cursor']);
            $filters = $input['filters'] ?? [];
            if (array_key_exists('filters', $input) && !is_array($input['filters'])) {
                throw SifException::validation('Fiscal audit filters must be an object');
            }
            self::keys($filters, ['uuid_factura', 'record_id', 'number', 'from', 'to', 'aeat_state']);
            $normalized = [];
            foreach (['uuid_factura', 'record_id', 'number', 'from', 'to', 'aeat_state'] as $key) {
                if (!array_key_exists($key, $filters)) {
                    continue;
                }
                $normalized[$key] = match ($key) {
                    'uuid_factura' => self::uuid($filters[$key]),
                    'record_id' => self::id($filters[$key]),
                    'number' => self::text($filters[$key], 80, 'invoice number'),
                    'from', 'to' => self::date($filters[$key]),
                    'aeat_state' => self::aeatState($filters[$key]),
                };
            }
            if (isset($normalized['from'], $normalized['to']) && $normalized['from'] > $normalized['to']) {
                throw SifException::validation('Fiscal audit date range is reversed');
            }
            return self::cursors(['action' => 'search', 'filters' => $normalized,
                'limit' => self::limit($input)], $input, ['cursor']);
        }
        if ($action === 'history') {
            self::keys($input, ['action', 'uuid_factura', 'limit', 'cursor']);
            return self::cursors(['action' => 'history', 'uuid_factura' => self::uuid($input['uuid_factura'] ?? null),
                'limit' => self::limit($input)], $input, ['cursor']);
        }
        if ($action === 'record') {
            self::keys($input, ['action', 'record_id', 'limit', 'queue_cursor', 'attempt_cursor']);
            return self::cursors(['action' => 'record', 'record_id' => self::id($input['record_id'] ?? null),
                'limit' => self::limit($input)], $input, ['queue_cursor', 'attempt_cursor']);
        }
        if ($action === 'chain') {
            self::keys($input, ['action']);
            return ['action' => 'chain'];
        }

        self::keys($input, ['action', 'query', 'reason']);
        $query = $input['query'] ?? null;
        if (!is_array($query) || !in_array($query['action'] ?? null, ['search', 'history', 'record'], true)) {
            throw SifException::validation('Fiscal audit export requires a supported read query');
        }
        return ['action' => 'export', 'query' => self::normalize($query),
            'reason' => self::text($input['reason'] ?? null, 240, 'export reason')];
    }

    private static function keys(array $input, array $allowed): void
    {
        foreach (array_keys($input) as $key) {
            if (!is_string($key) || !in_array($key, $allowed, true)) {
                throw SifException::validation('Unknown fiscal audit input field');
            }
        }
    }

    private static function limit(array $input): int
    {
        if (!array_key_exists('limit', $input)) {
            return self::DEFAULT_LIMIT;
        }
        if (!is_int($input['limit']) || $input['limit'] < 1 || $input['limit'] > self::MAX_LIMIT) {
            throw SifException::validation('Fiscal audit page limit must be an integer from 1 to 100');
        }
        return $input['limit'];
    }

    private static function cursors(array $result, array $input, array $names): array
    {
        foreach ($names as $name) {
            if (!array_key_exists($name, $input)) {
                continue;
            }
            $value = $input[$name];
            if (!is_string($value) || strlen($value) > self::MAX_CURSOR_BYTES
                || preg_match('/^[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+$/D', $value) !== 1) {
                throw SifException::validation('Invalid fiscal audit page cursor');
            }
            $result[$name] = $value;
        }
        return $result;
    }

    private static function uuid(mixed $value): string
    {
        if (!is_string($value) || preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/iD', $value) !== 1) {
            throw SifException::validation('A canonical fiscal invoice UUID is required');
        }
        return strtolower($value);
    }

    private static function id(mixed $value): string
    {
        if (!is_string($value) || preg_match('/^[1-9][0-9]{0,18}$/D', $value) !== 1
            || (strlen($value) === strlen(self::MAX_ID) && strcmp($value, self::MAX_ID) > 0)) {
            throw SifException::validation('A canonical decimal fiscal record ID is required');
        }
        return $value;
    }

    private static function text(mixed $value, int $maximum, string $name): string
    {
        if (!is_string($value) || preg_match('//u', $value) !== 1
            || preg_match('/\p{Cc}/u', $value) === 1) {
            throw SifException::validation('Invalid fiscal audit ' . $name);
        }
        $value = preg_replace('/^\s+|\s+$/u', '', $value);
        $length = preg_match_all('/./us', $value);
        if ($length < 1 || $length > $maximum) {
            throw SifException::validation('Invalid fiscal audit ' . $name . ' length');
        }
        return $value;
    }

    private static function date(mixed $value): string
    {
        if (!is_string($value) || preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D', $value) !== 1
            || substr($value, 0, 4) === '0000') {
            throw SifException::validation('Fiscal audit dates must use YYYY-MM-DD');
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value, new \DateTimeZone('UTC'));
        if ($date === false || $date->format('Y-m-d') !== $value) {
            throw SifException::validation('Invalid fiscal audit calendar date');
        }
        return $value;
    }

    private static function aeatState(mixed $value): string
    {
        $value = strtoupper(self::text($value, 40, 'AEAT state'));
        if (!in_array($value, self::AEAT_STATES, true)) {
            throw SifException::validation('Unknown fiscal audit AEAT state');
        }
        return $value;
    }
}
