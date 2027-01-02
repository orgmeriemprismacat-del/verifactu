<?php

namespace Prisma\Sif\Service;

final class RedsysWorkerResultClassifier
{
    /** InvoiceService returns its fiscal/document projection under status.
     * It describes asynchronous downstream work, separately from the settled
     * receipt already bound above to a successful queue job and both UUIDs.
     */
    public static function isCompletedStoredStatus(mixed $status): bool
    {
        if ($status===null || $status==='' || $status==='PROCESSED') return true;
        if (!is_array($status) || array_is_list($status)) return false;
        $keys=array_keys($status);sort($keys,SORT_STRING);
        if ($keys!==['aeat','document','document_type','fiscal_queue','invoice','payment','pdf']
            || $status['invoice']!=='ISSUED'
            || !in_array($status['payment'],['PAID','PARTIALLY_PAID'],true)
            || !is_string($status['aeat']) || !is_string($status['pdf'])) return false;
        foreach ($status as $value) {
            if ($value!==null && (!is_string($value) || !preg_match('/^[A-Z][A-Z0-9_]{0,39}$/D',$value))) return false;
        }
        return true;
    }

    public function classify(array $result): string
    {
        $statusValue = $result['status'] ?? null;
        if ($statusValue !== null && !is_string($statusValue)) {
            throw new \UnexpectedValueException('Redsys worker result status must be textual');
        }
        $status = $statusValue === null ? '' : trim($statusValue);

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
