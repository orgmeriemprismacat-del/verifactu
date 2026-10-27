<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Exception\SifException;

/**
 * Canonical SHA-256 contract for a WEB-committed UC-020b projection receipt.
 * The SHA is an integrity checksum, NOT authentication. Consumers must query
 * the restricted WEB database themselves and verify authorization/fencing.
 */
final class SensitiveDiscountWebReceipt
{
    private const KEYS = [
        'request_id', 'uuid_validation', 'uuid_operation', 'id_insc',
        'decision', 'proposal_sha256', 'confirmation_sha256', 'quote_revision',
        'old_net', 'net', 'valid_desc', 'discount_type', 'recorded_at_utc',
    ];

    /** @return array{receipt_sha256:string,fields:array<string,mixed>} */
    public static function make(array $fields): array
    {
        $data = self::canonical($fields);
        return [
            'receipt_sha256' => hash('sha256', json_encode($data, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)),
            'fields' => $data,
        ];
    }

    /**
     * Verify an actual row loaded through a restricted, authenticated WEB
     * database connection (never a client-supplied body or URL).
     * @return array{committed:true,discount_type:int,id_insc:int,net:string,proposal_sha256:string,receipt_sha256:string,recorded_at_utc:string,uuid_operation:string,uuid_validation:string,valid_desc:int}
     */
    public static function fromPersisted(array $row): array
    {
        $fields = [
            'request_id' => $row['REQUEST_ID'] ?? null,
            'uuid_validation' => $row['UUID_VALIDATION'] ?? null,
            'uuid_operation' => $row['UUID_OPERATION'] ?? null,
            'id_insc' => $row['ID_INSC'] ?? null,
            'decision' => $row['DECISION_CODE'] ?? null,
            'proposal_sha256' => $row['PROPOSAL_SHA256'] ?? null,
            'confirmation_sha256' => $row['CONFIRMATION_SHA256'] ?? null,
            'quote_revision' => $row['QUOTE_REVISION'] ?? null,
            'old_net' => $row['OLD_NET'] ?? null,
            'net' => $row['NEW_NET'] ?? null,
            'valid_desc' => $row['VALID_DESC'] ?? null,
            'discount_type' => $row['TIPUS_DESC'] ?? null,
            'recorded_at_utc' => $row['RECORDED_AT_UTC'] ?? null,
        ];
        $expected = self::make($fields);
        $stored = $row['RECEIPT_SHA256'] ?? null;
        if (!is_string($stored) || !hash_equals($expected['receipt_sha256'], $stored)) {
            throw SifException::conflict('UC020b durable WEB projection receipt checksum mismatch.');
        }
        $data = $expected['fields'];
        return [
            'committed' => true,
            'discount_type' => $data['discount_type'],
            'id_insc' => $data['id_insc'],
            'net' => $data['net'],
            'proposal_sha256' => $data['proposal_sha256'],
            'receipt_sha256' => $expected['receipt_sha256'],
            'recorded_at_utc' => $data['recorded_at_utc'],
            'uuid_operation' => $data['uuid_operation'],
            'uuid_validation' => $data['uuid_validation'],
            'valid_desc' => $data['valid_desc'],
        ];
    }

    /** @return array<string,mixed> */
    private static function canonical(array $raw): array
    {
        $keys = array_keys($raw);
        $expected = self::KEYS;
        sort($keys); sort($expected);
        if ($keys !== $expected) {
            throw SifException::validation('UC020b receipt fields are not allowlisted.');
        }
        foreach (['uuid_validation', 'uuid_operation'] as $key) {
            if (!is_string($raw[$key])
                || preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D', $raw[$key]) !== 1) {
                throw SifException::validation('UC020b WEB receipt case binding is malformed.');
            }
        }
        foreach (['proposal_sha256', 'confirmation_sha256'] as $key) {
            if (!is_string($raw[$key]) || preg_match('/^[a-f0-9]{64}$/D', $raw[$key]) !== 1) {
                throw SifException::validation('UC020b WEB receipt digest is malformed.');
            }
        }
        $id = (string)$raw['id_insc'];
        $valid = (string)$raw['valid_desc'];
        $type = (string)$raw['discount_type'];
        if ((!is_int($raw['id_insc']) && !is_string($raw['id_insc']))
            || !preg_match('/^[1-9][0-9]{0,9}$/D', $id)
            || (int)$id > 2147483647
            || !in_array($valid, ['1','2'], true)
            || !preg_match('/^(0|[1-9][0-9]?)$/D', $type)
            || !in_array((int)$type, [0,1,5,6,7,8], true)
            || !in_array($raw['decision'], ['APPROVED','REJECTED'], true)
            || ($raw['decision'] === 'APPROVED' && ((int)$valid !== 1 || !in_array((int)$type, [5,6,7,8], true)))
            || ($raw['decision'] === 'REJECTED' && ((int)$valid !== 2 || !in_array((int)$type, [0,1], true)))
            || !is_string($raw['request_id'])
            || preg_match('/^[A-Za-z0-9._:-]{8,120}$/D', $raw['request_id']) !== 1
            || !is_string($raw['quote_revision'])
            || preg_match('/^[A-Za-z0-9._:-]{2,80}$/D', $raw['quote_revision']) !== 1
            || !is_string($raw['recorded_at_utc'])) {
            throw SifException::validation('UC020b WEB receipt value or decision is malformed.');
        }
        $time = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $raw['recorded_at_utc'], new \DateTimeZone('UTC'));
        if ($time === false || $time->format('Y-m-d H:i:s') !== $raw['recorded_at_utc']) {
            throw SifException::validation('UC020b WEB receipt UTC timestamp is invalid.');
        }
        if (!is_string($raw['old_net']) || !is_string($raw['net'])) {
            throw SifException::validation('UC020b WEB receipt price must use exact decimal text.');
        }
        try {
            $old = DecimalAmount::cents($raw['old_net']);
            $net = DecimalAmount::cents($raw['net']);
        } catch (\InvalidArgumentException $error) {
            throw SifException::validation('UC020b WEB receipt price is invalid.');
        }
        if ($old <= 0 || $net <= 0) {
            throw SifException::conflict('UC020b WEB receipt monetary amounts are not eligible.');
        }
        $out = [];
        foreach (self::KEYS as $key) {
            $out[$key] = match($key) {
                'id_insc', 'valid_desc', 'discount_type' => (int)$raw[$key],
                'old_net' => DecimalAmount::format($old),
                'net' => DecimalAmount::format($net),
                default => $raw[$key],
            };
        }
        return $out;
    }
}
