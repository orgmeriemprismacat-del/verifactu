<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/ConnexioIntranet.php';
require_once dirname(__DIR__) . '/SifFiscalAuditAccess.php';

/** Minimal canonical account attestation; no password, contact or menu data is read. */
final class SifFiscalAuditBeneficiaryLookup
{
    public static function find(string $actor): array
    {
        if ($actor === '' || $actor !== trim($actor) || preg_match('//u', $actor) !== 1
            || preg_match('/\p{Cc}/u', $actor) || preg_match_all('/./us', $actor) > 120) {
            throw new InvalidArgumentException('Invalid beneficiary identity', 422);
        }
        $database = new ConnexioIntranet();
        try {
            $database->connectarBD();
            $statement = $database->prepare('SELECT USUARI, ROLS FROM usuaris WHERE USUARI = ?');
            if (!$statement->bind_param('s', $actor) || !$statement->execute() || !$statement->store_result()) {
                throw new RuntimeException('Beneficiary account lookup unavailable', 503);
            }
            if ($statement->num_rows !== 1) throw new RuntimeException('Beneficiary account unavailable', 403);
            $canonical = null; $rawRoles = null;
            if (!$statement->bind_result($canonical, $rawRoles) || $statement->fetch() !== true) {
                throw new RuntimeException('Beneficiary account lookup unavailable', 503);
            }
            // Exact comparison prevents a case/accent-insensitive collation from attesting another account.
            if (!is_string($canonical) || !hash_equals($actor, $canonical) || !is_string($rawRoles)) {
                throw new RuntimeException('Beneficiary account unavailable', 403);
            }
            $roles = SifFiscalAuditAccess::roles(explode('|', $rawRoles));
            if (count($roles) > 50 || array_intersect($roles,
                SifFiscalAuditAccess::configured('SIF_UC035_AUDITOR_READ_ROLES')) === []) {
                throw new RuntimeException('Beneficiary auditor role unavailable', 403);
            }
            return ['source' => 'INTRANET_ACCOUNT', 'actor_id' => $canonical, 'roles' => $roles];
        } catch (Throwable $error) {
            throw new RuntimeException('Beneficiary verification unavailable',
                in_array($error->getCode(), [403, 422], true) ? $error->getCode() : 503);
        } finally {
            $database->desconectarBD();
        }
    }
}
