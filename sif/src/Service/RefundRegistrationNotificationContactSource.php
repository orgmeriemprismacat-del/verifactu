<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/** Contact authority is separate from the signed proof of the bank return. */
final class RefundRegistrationNotificationContactSource
{
    public function __construct(private array $config)
    {
    }

    public function resolve(array $evidence): ?array
    {
        $beneficiary = $evidence['beneficiary'] ?? null;
        if (!is_array($beneficiary)
            || !in_array($beneficiary['type'] ?? null, ['PERSON', 'ENTITY'], true)) {
            throw SifException::conflict('Refund notification beneficiary is unavailable');
        }
        self::reference($beneficiary['ref'] ?? null, 120);
        $notice = $evidence['notification'] ?? null;
        if ($notice !== null) {
            if (!is_array($notice)) throw SifException::conflict('Invalid signed refund contact');
            return [
                'email' => self::email($notice['email'] ?? null),
                'evidence_ref' => self::reference($notice['evidence_ref'] ?? null),
                'source' => 'SIGNED_REFUND_EVIDENCE',
                'verified_by' => null,
                'verified_at' => null,
            ];
        }

        $path = $this->config['refund_registration']['notification_contacts_file'] ?? '';
        if ($path === '' || $path === null) return null;
        $data = $this->readPrivateFile($path);
        if (($data['schema'] ?? null) !== 'UC028_VERIFIED_CONTACTS_V1'
            || !is_array($data['contacts'] ?? null) || !array_is_list($data['contacts'])) {
            throw SifException::conflict('Invalid verified refund contacts schema');
        }
        $match = null;
        foreach ($data['contacts'] as $entry) {
            if (!is_array($entry) || !is_bool($entry['active'] ?? null)
                || !in_array($entry['beneficiary_type'] ?? null, ['PERSON', 'ENTITY'], true)) {
                throw SifException::conflict('Invalid verified refund contact record');
            }
            $ref = self::reference($entry['beneficiary_ref'] ?? null, 120);
            if ($entry['active'] !== true) continue;
            $contact = [
                'email' => self::email($entry['email'] ?? null),
                'evidence_ref' => self::reference($entry['evidence_ref'] ?? null),
                'source' => 'VERIFIED_PRIVATE_CONTACT',
                'verified_by' => self::reference($entry['verified_by'] ?? null, 120),
                'verified_at' => self::verifiedAt($entry['verified_at'] ?? null),
            ];
            if ($entry['beneficiary_type'] !== $beneficiary['type'] || $ref !== $beneficiary['ref']) continue;
            if ($match !== null) throw SifException::conflict('Ambiguous verified refund contact');
            $match = $contact;
        }
        return $match;
    }

    public static function email(mixed $value): string
    {
        if (!is_string($value) || $value !== trim($value) || strlen($value) > 254
            || preg_match('/[\x00-\x20\x7f]/', $value) || !filter_var($value, FILTER_VALIDATE_EMAIL)) {
            throw SifException::conflict('Invalid authorized refund notification address');
        }
        return strtolower($value);
    }

    /** Opaque verified text, never a URL to fetch or a filesystem path to open. */
    public static function reference(mixed $value, int $maxLength = 160): string
    {
        if (!is_string($value) || $value === '' || trim($value) !== $value
            || preg_match('//u', $value) !== 1 || mb_strlen($value, 'UTF-8') > $maxLength
            || preg_match('/[\x00-\x1f\x7f]/', $value)) {
            throw SifException::conflict('Private refund notification reference required');
        }
        return $value;
    }

    private static function verifiedAt(mixed $value): string
    {
        if (!is_string($value)) throw SifException::conflict('Refund contact verification date required');
        $zone = new \DateTimeZone('Europe/Madrid');
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $value, $zone);
        if ($date === false || $date->format('Y-m-d H:i:s') !== $value
            || $date > new \DateTimeImmutable('now', $zone)) {
            throw SifException::conflict('Invalid refund contact verification date');
        }
        return $value;
    }

    private function readPrivateFile(mixed $path): array
    {
        if (!is_string($path) || !str_starts_with($path, '/') || str_contains($path, "\0")
            || preg_match('#(?:^|/)\.\.?(/|$)#', $path)) {
            throw SifException::unavailable('Private refund contacts path is invalid');
        }
        RefundRegistrationEvidenceSource::assertPrivateDirectory(dirname($path));
        $raw = RefundRegistrationEvidenceSource::readPrivateFile($path, 1048576);
        try {
            $decoded = json_decode($raw, true, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw SifException::conflict('Private refund contacts JSON is invalid');
        }
        if (!is_array($decoded)) throw SifException::conflict('Private refund contacts object required');
        return $decoded;
    }
}
