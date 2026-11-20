<?php

declare(strict_types=1);

namespace Prisma\Sif\Aeat;

/**
 * Pure policy for one AEAT SOAP envelope of up to 20 frozen fiscal records.
 * Does not claim a queue row, alter a hash or authorize external transmission.
 */
final class BatchTwentyPolicy
{
    public const TARGET = 20;

    /**
     * @param array<int, array{fiscal_order:int, aeat:array}> $items
     * @return array{issuer:string,count:int,keys:array<int,string>}
     */
    public function assertEnvelope(array $items): array
    {
        if (!array_is_list($items) || $items === [] || count($items) > self::TARGET) {
            throw new \InvalidArgumentException('AEAT batch size must be 1..20.');
        }
        $issuer = null;
        $header = null;
        $previousOrder = 0;
        $seen = [];
        $keys = [];
        $factory = new RecordFactory();
        foreach ($items as $item) {
            if (!is_array($item)
                || !is_int($item['fiscal_order'] ?? null)
                || $item['fiscal_order'] <= $previousOrder
                || !is_array($item['aeat'] ?? null)) {
                throw new \InvalidArgumentException('AEAT batch fiscal order is not strictly increasing.');
            }
            $previousOrder = $item['fiscal_order'];
            $snapshot = $item['aeat'];
            $type = $snapshot['type'] ?? null;
            if (!in_array($type, ['RegistroAlta', 'RegistroAnulacion'], true)
                || !is_array($snapshot['header'] ?? null)
                || !is_array($snapshot['record'] ?? null)) {
                throw new \InvalidArgumentException('AEAT batch contains an invalid frozen snapshot.');
            }
            $nif = $snapshot['header']['ObligadoEmision']['NIF'] ?? null;
            if (!is_string($nif) || $nif === '') {
                throw new \InvalidArgumentException('AEAT batch issuer is missing.');
            }
            if ($issuer === null) {
                $issuer = $nif;
                $header = $snapshot['header'];
            } elseif ($issuer !== $nif || $header !== $snapshot['header']) {
                throw new \InvalidArgumentException('AEAT batch cannot mix issuers or incompatible headers.');
            }
            $identity = $factory->identity($snapshot);
            if ($identity['IDEmisorFactura'] !== $issuer) {
                throw new \InvalidArgumentException('AEAT batch invoice issuer differs from header.');
            }
            $key = self::identityKey($type, $identity);
            if (isset($seen[$key])) {
                throw new \InvalidArgumentException('AEAT batch contains duplicate invoice operation.');
            }
            $seen[$key] = true;
            $keys[] = $key;
        }
        return ['issuer' => $issuer, 'count' => count($items), 'keys' => $keys];
    }

    /**
     * Report capacity, never a guarantee of 20 sends when eligible rows are
     * fewer, the flow-control clock is not due, or the queue head is blocked.
     */
    public static function capacity(int $eligible): int
    {
        if ($eligible < 0) {
            throw new \InvalidArgumentException('Negative fiscal backlog.');
        }
        return min(self::TARGET, $eligible);
    }

    /** A line is distinguished by both invoice identity and operation type. */
    public static function identityKey(string $type, array $identity): string
    {
        if (!in_array($type, ['RegistroAlta', 'RegistroAnulacion'], true)) {
            throw new \InvalidArgumentException('Unsupported batch operation.');
        }
        $values = [];
        foreach (['IDEmisorFactura', 'NumSerieFactura', 'FechaExpedicionFactura'] as $field) {
            $value = $identity[$field] ?? null;
            if (!is_string($value) || $value === '') {
                throw new \InvalidArgumentException('Incomplete AEAT batch invoice identity.');
            }
            $values[] = $value;
        }
        return $type . "\x1f" . implode("\x1f", $values);
    }
}
