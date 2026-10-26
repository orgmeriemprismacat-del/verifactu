<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

require_once __DIR__.'/SensitiveDiscountCheckoutProvenanceReader.php';

use Prisma\Sif\Exception\SifException;

/**
 * UC-116 fail-closed checkout preflight, shared by PAY and direct internal
 * callers. It is NOT the final writer/settlement transaction: the checkout
 * owner must still serialize payment creation and signed bank settlement.
 *
 * The presence of a UC116_DOC operation (including after reclassification to
 * tariff 0 or 1) mandates a complete private evidence lineage check. Old
 * documentary 5-8 enrollments without that lineage cannot be silently paid.
 * Regular course/Alumne PrisMa/USOC enrollments without UC116_DOC preserve
 * their existing checkout rules.
 */
final class DiscountEvidenceCheckoutProvenanceGuard
{
    public function verify(\PDO $sif, \PDO $web, array $enrollment): array
    {
        $id = filter_var($enrollment['ID'] ?? null, FILTER_VALIDATE_INT);
        $type = $enrollment['TIPUS_DESC'] ?? null;
        if (!is_int($id) || $id < 1 || !is_scalar($type)) {
            throw SifException::conflict('UC116 checkout enrollment identity is missing.');
        }
        $documentaryType = in_array((string) $type, ['5', '6', '7', '8'], true);
        $ownsSif = !$sif->inTransaction();
        if ($ownsSif) {
            $sif->beginTransaction();
        }
        $ownsWeb = false;
        try {
            $uc020b=(new SensitiveDiscountCheckoutProvenanceReader())->verifyIfPresent($sif,$web,$enrollment);
            if($uc020b!==null)return $uc020b;
            // SIF locks identify documentary origin even when WEB now says
            // TIPUS_DESC=0/1 after the manual denial and price projection.
            $q = $sif->prepare(
                "SELECT UUID_OPERATION FROM commercial_operation "
                . "WHERE SOURCE_TYPE='UC116_DOC' AND SOURCE_ID=? LIMIT 2 FOR UPDATE"
            );
            $q->execute([(string) $id]);
            $rows = $q->fetchAll(\PDO::FETCH_ASSOC);
            if (!is_array($rows) || count($rows) > 1) {
                throw SifException::conflict('UC116 checkout origin is ambiguous.');
            }
            if ($rows === []) {
                if ($documentaryType) {
                    throw SifException::conflict('UC116 documentary checkout has no verified origin.');
                }
                // A rejected documentary discount may have been reclassified
                // to ordinary/AP (0/1). Its WEB projection/acceptance journal
                // cannot be silently treated as a non-documentary purchase if
                // the corresponding UC116_DOC operation is absent in SIF.
                // Before UC116 WEB schema installation, established unrelated
                // checkouts keep their original behavior.
                if (in_array((string) $type, ['0', '1'], true)) {
                    $schema = $web->prepare(
                        "SELECT TABLE_NAME,ENGINE FROM information_schema.TABLES "
                        . "WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN "
                        . "('discount_documentary_projection','discount_documentary_acceptance')"
                    );
                    $schema->execute();
                    $tables = $schema->fetchAll(\PDO::FETCH_ASSOC);
                    if (!is_array($tables) || count($tables) > 2
                        || count($tables) === 1) {
                        throw SifException::conflict('UC116 WEB documentary schema is incomplete.');
                    }
                    if (count($tables) === 2) {
                        $engines = [];
                        foreach ($tables as $table) {
                            $name = (string) ($table['TABLE_NAME'] ?? '');
                            if (isset($engines[$name]) || !in_array($name, [
                                'discount_documentary_projection',
                                'discount_documentary_acceptance'
                            ], true)) {
                                throw SifException::conflict('UC116 WEB documentary schema is ambiguous.');
                            }
                            $engines[$name] = strtoupper((string) ($table['ENGINE'] ?? ''));
                        }
                        if (count($engines) !== 2
                            || in_array(false, array_map(
                                static fn(string $engine): bool => $engine === 'INNODB',
                                array_values($engines)
                            ), true)) {
                            throw SifException::conflict('UC116 WEB documentary schema is not transactional.');
                        }
                        $ownsWeb = !$web->inTransaction();
                        if ($ownsWeb) $web->beginTransaction();
                        foreach ([
                            'discount_documentary_projection',
                            'discount_documentary_acceptance'
                        ] as $table) {
                            // Identifiers are hardcoded, never browser-supplied.
                            $journal = $web->prepare(
                                "SELECT ID_INSC FROM {$table} WHERE ID_INSC=? LIMIT 2 FOR SHARE"
                            );
                            $journal->execute([$id]);
                            $records = $journal->fetchAll(\PDO::FETCH_ASSOC);
                            if (!is_array($records) || $records !== []) {
                                throw SifException::conflict(
                                    'UC116 WEB documentary journal has no matching SIF origin.'
                                );
                            }
                        }
                    }
                }
                return ['provenance' => 'NOT_DOCUMENTARY'];
            }
            if (!class_exists(DiscountEvidenceCheckoutProvenanceReader::class)) {
                throw SifException::unavailable('UC116 documentary reader is not installed.');
            }
            $ownsWeb = !$web->inTransaction();
            if ($ownsWeb) {
                $web->beginTransaction();
            }
            // Re-read the authoritative WEB enrollment in the same reader
            // transaction. PAY may have loaded the row before acquiring its
            // SIF source lock, so a stale browser/payment snapshot must not
            // validate an otherwise genuine documentary case.
            $snapshot = $web->prepare(
                'SELECT ID,IDPAG,DNI,CURS,`ANY`,MES,TIPUS_DESC,VALID_DESC,A_PAGAR,PAGAMENT '
                . 'FROM inscripcions WHERE ID=? LIMIT 2 FOR SHARE'
            );
            $snapshot->execute([$id]);
            $currentRows = $snapshot->fetchAll(\PDO::FETCH_ASSOC);
            if (!is_array($currentRows) || count($currentRows) !== 1) {
                throw SifException::conflict('UC116 WEB enrollment is missing or ambiguous.');
            }
            $current = $currentRows[0];
            foreach (['ID','IDPAG','DNI','CURS','ANY','MES','TIPUS_DESC',
                'VALID_DESC','A_PAGAR','PAGAMENT'] as $field) {
                if (!array_key_exists($field, $enrollment)
                    || !array_key_exists($field, $current)
                    || (string) $enrollment[$field] !== (string) $current[$field]) {
                    throw SifException::conflict('UC116 WEB enrollment changed before checkout.');
                }
            }
            $result = (new DiscountEvidenceCheckoutProvenanceReader())
                ->verify($sif, $web, $current);
            if (($result['provenance'] ?? null) !== 'UC116_VERIFIED') {
                throw SifException::conflict('UC116 documentary checkout is not verified.');
            }
            return $result;
        } finally {
            // Read-only WEB account never commits a business mutation here.
            if ($ownsWeb && $web->inTransaction()) {
                $web->rollBack();
            }
            if ($ownsSif && $sif->inTransaction()) {
                $sif->rollBack();
            }
        }
    }
}
