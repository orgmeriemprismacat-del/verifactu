<?php

namespace Prisma\Sif\Service;

final class RedsysWorkerResultClassifier
{
    public function classify(array $result): string
    {
        $status = isset($result['status']) ? trim((string) $result['status']) : '';

        if ($status === 'RETRY' || $status === 'INCIDENT') {
            if (($result['ok'] ?? null) !== false) {
                throw new \UnexpectedValueException(
                    'Redsys worker terminal error status requires ok=false'
                );
            }

            return $status;
        }

        if ($status !== '' && $status !== 'PROCESSED') {
            throw new \UnexpectedValueException('Unexpected Redsys worker result status');
        }

        if (($result['ok'] ?? null) !== true) {
            throw new \UnexpectedValueException('Redsys worker success result requires ok=true');
        }

        foreach (['uuid_factura', 'uuid_payment'] as $field) {
            if (!isset($result[$field])
                || !is_string($result[$field])
                || trim($result[$field]) === ''
            ) {
                throw new \UnexpectedValueException(
                    'Redsys worker success result is incomplete: missing ' . $field
                );
            }
        }

        return 'PROCESSED';
    }
}
