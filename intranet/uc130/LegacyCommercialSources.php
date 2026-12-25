<?php
declare(strict_types=1);

namespace Prisma\Intranet\Uc130;

use Closure;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use RuntimeException;
use Throwable;

require_once __DIR__ . '/../app/Uc130CommercialEditPolicy.php';

/**
 * Read-only adapters for the audited INTRA/WEB/SIF schemas. Connections may be
 * on separate servers. No SQL in this adapter mutates enrolments or fiscal data.
 * The supplied company authorizer must re-read the authenticated principal's
 * roles/scope. The optional fence is an owner-supplied protocol, never a local
 * advisory lock pretending to protect remote payment writers.
 */
final class LegacyCommercialSources implements CommercialSources
{
    private Closure $authorizeCompany;
    private ?Closure $confirmationFence;
    private bool $currentWebReads = false;

    public function __construct(
        private PDO $intranet,
        private PDO $web,
        private ?PDO $sif,
        callable $authorizeCompany,
        ?callable $confirmationFence = null
    ) {
        $this->authorizeCompany = Closure::fromCallable($authorizeCompany);
        $this->confirmationFence = $confirmationFence === null ? null : Closure::fromCallable($confirmationFence);
    }

    public function assertCompanyAccess(string $actor, string $company): void
    {
        $this->company($actor, $company);
    }

    public function companies(string $actor, string $query): array
    {
        $query = self::query($query);
        $rows = $this->many($this->intranet,
            "SELECT ID, CIF, RAO, ID_RESP FROM entitats WHERE RAO LIKE ? ESCAPE '!'
             AND CIF IS NOT NULL AND TRIM(CIF) <> '' AND RAO IS NOT NULL AND TRIM(RAO) <> ''
             ORDER BY RAO, ID LIMIT 10001",
            ['%' . self::like($query) . '%']);
        if (count($rows) > 10000) throw new RuntimeException('UC130_COMPANY_SCOPE_TOO_LARGE', 503);
        $result = [];
        foreach ($rows as $row) {
            $company = $this->companyRow($row);
            try { ($this->authorizeCompany)($actor, $company); }
            catch (RuntimeException $e) { if ($e->getCode() === 403) continue; throw $e; }
            $result[] = $company;
        }
        return $result;
    }

    public function enrollments(string $actor, string $company, string $query): array
    {
        $entity = $this->company($actor, $company);
        $query = self::query($query);
        // Existing individual enrolments may have no ENTITAT yet. Commercial
        // association does not rewrite this academic/fiscal source attribute.
        // An explicitly different company remains outside this selection scope.
        $rows = $this->many($this->web,
            "SELECT ID, NOM, COGNOMS, ANY, MES, CURS, IDPAG, A_PAGAR
             FROM inscripcions WHERE (BINARY ENTITAT = BINARY ? OR ENTITAT IS NULL OR TRIM(ENTITAT) = '')
             AND `INSC CURS` IN ('0','1')
             AND (CONCAT(NOM, ' ', COGNOMS) LIKE ? ESCAPE '!' OR CAST(ID AS CHAR) = ?)
             ORDER BY COGNOMS, NOM, ID LIMIT 51",
            [$entity['cif'], '%' . self::like($query) . '%', $query]);
        return array_map(static fn(array $row): array => [
            'id_insc' => self::positive($row['ID']),
            'display_name' => trim((string) $row['NOM'] . ' ' . (string) $row['COGNOMS']),
            'course_edition' => (string) $row['ANY'] . '/' . (string) $row['MES'] . '/' . (string) $row['CURS'],
            'origin_idpag_reference' => (int) $row['IDPAG'] > 0 ? (string) $row['IDPAG'] : null,
            'web_amount_cents' => self::cents($row['A_PAGAR']),
        ], array_slice($rows, 0, 50));
    }

    public function quote(string $actor, string $company, array $enrollmentIds, array $agreements): array
    {
        $entity = $this->company($actor, $company);
        $ids = self::ids($enrollmentIds);
        if ($ids === []) throw new RuntimeException('UC130_MEMBERS_REQUIRED', 422);
        $enrollments = $this->scopedEnrollments($entity, $ids, true);
        $editions = [];
        $counts = [];
        $enrollmentEdition = [];
        foreach ($enrollments as $row) {
            // Resolve each actual aula/edition before counting. Two records
            // sharing ANY/MES/CURS may have different ID_CURS and ID_PREU.
            $course = $this->course($row);
            $key = (string) $course['ID_CURS'];
            $editions[$key] = $course;
            $enrollmentEdition[(int) $row['ID']] = $key;
            $counts[$key] = ($counts[$key] ?? 0) + 1;
        }
        $tariffs = [];
        foreach ($editions as $key => $course) $tariffs[$key] = $this->tariff($course, $counts[$key]);
        $lines = [];
        foreach ($enrollments as $row) {
            $id = self::positive($row['ID']);
            $key = $enrollmentEdition[$id];
            $tariff = $tariffs[$key];
            $agreement = $agreements[$id] ?? $agreements[(string) $id] ?? null;
            if ($agreement !== null) $agreement = self::agreement($agreement);
            $candidate = $agreement === null ? $tariff['cents'] : $agreement['cents'];
            $line = [
                'id_insc' => $id,
                'display_name' => trim((string) $row['NOM'] . ' ' . (string) $row['COGNOMS']),
                'course_edition' => $row['ANY'] . '/' . $row['MES'] . '/' . $row['CURS'] . ' · ' . $key,
                'source_reference' => 'WEB:inscripcions:' . $id . '|curs:' . $editions[$key]['ID_CURS'],
                'tariff_version' => $tariff['version'],
                // For a new association this is a tariff-derived baseline,
                // NEVER A_PAGAR. The service overlays effective commercial
                // values for members already stored in the group version.
                'current_cents' => $candidate,
                'candidate_cents' => $candidate,
                'suggested_cents' => $tariff['cents'],
                'price_basis' => $agreement === null ? 'tariff' : 'agreed',
                'fiscal_coverage' => 'unknown',
                'origin_idpag_reference' => (int) $row['IDPAG'] > 0 ? (string) $row['IDPAG'] : null,
                'web_amount_cents' => self::cents($row['A_PAGAR']),
            ];
            if ($agreement !== null) $line['agreement'] = $agreement;
            $lines[] = $line;
        }
        // MySQL JSON normalizes object-key order. Hash semantic values, not
        // insertion order, so a saved agreement can be confirmed unchanged.
        return ['lines' => $lines, 'source_hash' => CommercialValue::hash($lines)];
    }

    public function coverage(string $actor, string $company, array $enrollmentIds, bool $previouslyLocked): array
    {
        $entity = $this->company($actor, $company);
        $ids = self::ids($enrollmentIds, 5000);
        if ($previouslyLocked) return $this->coverageResult('LOCKED', false, 'FIRST_CONFIRMED_RECEIPT');
        if ($ids === []) return $this->coverageResult('EDITABLE', true, 'NO_EFFECTIVE_MEMBERS');
        if ($this->sif === null) return $this->coverageResult('REVIEW', false, 'SIF_UNAVAILABLE');
        $knownConfirmed = false;
        try {
            // Historical members remain in the scope even after academic
            // withdrawal; only company ownership, not eligibility, is checked.
            $rows = $this->scopedEnrollments($entity, $ids, false);
            $observations = [];
            $obligations = [];
            $invoices = [];
            $hasFiscalDocuments = false;
            foreach ($rows as $enrollment) {
                $id = self::positive($enrollment['ID']);
                $result = $this->enrollmentCoverage($id, (int) $enrollment['IDPAG']);
                $knownConfirmed = $knownConfirmed || $result['state'] === 'CONFIRMED';
                $observations[] = ['id_insc' => $id, 'state' => $result['state']];
                $obligations[] = ['id_insc' => $id, 'state' => $result['state'], 'has_invoices' => $result['has_invoices']];
                $hasFiscalDocuments = $hasFiscalDocuments || $result['has_invoices'];
                foreach ($result['invoices'] as $invoice) $invoices[$invoice['uuid']] = $invoice;
            }
            $decision = \Uc130CommercialEditPolicy::evaluate($ids, $observations, true, false);
            if ($decision['state'] === 'EDITABLE' && $hasFiscalDocuments) {
                $decision = $this->coverageResult('REVIEW', false, 'EXISTING_FISCAL_DOCUMENT_REQUIRES_OWNER');
            }
            $decision['invoices'] = array_values($invoices);
            $decision['obligations'] = $obligations;
            $decision['observed_at'] = gmdate('Y-m-d\TH:i:s\Z');
            // Invoice-level balances are displayed per invoice. A multi-member
            // invoice must not be counted once per member as group fiscal debt.
            $decision['authoritative_balance_cents'] = null;
            $decision['balance_verified'] = false;
            return $decision;
        } catch (Throwable $error) {
            if ((int) $error->getCode() === 403) throw $error;
            if ($knownConfirmed) return $this->coverageResult('LOCKED', false, 'FIRST_CONFIRMED_RECEIPT');
            return $this->coverageResult('REVIEW', false, 'SIF_COVERAGE_INCOMPLETE');
        }
    }

    public function withConfirmationFence(string $actor, string $company, array $ids, callable $operation): mixed
    {
        $this->company($actor, $company);
        $ids = self::ids($ids, 5000);
        if ($this->confirmationFence === null) {
            // Neither a fresh SELECT nor an INTRA/WEB GET_LOCK prevents a SIF
            // writer from accepting the first receipt between read and COMMIT.
            throw new RuntimeException('UC130_PAYMENT_FENCE_UNAVAILABLE', 503);
        }
        return ($this->confirmationFence)($actor, $company, $ids, function()use($operation):mixed {
            $previous=$this->currentWebReads;$this->currentWebReads=true;
            try { return $operation(); }
            finally { $this->currentWebReads=$previous; }
        });
    }

    /** Existing owner routes re-authorize each delegated operation themselves. */
    public function paymentContext(string $actor, string $company, array $ids, array $commercialContext = []): array
    {
        $entity = $this->company($actor, $company);
        $ids = self::ids($ids);
        $this->scopedEnrollments($entity, $ids, false);
        $coverage = $this->coverage($actor, $company, $ids, false);
        $collectible = [];
        foreach ($coverage['obligations'] ?? [] as $obligation) {
            if (($obligation['has_invoices'] ?? false) === true) $collectible[(int) $obligation['id_insc']] = true;
        }
        $links = [];
        foreach ($ids as $id) {
            // The old WEB amount is not the newly confirmed UC130 commercial
            // snapshot. Until the owner verifies that snapshot, only existing
            // invoice obligations may be sent to its payment continuation.
            if (!isset($collectible[$id])) continue;
            $links[] = ['id_insc' => $id, 'label' => 'Consultar enllaç d’obligació existent · matrícula ' . $id,
                'url' => '/enllac-pagament-curs.php?idInsc=' . $id, 'owner' => 'UC-106/112'];
        }
        $links[] = ['label' => 'Transferència i cobrament manual', 'url' => '/alumnes/pagaments/', 'owner' => 'UC-023'];
        return ['coverage' => $coverage, 'links' => $links, 'payment_authorized' => false,
            'commercial_snapshot' => $commercialContext, 'owner_snapshot_verified' => false,
            'notice' => 'Cada operació es revalida al circuit econòmic propietari; un receptor fiscal per pagament. '
                . 'Un nou preu UC-130 encara requereix que el propietari econòmic verifiqui la versió comercial abans de generar el cobrament.'];
    }

    private function company(string $actor, string $reference): array
    {
        if ($actor === '' || !preg_match('/^[1-9][0-9]{0,9}$/D', $reference)) {
            throw new RuntimeException('UC130_COMPANY_INVALID', 422);
        }
        $rows = $this->many($this->intranet, 'SELECT ID, CIF, RAO, ID_RESP FROM entitats WHERE ID = ? LIMIT 2', [$reference]);
        if (count($rows) !== 1) throw new RuntimeException('UC130_COMPANY_NOT_FOUND', 404);
        $company = $this->companyRow($rows[0]);
        ($this->authorizeCompany)($actor, $company);
        return $company;
    }

    private function companyRow(array $row): array
    {
        $cif = trim((string) ($row['CIF'] ?? ''));
        $label = trim((string) ($row['RAO'] ?? ''));
        if ($cif === '' || $label === '') throw new RuntimeException('UC130_COMPANY_SOURCE_INCOMPLETE', 503);
        return ['id' => (string) self::positive($row['ID']), 'reference' => (string) $row['ID'],
            'label' => $label, 'cif' => $cif, 'responsible_reference' => (string) ($row['ID_RESP'] ?? '')];
    }

    private function scopedEnrollments(array $company, array $ids, bool $eligible): array
    {
        if ($ids === []) return [];
        $sql = "SELECT ID, NOM, COGNOMS, ANY, MES, CURS, Grup, IDPAG, A_PAGAR, `INSC CURS`, DATA_BAIXA
            FROM inscripcions WHERE (BINARY ENTITAT = BINARY ? OR ENTITAT IS NULL OR TRIM(ENTITAT) = '') AND ID IN (" . self::marks($ids) . ')';
        if ($eligible) $sql .= " AND `INSC CURS` IN ('0','1') AND DATA_BAIXA IS NULL";
        $sql .= ' ORDER BY ID';
        $rows = $this->many($this->web, $sql, array_merge([$company['cif']], $ids));
        if (count($rows) !== count($ids)) throw new RuntimeException('UC130_ENROLLMENT_SCOPE_OR_ELIGIBILITY', 422);
        return $rows;
    }

    private function course(array $enrollment): array
    {
        $rows = $this->many($this->web,
            'SELECT c.ID_CURS, c.ANY, c.MES, c.CURS, c.ID_PREU, c.HORES, c.ESTAT, c.ANTIBUG
             FROM curs c LEFT JOIN aula a ON a.ID_AULA = c.ID_AULA
             WHERE c.ANY = ? AND c.MES = ? AND c.CURS = ?
             AND (a.AULA = ? OR c.ID_AULA IS NULL) ORDER BY c.ID_CURS LIMIT 2',
            [$enrollment['ANY'], $enrollment['MES'], $enrollment['CURS'], $enrollment['Grup']]);
        if (count($rows) !== 1 || !in_array((string) $rows[0]['ESTAT'], ['1', 'I'], true)) {
            throw new RuntimeException('UC130_EDITION_UNAVAILABLE_OR_AMBIGUOUS', 503);
        }
        return $rows[0];
    }

    private function tariff(array $course, int $count): array
    {
        $prices = $this->many($this->web,
            'SELECT ID, IMPORT, DATAI, DATAF FROM preu WHERE ID = ?
             AND (DATAI IS NULL OR DATAI <= CURRENT_TIMESTAMP)
             AND (DATAF IS NULL OR DATAF >= CURRENT_TIMESTAMP) LIMIT 2', [$course['ID_PREU']]);
        if (count($prices) !== 1) throw new RuntimeException('UC130_TARIFF_UNAVAILABLE', 503);
        // Established UC091/UC118 lookup is by this exact edition's ID_PREU.
        // MES/CURS also exist in the table but no precedence between their
        // legacy selectors is established; do not invent a fallback policy.
        $tiers = $this->many($this->web,
            'SELECT ID, NUM_ALUMN_MIN, NUM_ALUMN_MAX, MES, CURS, PREU, DATAI, DATAF
             FROM descomptes_grup WHERE ID_PREU = ?
             AND DATAI <= CURRENT_TIMESTAMP AND (DATAF IS NULL OR DATAF >= CURRENT_TIMESTAMP)
             ORDER BY NUM_ALUMN_MIN, ID',
            [$course['ID_PREU']]);
        $matched = [];
        $lastMax = -1;
        foreach ($tiers as $tier) {
            $min = filter_var($tier['NUM_ALUMN_MIN'], FILTER_VALIDATE_INT);
            $rawMax = $tier['NUM_ALUMN_MAX'];
            $max = ($rawMax === null || (string) $rawMax === '0') ? PHP_INT_MAX : filter_var($rawMax, FILTER_VALIDATE_INT);
            if ($min === false || $min < 1 || $max === false || $max < $min || $min <= $lastMax) {
                throw new RuntimeException('UC130_TARIFF_TIERS_AMBIGUOUS', 503);
            }
            self::cents($tier['PREU']);
            $lastMax = $max;
            if ($min <= $count && $count <= $max) $matched[] = $tier;
        }
        if (count($matched) > 1) throw new RuntimeException('UC130_TARIFF_TIERS_AMBIGUOUS', 503);
        $price = count($matched) === 1 ? $matched[0]['PREU'] : $prices[0]['IMPORT'];
        return ['cents' => self::cents($price), 'version' => hash('sha256', json_encode(
            ['course' => $course, 'price' => $prices, 'tiers' => $tiers, 'count' => $count], JSON_THROW_ON_ERROR))];
    }

    private function enrollmentCoverage(int $id, int $idpag): array
    {
        $invoices = $this->many($this->sif,
            "SELECT DISTINCT f.UUID_FACTURA, f.TOTAL, f.ESTAT_FACTURA
             FROM factura f WHERE f.UUID_FACTURA IN (
                SELECT UUID_FACTURA FROM fact_rels WHERE SOURCE_TYPE IN ('INSCRIPCIO','ENROLLMENT') AND SOURCE_ID = ?
                UNION SELECT UUID_FACTURA FROM factura_linia WHERE SOURCE_TYPE IN ('INSCRIPCIO','ENROLLMENT') AND SOURCE_ID = ?)",
            [(string) $id, (string) $id]);
        $confirmed = false;
        $uncertain = false;
        $pending = false;
        $displayInvoices = [];
        foreach ($invoices as $invoice) {
            $allocations = $this->many($this->sif,
                'SELECT p.TIPUS_MOVIMENT, p.ESTAT, pa.IMPORT_ASSIGNAT FROM payment_allocation pa
                 JOIN payment_transaction p ON p.UUID_PAYMENT = pa.UUID_PAYMENT WHERE pa.UUID_FACTURA = ?', [$invoice['UUID_FACTURA']]);
            $paid = 0;
            foreach ($allocations as $allocation) {
                $amount = self::cents($allocation['IMPORT_ASSIGNAT']);
                if ($allocation['ESTAT'] === 'CONFIRMED' && in_array($allocation['TIPUS_MOVIMENT'], ['CHARGE','COMPENSATION'], true)) {
                    $confirmed = $confirmed || $amount > 0;
                    $paid += $amount;
                } elseif ($allocation['ESTAT'] === 'CONFIRMED' && $allocation['TIPUS_MOVIMENT'] === 'REFUND') {
                    $paid -= $amount;
                } elseif (!in_array($allocation['ESTAT'], ['CANCELLED','FAILED'], true)) $uncertain = true;
            }
            $displayInvoices[] = ['uuid' => (string) $invoice['UUID_FACTURA'], 'status' => (string) $invoice['ESTAT_FACTURA'],
                'total_cents' => self::cents($invoice['TOTAL']), 'allocated_net_cents' => $paid];
        }
        // Inspect all historical payment scopes, not only today's WEB IDPAG.
        // The exact enrollment source and immutable GRUP/PACK snapshot also
        // find attempts created under a different historic payment identifier.
        // EXPIRES_AT is intentionally not an exclusion: expiry alone does not
        // revoke a bank attempt or rule out a late approved callback.
        $intents = $this->many($this->sif,
            "SELECT i.UUID_INTENT, i.DS_ORDER, i.IDPAG, i.SOURCE_TYPE, i.SOURCE_ID,
                    i.SNAPSHOT_JSON, i.STATUS, i.EXPIRES_AT
             FROM redsys_payment_intent i WHERE i.IDPAG = ?
                OR i.IDPAG IN (SELECT IDPAG FROM fact_rels
                   WHERE SOURCE_TYPE IN ('INSCRIPCIO','ENROLLMENT') AND SOURCE_ID = ? AND IDPAG IS NOT NULL)
                OR (i.SOURCE_TYPE IN ('CURS','USOC_ALUMNE') AND i.SOURCE_ID = ?)
                OR (i.SOURCE_TYPE = 'CURS_PAYMENT' AND i.SOURCE_ID LIKE CONCAT('ID_INSC:', ?, '|IDPAG:%'))
                OR (i.SOURCE_TYPE IN ('GRUP','PACK') AND
                    (JSON_CONTAINS(JSON_EXTRACT(i.SNAPSHOT_JSON, '$.items[*].inscription.ID'), CAST(? AS JSON)) = 1
                     OR JSON_CONTAINS(JSON_EXTRACT(i.SNAPSHOT_JSON, '$.items[*].inscription.ID'), CAST(? AS JSON)) = 1))
             ORDER BY i.UUID_INTENT",
            [$idpag > 0 ? $idpag : null, (string) $id, (string) $id, (string) $id, (string) $id, json_encode((string) $id, JSON_THROW_ON_ERROR)]);
        foreach ($intents as $intent) {
            if (($intent['STATUS'] ?? null) === 'PENDING') $pending = true;
            elseif (($intent['STATUS'] ?? null) === 'CANCELLED' && $this->verifiedRetirement($intent)) continue;
            else $uncertain = true;
        }
        if ($idpag > 0) {
            // An approved callback without a committed attributed receipt is
            // uncertain, never unpaid. IDPAG alone never labels this member paid.
            $notifications = $this->many($this->sif,
                'SELECT n.STATUS, n.SIGNATURE_VALID, n.RESPONSE_CODE, q.STATUS AS QUEUE_STATUS
                 FROM redsys_notifications n LEFT JOIN redsys_callback_queue q ON q.NOTIFICATION_ID = n.ID
                 WHERE n.IDPAG = ?', [$idpag]);
            foreach ($notifications as $notice) {
                $approved = (int) $notice['SIGNATURE_VALID'] === 1 && preg_match('/^[0-9]{1,4}$/D', (string) $notice['RESPONSE_CODE'])
                    && (int) $notice['RESPONSE_CODE'] < 100;
                if ($approved && !$confirmed) $uncertain = true;
                if (in_array($notice['QUEUE_STATUS'], ['QUEUED','PROCESSING','FAILED','RETRY'], true)) $uncertain = true;
            }
        }
        $orders = [];
        foreach ($intents as $intent) {
            $order = $intent['DS_ORDER'] ?? null;
            if (!is_string($order) || $order === '' || strlen($order) > 40) { $uncertain = true; continue; }
            $orders[$order] = $order;
        }
        $paymentWhere = 'p.IDPAG = ?';
        $paymentArgs = [$idpag > 0 ? $idpag : null];
        if ($orders !== []) {
            $paymentWhere .= ' OR BINARY p.DS_ORDER IN (' . self::marks($orders) . ')';
            $paymentArgs = array_merge($paymentArgs, array_values($orders));
        }
        $payments = $this->many($this->sif,
            "SELECT p.UUID_PAYMENT, i.SOURCE_TYPE, i.SOURCE_ID, i.SNAPSHOT_JSON
             FROM payment_transaction p LEFT JOIN redsys_payment_intent i ON BINARY i.DS_ORDER = BINARY p.DS_ORDER
             WHERE (" . $paymentWhere . ") AND p.ESTAT = 'CONFIRMED'
             AND p.TIPUS_MOVIMENT IN ('CHARGE','COMPENSATION') AND p.IMPORT > 0", $paymentArgs);
        foreach ($payments as $payment) {
            if (self::receiptMatchesEnrollment($payment, $id)) $confirmed = true;
            elseif (!$confirmed) $uncertain = true;
        }
        return ['state' => $confirmed ? 'CONFIRMED' : ($uncertain ? 'UNCERTAIN' : ($pending ? 'PENDING' : 'NONE')),
            'has_invoices' => $invoices !== [], 'invoices' => $displayInvoices];
    }

    /** Mirror the existing owner's verified-retirement identity checks. */
    private function verifiedRetirement(array $intent): bool
    {
        try {
            $rows = $this->many($this->sif,
                'SELECT r.UUID_INTENT FROM redsys_verified_intent_retirement r
                 WHERE r.UUID_INTENT = ? AND BINARY r.DS_ORDER = BINARY ? AND r.IDPAG = ?
                   AND r.SOURCE_TYPE = ? AND r.SOURCE_ID = ? AND r.SNAPSHOT_SHA256 = ? LIMIT 2',
                [$intent['UUID_INTENT'], $intent['DS_ORDER'], $intent['IDPAG'], $intent['SOURCE_TYPE'],
                 $intent['SOURCE_ID'], hash('sha256', (string) $intent['SNAPSHOT_JSON'])]);
            return count($rows) === 1;
        } catch (\PDOException $error) {
            // This additive owner ledger is optional until deployed. Its
            // absence never converts an old CANCELLED marker into permission.
            if (($error->errorInfo[0] ?? '') === '42S02' && (int) ($error->errorInfo[1] ?? 0) === 1146) return false;
            throw $error;
        }
    }

    private function coverageResult(string $state, bool $editable, string $reason): array
    {
        return ['state' => $state, 'can_edit' => $editable, 'reason' => $reason,
            'http_status' => $state === 'LOCKED' ? 409 : ($state === 'REVIEW' ? 503 : 200),
            'invoices' => [], 'authoritative_balance_cents' => null, 'balance_verified' => false];
    }

    private static function receiptMatchesEnrollment(array $payment, int $id): bool
    {
        $type = $payment['SOURCE_TYPE'] ?? null;
        if (in_array($type, ['CURS', 'USOC_ALUMNE'], true)) return (string) ($payment['SOURCE_ID'] ?? '') === (string) $id;
        if ($type === 'CURS_PAYMENT') {
            return preg_match('/^ID_INSC:([1-9][0-9]*)\|IDPAG:[1-9][0-9]*(?:\|PAID_BEFORE:[0-9]+)?$/D',
                (string) ($payment['SOURCE_ID'] ?? ''), $match) === 1 && $match[1] === (string) $id;
        }
        if (!in_array($type, ['GRUP', 'PACK'], true)) return false;
        $json = $payment['SNAPSHOT_JSON'] ?? null;
        if (!is_string($json) || strlen($json) > 2097152) return false;
        try { $snapshot = json_decode($json, true, 64, JSON_THROW_ON_ERROR); }
        catch (Throwable) { return false; }
        if (!is_array($snapshot) || !is_array($snapshot['items'] ?? null) || count($snapshot['items']) > 200) return false;
        foreach ($snapshot['items'] as $item) {
            if (is_array($item) && is_array($item['inscription'] ?? null)
                && (string) ($item['inscription']['ID'] ?? '') === (string) $id) return true;
        }
        return false;
    }

    private function many(PDO $db, string $sql, array $params): array
    {
        // Locking reads observe the current WEB rows after waiting for the
        // fence, even if an earlier RR metadata read created an MVCC view.
        if ($db === $this->web && $this->currentWebReads) $sql .= ' FOR UPDATE';
        $stmt = $db->prepare($sql);
        if (!$stmt || !$stmt->execute($params)) throw new RuntimeException('UC130_SOURCE_UNAVAILABLE', 503);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    private static function ids(array $ids, int $limit = 200): array
    {
        if (!array_is_list($ids) || count($ids) > $limit) throw new RuntimeException('UC130_MEMBERS_INVALID', 422);
        $seen = [];
        foreach ($ids as $id) {
            if (!is_int($id) || $id < 1 || isset($seen[$id])) throw new RuntimeException('UC130_MEMBERS_INVALID', 422);
            $seen[$id] = true;
        }
        sort($ids, SORT_NUMERIC);
        return $ids;
    }

    private static function marks(array $ids): string { return implode(',', array_fill(0, count($ids), '?')); }
    private static function like(string $query): string { return strtr($query, ['!' => '!!', '%' => '!%', '_' => '!_']); }
    private static function query(string $query): string
    {
        if (strlen($query) > 120 || preg_match('/[\x00-\x1f\x7f]/', $query)) throw new RuntimeException('UC130_QUERY_INVALID', 422);
        return trim($query);
    }
    private static function positive(mixed $value): int
    {
        if ((!is_string($value) && !is_int($value)) || !preg_match('/^[1-9][0-9]{0,9}$/D', (string) $value)) {
            throw new RuntimeException('UC130_SOURCE_ID_INVALID', 503);
        }
        return (int) $value;
    }
    public static function cents(mixed $value): int
    {
        if ((!is_string($value) && !is_int($value)) || !preg_match('/^(\d{1,10})(?:\.(\d{1,2}))?$/D', (string) $value, $parts)) {
            throw new RuntimeException('UC130_SOURCE_MONEY_INVALID', 503);
        }
        $cents = (int) $parts[1] * 100 + (int) str_pad($parts[2] ?? '', 2, '0');
        if ($cents > 100000000000) throw new RuntimeException('UC130_SOURCE_MONEY_INVALID', 503);
        return $cents;
    }
    private static function agreement(mixed $value): array
    {
        if (!is_array($value) || !is_int($value['cents'] ?? null) || $value['cents'] < 0 || $value['cents'] > 100000000000
            || !is_string($value['reason'] ?? null) || trim($value['reason']) === '' || strlen($value['reason']) > 500
            || !is_string($value['actor'] ?? null) || $value['actor'] === '') throw new RuntimeException('UC130_AGREEMENT_INVALID', 422);
        try {
            $from = new DateTimeImmutable($value['valid_from'], new DateTimeZone('UTC'));
            $until = new DateTimeImmutable($value['valid_until'], new DateTimeZone('UTC'));
            if ($until <= $from) throw new RuntimeException('invalid range');
        } catch (Throwable) { throw new RuntimeException('UC130_AGREEMENT_VALIDITY_INVALID', 422); }
        return $value;
    }
}
