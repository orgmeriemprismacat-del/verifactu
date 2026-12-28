<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

final class InvoiceQueryCriteriaValidator
{
    private const ALLOWED = [
        'uuid_factura',
        'num_visible',
        'billing_nif',
        'billing_email',
        'factura_relacionada',
        'source_type',
        'source_ids',
    ];

    public function validate(array $criteria): array
    {
        foreach ($criteria as $key => $_value) {
            if (!in_array((string) $key, self::ALLOWED, true)) {
                throw SifException::validation('Unknown invoice search criterion: ' . $key);
            }
        }

        $clean = [];

        if (($value = $this->stringValue($criteria, 'uuid_factura', 36)) !== null) {
            if (preg_match('/^[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[1-5][0-9a-fA-F]{3}-[89abAB][0-9a-fA-F]{3}-[0-9a-fA-F]{12}$/D', $value) !== 1) {
                throw SifException::validation('Invalid invoice UUID');
            }
            $clean['uuid_factura'] = strtolower($value);
        }

        if (($value = $this->stringValue($criteria, 'num_visible', 40)) !== null) {
            $clean['num_visible'] = strtoupper($value);
        }

        if (($value = $this->stringValue($criteria, 'billing_nif', 32)) !== null) {
            $clean['billing_nif'] = strtoupper($value);
        }

        if (($value = $this->stringValue($criteria, 'billing_email', 190)) !== null) {
            if (filter_var($value, FILTER_VALIDATE_EMAIL) === false) {
                throw SifException::validation('Invalid billing email');
            }
            $clean['billing_email'] = strtolower($value);
        }

        if (array_key_exists('factura_relacionada', $criteria)
            && $criteria['factura_relacionada'] !== null
            && $criteria['factura_relacionada'] !== '') {
            $clean['factura_relacionada'] = $this->positiveId(
                $criteria['factura_relacionada'],
                'Invalid legacy invoice relation'
            );
        }

        $sourceType = $this->stringValue($criteria, 'source_type', 30);
        $hasSourceType = $sourceType !== null;
        $hasSourceIds = array_key_exists('source_ids', $criteria)
            && $criteria['source_ids'] !== null;

        if ($hasSourceType || $hasSourceIds) {
            if (!$hasSourceType || !$hasSourceIds || !is_array($criteria['source_ids'])
                || !array_is_list($criteria['source_ids'])) {
                throw SifException::validation('Source type and source ids are required together');
            }

            $sourceType = strtoupper($sourceType);
            if (preg_match('/^[A-Z0-9_:-]+$/D', $sourceType) !== 1) {
                throw SifException::validation('Invalid source type');
            }

            $sourceIds = [];
            foreach ($criteria['source_ids'] as $sourceId) {
                $sourceIds[$this->positiveId($sourceId, 'Invalid source id')] = true;
                if (count($sourceIds) > 200) {
                    throw SifException::validation('Too many source ids');
                }
            }

            if ($sourceIds === []) {
                throw SifException::validation('Source ids cannot be empty');
            }

            $clean['source_type'] = $sourceType;
            $clean['source_ids'] = array_keys($sourceIds);
        }

        if ($clean === []) {
            throw SifException::validation('At least one invoice search criterion is required');
        }

        return $clean;
    }

    private function positiveId(mixed $value, string $error): int
    {
        if (is_int($value)) {
            if ($value <= 0) {
                throw SifException::validation($error);
            }
            return $value;
        }

        // The repository binds integer IDs. Reject coercions and overflow before
        // casting, so an invalid search cannot select a different identifier.
        if (!is_string($value) || !ctype_digit($value)) {
            throw SifException::validation($error);
        }
        $decimal = ltrim($value, '0');
        $maximum = (string) PHP_INT_MAX;
        if ($decimal === '' || strlen($decimal) > strlen($maximum)
            || (strlen($decimal) === strlen($maximum) && strcmp($decimal, $maximum) > 0)) {
            throw SifException::validation($error);
        }

        return (int) $decimal;
    }

    private function stringValue(array $criteria, string $key, int $maxLength): ?string
    {
        if (!array_key_exists($key, $criteria) || $criteria[$key] === null) {
            return null;
        }

        if (!is_string($criteria[$key]) || !mb_check_encoding($criteria[$key], 'UTF-8')) {
            throw SifException::validation('Invalid invoice search criterion: ' . $key);
        }
        if (preg_match('/[\x00-\x1F\x7F]/', $criteria[$key]) === 1) {
            throw SifException::validation('Invalid invoice search criterion: ' . $key);
        }
        $value = trim($criteria[$key]);
        if ($value === '') {
            return null;
        }

        $length = preg_match_all('/./us', $value);
        if ($length === false) {
            throw SifException::validation('Invoice search criterion has invalid encoding: ' . $key);
        }
        if ($length > $maxLength) {
            throw SifException::validation('Invoice search criterion is too long: ' . $key);
        }

        return $value;
    }
}
