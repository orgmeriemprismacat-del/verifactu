<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Emergency cutover fence for the old fiscal-record CLI writer.
 * Only disposable, explicitly opted-in localhost MySQL test databases may
 * exercise the historical unapproved path.
 */
final class FiscalRecordLegacyCliWriteGate
{
    public function assertAllowed(string $environment, string|false $optIn, string $dsn): void
    {
        if (strtolower(trim($environment)) !== 'test'
            || $optIn !== '1'
            || !str_starts_with($dsn, 'mysql:')
        ) {
            throw SifException::forbidden('Legacy fiscal record CLI writes require isolated TEST opt-in');
        }

        $options = [];
        foreach (explode(';', substr($dsn, 6)) as $part) {
            if (!str_contains($part, '=')) {
                continue;
            }
            [$key, $value] = array_map('trim', explode('=', $part, 2));
            $key = strtolower($key);
            if ($key === '' || array_key_exists($key, $options)) {
                throw SifException::forbidden('Unsafe fiscal record legacy test database DSN');
            }
            $options[$key] = $value;
        }

        if (!in_array(strtolower($options['host'] ?? ''), ['127.0.0.1', 'localhost'], true)
            || preg_match('/^sif_test(?:_[a-z0-9_]+)?$/D', $options['dbname'] ?? '') !== 1
            || isset($options['unix_socket'])
        ) {
            throw SifException::forbidden('Unsafe fiscal record legacy test database DSN');
        }
    }
}
