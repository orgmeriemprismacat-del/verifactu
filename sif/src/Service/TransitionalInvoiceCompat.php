<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Domain\HashCalculator;
use Prisma\Sif\Domain\StrictMoneyCents;
use Prisma\Sif\Domain\ExactSqlDecimal;

/**
 * Postcommit projection only. The canonical SIF document is never modified.
 * WEB group + link commit atomically; the GESTIO mirror follows independently.
 * A crash between commits is retried using the already persisted WEB group
 * and the exact SIF UUID marker, without another fiscal or financial command.
 */
final class TransitionalInvoiceCompat
{
    private const LOCK = 'prisma_legacy_invoice_compat_v1';
    public function __construct(private string $issuerNif, private string $issuerEntity, private array $methods)
    {
        if ($issuerNif === '' || !preg_match('/^[A-Za-z0-9_-]{1,5}$/D', $issuerEntity)) {
            throw new \RuntimeException('COMPAT_ISSUER_MAPPING_REQUIRED');
        }
        foreach ($methods as $method => $value) {
            if (!in_array($method, ['REDSYS','TRANSFERENCIA','COMPENSACIO','MANUAL'], true)
                || !is_string($value) || strlen($value) > 10) {
                throw new \RuntimeException('COMPAT_PAYMENT_METHOD_MAPPING_INVALID');
            }
        }
    }

    public function sync(PDO $sif, PDO $web, PDO $gestio, string $uuid): array
    {
        if ($sif === $web || $sif === $gestio || $web === $gestio
            || $sif->inTransaction() || $web->inTransaction() || $gestio->inTransaction()) {
            throw new \RuntimeException('COMPAT_INDEPENDENT_CONNECTIONS_REQUIRED');
        }
        $lock = $gestio->prepare('SELECT GET_LOCK(?, 2)');
        $lock->execute([self::LOCK]);
        if ((string) $lock->fetchColumn() !== '1') throw new \RuntimeException('COMPAT_LOCK_PENDING');
        try {
            [$invoice, $payload] = $this->readSealed($sif, $uuid);
            $payment = $this->payment($sif, $uuid);
            $build = function(PDO $web, array $origins, ?int $group) use ($invoice, $payload, $payment, $gestio): array {
                [$course, $hours] = $this->course($web, $payload, $origins);
                $row = $this->project($invoice, $payload, $group, $course, $hours, $payment);
                // Refuse conflicting GESTIO identity before committing any WEB writes.
                $this->existing($gestio, $row, false, true);
                return $row;
            };
            $owner = new TransitionalInvoiceCompatGroup($gestio, $build);
            $outcome = (new WebInvoiceRelationWriter())->sync($sif, $web, $uuid, $owner);
            $row = $owner->mirrorRow();
            if ($outcome === 'SKIPPED') {
                // A free invoice or unredeemed gift has no enrollment group.
                // No fabricated WEB relationship or student download right.
                $row = $build($web, [], null);
            }
            if ($row === null) throw new \LogicException('COMPAT_MIRROR_PLAN_MISSING');
            $gestio->beginTransaction();
            try {
                $existing = $this->existing($gestio, $row, true, true);
                if ($existing === null) {
                    $columns = array_keys($row);
                    $gestio->prepare('INSERT INTO factures (`'.implode('`,`', $columns).'`) VALUES ('
                        .implode(',', array_fill(0, count($columns), '?')).')')->execute(array_values($row));
                } elseif ($existing['data_pagament'] === null && $row['data_pagament'] !== null) {
                    // Only the first verified full cash settlement may fill
                    // these mutable compatibility fields. Fiscal fields stay
                    // untouched, and the marker must still own the exact row.
                    $update = $gestio->prepare('UPDATE factures SET data_pagament=?,forma_pagament=?,num_comanda=?
                         WHERE id=? AND observacions=? AND data_pagament IS NULL');
                    $update->execute([$row['data_pagament'],$row['forma_pagament'],$row['num_comanda'],
                        $existing['id'],$row['observacions']]);
                    if ($update->rowCount() !== 1) throw new \DomainException('COMPAT_SETTLEMENT_CHANGED');
                }
                if ($this->existing($gestio, $row, true) === null) {
                    throw new \RuntimeException('COMPAT_GESTIO_READBACK_FAILED');
                }
                $gestio->commit();
            } catch (\Throwable $error) {
                if ($gestio->inTransaction()) $gestio->rollBack();
                throw $error;
            }
            return ['code'=>$outcome === 'SKIPPED' ? 'GESTIO_ONLY' : 'GESTIO_AND_WEB',
                'payment_date'=>$row['data_pagament']];
        } finally {
            $release = $gestio->prepare('SELECT RELEASE_LOCK(?)');
            $release->execute([self::LOCK]);
        }
    }

    private function readSealed(PDO $db, string $uuid): array
    {
        if (!preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', $uuid)) {
            throw new \DomainException('COMPAT_UUID_INVALID');
        }
        $q = $db->prepare('SELECT * FROM factura WHERE UUID_FACTURA=?');
        $q->execute([$uuid]);
        $invoice = $q->fetch(PDO::FETCH_ASSOC);
        if (!is_array($invoice) || !in_array($invoice['ESTAT_FACTURA'], ['ISSUED','RECTIFIED'], true)
            || $invoice['SOURCE_CHANNEL'] === 'MIGRACIO' || $invoice['ESTAT_AEAT'] === 'NO_VERIFACTU') {
            throw new \DomainException('COMPAT_NATIVE_DOCUMENT_REQUIRED');
        }
        $q = $db->prepare("SELECT PAYLOAD_JSON,HASH_FACT,HASH_FACT_ANT FROM factura_registres
            WHERE UUID_FACTURA=? AND TIPUS_REGISTRE='ALTA' ORDER BY ID LIMIT 2");
        $q->execute([$uuid]);
        $records = $q->fetchAll(PDO::FETCH_ASSOC);
        if (count($records) !== 1) throw new \DomainException('COMPAT_ALTA_NOT_UNIQUE');
        $record = $records[0];
        try {
            $payload = json_decode((string) $record['PAYLOAD_JSON'], true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new \DomainException('COMPAT_ALTA_INVALID');
        }
        if (!is_array($payload) || !hash_equals(strtolower((string) $record['HASH_FACT']),
                (new HashCalculator())->calculate($payload, $record['HASH_FACT_ANT']))) {
            throw new \DomainException('COMPAT_ALTA_HASH_MISMATCH');
        }
        if (($payload['uuid_factura'] ?? null) !== $uuid) throw new \DomainException('COMPAT_ALTA_UUID_MISMATCH');
        return [$invoice, $payload];
    }

    /** Read actual confirmed CHARGEs, never infer funds from an invoice. */
    private function payment(PDO $sif, string $uuid): array
    {
        $q = $sif->prepare("SELECT DISTINCT p.METODE,p.DS_ORDER
            FROM payment_transaction p JOIN payment_allocation a ON a.UUID_PAYMENT=p.UUID_PAYMENT
            WHERE a.UUID_FACTURA=? AND p.ESTAT='CONFIRMED' AND p.TIPUS_MOVIMENT='CHARGE'
            ORDER BY p.METODE,p.DS_ORDER LIMIT 1001");
        $q->execute([$uuid]);
        $rows = $q->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows) > 1000) throw new \DomainException('COMPAT_PAYMENT_SCOPE_EXCESSIVE');
        return self::paymentFields($rows, $this->methods);
    }

    public static function paymentFields(array $rows, array $mapping): array
    {
        $methods = $orders = [];
        foreach ($rows as $row) {
            $methods[(string) $row['METODE']] = true;
            $orders[(string) ($row['DS_ORDER'] ?? '')] = true;
        }
        $method = count($methods) === 1 ? ($mapping[array_key_first($methods)] ?? '') : '';
        $order = count($orders) === 1 ? (string) array_key_first($orders) : '';
        // The legacy int cannot preserve alphanumeric/zero-padded DS_ORDERs.
        $order = preg_match('/^[1-9][0-9]{0,9}$/D', $order) && (int) $order <= 2147483647
            ? (int) $order : null;
        return ['forma_pagament' => $method, 'num_comanda' => $order];
    }

    private function course(PDO $web, array $payload, array $origins): array
    {
        $pack = [];
        foreach ($payload['relations'] ?? [] as $relation) {
            if (($relation['source_type'] ?? null) === 'PACK') {
                $id = TransitionalInvoiceCompatGroup::group($relation['source_id'] ?? null);
                if ($id === null) throw new \DomainException('COMPAT_PACK_ID_MISSING');
                $pack[$id] = true;
            }
        }
        if (count($pack) > 1) throw new \DomainException('COMPAT_PACK_ID_AMBIGUOUS');
        if ($pack !== []) {
            // Original legacy PACK uses P + ID_PACK and HORES=0.
            return ['P'.array_key_first($pack), 0];
        }
        if ($origins === []) return ['', 0];
        $editions = [];
        foreach ($origins as $origin) {
            $key = (string) $origin['ANY'].'|'.(string) $origin['MES'].'|'.(string) $origin['CURS'];
            $editions[$key] = $origin;
        }
        // One legacy course column cannot represent heterogeneous courses.
        if (count($editions) !== 1) return ['', 0];
        $o = reset($editions);
        $q = $web->prepare('SELECT HORES FROM curs WHERE `ANY`=? AND MES=? AND CURS=? LIMIT 2');
        $q->execute([$o['ANY'], $o['MES'], $o['CURS']]);
        $hours = $q->fetchAll(PDO::FETCH_COLUMN);
        if (count($hours) !== 1 || !preg_match('/^[0-9]+$/D', (string) $hours[0])) {
            throw new \DomainException('COMPAT_COURSE_HOURS_UNAVAILABLE');
        }
        return [(string) $o['CURS'], (int) $hours[0]];
    }

    /** Only legacy representable fields; all canonical fiscal content is sealed. */
    public function project(array $invoice, array $payload, ?int $group, string $course, int $hours, array $payment): array
    {
        $frozen = $payload['fiscal_snapshot']['invoice'] ?? null;
        $issuer = $payload['fiscal_snapshot']['issuer']['nif'] ?? null;
        if (!is_array($frozen) || $issuer !== $this->issuerNif
            || ($frozen['number'] ?? null) !== $invoice['NUM_VISIBLE']
            || ($payload['num_visible'] ?? null) !== $invoice['NUM_VISIBLE']
            || ($frozen['type'] ?? null) !== $invoice['TIPUS_FACTURA']
            || self::money($frozen['totals']['total'] ?? null) !== self::money($invoice['TOTAL'])) {
            throw new \DomainException('COMPAT_SEALED_HEADER_MISMATCH');
        }
        $series = (string) $invoice['TIPUS_SERIE'];
        $number = (string) $invoice['NUM_VISIBLE'];
        if (!preg_match('/^([AR])([0-9]{4})\/([0-9]{1,10})$/D', $number, $parts)
            || $parts[1] !== $series || (int) $parts[2] !== (int) $invoice['ANY_FACT']
            || (int) $parts[3] !== (int) $invoice['NUM_SEQ']
            || (int) $invoice['NUM_SEQ'] < 1 || (int) $invoice['NUM_SEQ'] > 2147483647
            || strlen($number) > 12 || !in_array((string) $invoice['E_FACT'], ['0','1'], true)
            || $hours < 0 || $hours > 2147483647) {
            throw new \DomainException('COMPAT_LEGACY_HEADER_UNREPRESENTABLE');
        }
        $date = new \DateTimeImmutable((string) $frozen['issued_at']);
        $issued = $date->setTimezone(new \DateTimeZone('Europe/Madrid'))->format('Y-m-d H:i:s');
        if ($issued !== (string) $invoice['DATA_EMISSIO']) throw new \DomainException('COMPAT_ISSUE_DATE_MISMATCH');
        if (($invoice['DATA_PAGAMENT'] ?? null) === null) {
            $payment = ['forma_pagament'=>'', 'num_comanda'=>null];
        }
        $billing = $frozen['billing'] ?? null;
        if (!is_array($billing)) throw new \DomainException('COMPAT_BILLING_MISSING');
        $concepts = $details = [];
        foreach ($frozen['lines'] ?? [] as $line) {
            if (!is_array($line) || !is_string($line['concept'] ?? null)) {
                throw new \DomainException('COMPAT_LINE_INVALID');
            }
            $concepts[] = $line['concept'];
            $details[] = $line['detail'] ?? '';
        }
        if ($concepts === []) throw new \DomainException('COMPAT_LINES_MISSING');
        return [
            'factura_relacionada' => $group, 'tipus' => $series,
            'any' => (int) $invoice['ANY_FACT'], 'ordre' => (int) $invoice['NUM_SEQ'], 'num' => $number,
            'data' => $issued, 'data_pagament' => $invoice['DATA_PAGAMENT'] ?? null,
            'num_comanda' => $payment['num_comanda'],
            // This is an issuance mirror; generada is historical PDF-request
            // evidence, not the date of SIF registration. Do not invent it.
            'generada' => null,
            'rao' => self::field($billing['name'] ?? null, 255),
            'cif' => self::field($billing['nif'] ?? null, 9),
            'adreca' => self::field($billing['address'] ?? null, 150),
            'cp' => self::field($billing['cp'] ?? null, 5),
            'poblacio' => self::field($billing['city'] ?? null, 100),
            'concepte1' => implode("\n", $concepts), 'concepte2' => implode("\n", $details),
            'import' => (string) $invoice['TOTAL'], 'entitat' => $this->issuerEntity,
            'forma_pagament' => self::field($payment['forma_pagament'], 10),
            'curs' => self::field($course, 7), 'hores' => $hours,
            'observacions' => 'SIF_PROJECTION_V1:'.$invoice['UUID_FACTURA'],
            'E_FACT' => (int) $invoice['E_FACT'],
        ];
    }

    private static function field(mixed $value, int $max): ?string
    {
        if ($value === null) return null;
        if (!is_string($value) || preg_match('//u', $value) !== 1
            || preg_match_all('/./us', $value) > $max) {
            throw new \DomainException('COMPAT_LEGACY_FIELD_UNREPRESENTABLE');
        }
        return $value;
    }

    private static function money(mixed $value): int
    {
        if (!is_string($value) && !is_int($value)) throw new \DomainException('COMPAT_MONEY_INVALID');
        try { return StrictMoneyCents::parse(ExactSqlDecimal::normalize((string) $value)); }
        catch (\Throwable) { throw new \DomainException('COMPAT_MONEY_INVALID'); }
    }

    private function existing(PDO $gestio, array $row, bool $lock = false, bool $allowSettlement = false): ?array
    {
        $q = $gestio->prepare('SELECT * FROM factures WHERE observacions=? OR num=?
             OR (tipus=? AND `any`=? AND ordre=? AND entitat=?) ORDER BY id LIMIT 2'.($lock ? ' FOR UPDATE' : ''));
        $q->execute([$row['observacions'], $row['num'], $row['tipus'], $row['any'], $row['ordre'], $row['entitat']]);
        $matches = $q->fetchAll(PDO::FETCH_ASSOC);
        if ($matches === []) return null;
        if (count($matches) !== 1) throw new \DomainException('COMPAT_GESTIO_IDENTITY_AMBIGUOUS');
        $found = $matches[0];
        // Never adopt or overwrite an unmarked historical/legacy document.
        if (($found['observacions'] ?? null) !== $row['observacions']) {
            throw new \DomainException('COMPAT_GESTIO_NUMBER_COLLISION');
        }
        $settlement = $allowSettlement && ($found['data_pagament'] ?? null) === null
            && $row['data_pagament'] !== null;
        foreach ($row as $column => $value) {
            // generada is independently owned by historical PDF evidence.
            if ($column === 'generada') continue;
            if ($settlement && in_array($column, ['data_pagament','forma_pagament','num_comanda'], true)) continue;
            if (!array_key_exists($column, $found)) throw new \DomainException('COMPAT_GESTIO_SCHEMA_MISMATCH');
            $actual = $found[$column];
            if ($column === 'import') {
                if (self::money($actual) === self::money($value)) continue;
            } elseif ($value === null ? $actual === null : (string) $actual === (string) $value) {
                continue;
            }
            throw new \DomainException('COMPAT_GESTIO_OWNED_ROW_DIVERGES');
        }
        return $found;
    }
}
