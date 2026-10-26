<?php

declare(strict_types=1);

/**
 * Server-authoritative checkout guard for UC-015 packs.
 *
 * New pack enrollments carry a minimal commercial snapshot in OBSERVACIONS.
 * This gate rebuilds the checkout exclusively from legacy DB rows and rejects
 * mixed/incomplete snapshots instead of trusting browser prices or ordering.
 */
final class PackPaymentGate
{
    // The WEB pack writer allows no more than 2,000 course enrollments.
    // Read one sentinel extra row to detect incomplete/oversized snapshots.
    private const MAX_PACK_ENROLLMENTS = 2000;

    public static function assertCanPrepare(mysqli $db, array $post): array
    {
        // Source of truth is the SAME PAY browser origin predicate checked
        // again at the read-only bank return handoff. Reject foreign POSTs
        // before querying PACK rows or issuing any SIF/Redsys intent, even
        // when billing confirmation and return capability are flag-OFF.
        require_once __DIR__ . '/PayPackReturnContext.php';
        PayPackReturnContext::assertSameOriginPost();

        // PHP POST may contain arrays; never cast attacker-controlled arrays
        // into "Array" identifiers and continue to database queries.
        $submittedIdpag = $post['idPag'] ?? null;
        if (!is_string($submittedIdpag) && !is_int($submittedIdpag)) {
            throw new RuntimeException('PACK_PAYMENT_NOT_AVAILABLE', 409);
        }
        $idpagRaw = trim((string) $submittedIdpag);
        if (preg_match('/^[1-9][0-9]*$/D', $idpagRaw) !== 1
            || (string) (int) $idpagRaw !== $idpagRaw) {
            // Reject overlong/overflowing or noncanonical IDPAG before the
            // integer SQL bind; never silently coerce to PHP_INT_MAX.
            throw new RuntimeException('PACK_PAYMENT_NOT_AVAILABLE');
        }
        $idpag = (int) $idpagRaw;
        // The PAY browser sends plain text. Do not turn PHP array-valued
        // money/identity fields into "Array" or query members for a malformed
        // checkout. The actual prices still come exclusively from SIF/WEB.
        $submittedAmount = $post['importPagare'] ?? null;
        $submittedDocument = $post['dni'] ?? null;
        if (!is_string($submittedAmount) || strlen($submittedAmount) > 64
            || !is_string($submittedDocument) || strlen($submittedDocument) > 128) {
            throw new RuntimeException('PACK_PAYMENT_NOT_AVAILABLE', 409);
        }

        $stmt = $db->prepare(
            "SELECT i.ID, i.IDPAG, i.ANY, i.MES, i.CURS, i.NOM, i.COGNOMS, i.DNI,
                    i.CORREU, i.ADRECA, i.Codi_Postal, i.Poblacio, i.A_PAGAR,
                    i.PAGAMENT, i.FRACCIONAT, i.OBSERVACIONS, c.NOM_CURS
             FROM inscripcions i
             LEFT JOIN curs c ON c.ANY=i.ANY AND c.MES=i.MES AND c.CURS=i.CURS
             WHERE i.IDPAG=? AND i.TIPUS_INSC='P'
               AND i.`INSC CURS` IN ('0','1','M') LIMIT 2001"
        );
        if (!$stmt) {
            throw new RuntimeException('PACK_PAYMENT_NOT_AVAILABLE');
        }
        // IDPAG is a persistent integer sequence, never a floating-point amount.
        $stmt->bind_param('i', $idpag);
        $stmt->execute();
        $stmt->store_result();
        $expectedRows = (int) $stmt->num_rows;
        if ($expectedRows < 2 || $expectedRows > self::MAX_PACK_ENROLLMENTS) {
            $stmt->close();
            throw new RuntimeException('PACK_PAYMENT_NOT_AVAILABLE');
        }
        $stmt->bind_result(
            $rowId,
            $rowIdpag,
            $rowAny,
            $rowMes,
            $rowCurs,
            $rowNom,
            $rowCognoms,
            $rowDni,
            $rowCorreu,
            $rowAdreca,
            $rowCp,
            $rowPoblacio,
            $rowAPagar,
            $rowPagament,
            $rowFraccionat,
            $rowObservacions,
            $rowNomCurs
        );

        $rows = [];
        while (($fetchStatus = $stmt->fetch()) === true) {
            $rows[] = [
                'ID' => $rowId,
                'IDPAG' => $rowIdpag,
                'ANY' => $rowAny,
                'MES' => $rowMes,
                'CURS' => $rowCurs,
                'NOM' => $rowNom,
                'COGNOMS' => $rowCognoms,
                'DNI' => $rowDni,
                'CORREU' => $rowCorreu,
                'ADRECA' => $rowAdreca,
                'Codi_Postal' => $rowCp,
                'Poblacio' => $rowPoblacio,
                'A_PAGAR' => $rowAPagar,
                'PAGAMENT' => $rowPagament,
                'FRACCIONAT' => $rowFraccionat,
                'OBSERVACIONS' => $rowObservacions,
                'NOM_CURS' => $rowNomCurs,
            ];
        }
        // A failed or prematurely exhausted fetch must never turn a complete
        // commercial family into a chargeable subset of its inscriptions.
        if ($fetchStatus !== null || count($rows) !== $expectedRows) {
            $stmt->close();
            throw new RuntimeException('PACK_PAYMENT_NOT_AVAILABLE');
        }
        $stmt->close();

        $checkout = self::authorizeRows($rows, $post, $idpag);

        $stmtPack = $db->prepare(
            'SELECT TITOL, CODI FROM info_pack WHERE ID_PACK=? AND ESTAT=1'
        );
        if (!$stmtPack) {
            throw new RuntimeException('PACK_PAYMENT_NOT_AVAILABLE');
        }
        $packId = (int) $checkout['pack_id'];
        // ID_PACK is a canonical integer identifier, never a floating-point amount.
        $stmtPack->bind_param('i', $packId);
        $stmtPack->execute();
        $stmtPack->bind_result($packTitle, $packCode);
        if (!$stmtPack->fetch() || trim((string) $packTitle) === '') {
            $stmtPack->close();
            throw new RuntimeException('PACK_PAYMENT_NOT_AVAILABLE');
        }
        $stmtPack->close();

        $checkout['pack_title'] = (string) $packTitle;
        $checkout['pack_code'] = (string) $packCode;
        $checkout['snapshot']['pack']['TITOL'] = (string) $packTitle;
        $checkout['snapshot']['pack']['CODI'] = (string) $packCode;

        return $checkout;
    }

    /** Pure-ish policy over DB-fetched rows for deterministic tests. */
    public static function authorizeRows(array $rows, array $post, int $idpag): array
    {
        // The preflight and the pure policy must agree on complete membership.
        // Oversized batches may not be truncated into a payable subset.
        if (count($rows) < 2 || count($rows) > self::MAX_PACK_ENROLLMENTS) {
            throw new RuntimeException('PACK_PAYMENT_NOT_AVAILABLE');
        }
        $items = [];
        $pendingByInscription = [];
        $packId = null;
        $packTitle = null;
        $billing = null;
        $totalCents = 0;
        $paidCents = 0;
        $fraccionat = false;
        $ordinals = [];
        $inscriptionIds = [];
        $journalMode = null;
        $journalRequestId = null;
        $journalFingerprint = null;

        foreach ($rows as $row) {
            $memberId = $row['ID'] ?? null;
            if ((!is_int($memberId) && !is_string($memberId))
                || !preg_match('/^[1-9][0-9]*$/D', (string) $memberId)
                || (string) (int) $memberId !== (string) $memberId
                || isset($inscriptionIds[(string) $memberId])) {
                // A JOIN returning the same enrollment more than once must
                // never multiply its fiscal lines or grant PACK entitlement.
                throw new RuntimeException('PACK_PAYMENT_NOT_AVAILABLE');
            }
            $inscriptionIds[(string) $memberId] = true;
            $meta = self::metadata((string) ($row['OBSERVACIONS'] ?? ''));
            foreach (['PACK', 'PACK_ORDINAL', 'PACK_BASE', 'PACK_DISCOUNT', 'PACK_DISCOUNT_PCT', 'PACK_TOTAL'] as $key) {
                if (!array_key_exists($key, $meta)) {
                    throw new RuntimeException('PACK_SNAPSHOT_NOT_READY');
                }
            }
            // The current WEB enrollment writer journals one UUIDv4 RID and
            // a SHA-256 RH1 in EVERY inscription of a single PACK batch.
            // Older commercial snapshots may have neither; never invent or
            // backfill it. Mixed evidence or two different requests sharing
            // an IDPAG cannot be combined into a new signed PAY/SIF intent.
            $hasRequestId = array_key_exists('RID', $meta);
            $hasFingerprint = array_key_exists('RH1', $meta);
            if ($hasRequestId !== $hasFingerprint
                || ($journalMode !== null && $journalMode !== $hasRequestId)) {
                throw new RuntimeException('PACK_SNAPSHOT_NOT_READY');
            }
            $journalMode = $hasRequestId;
            if ($hasRequestId) {
                $requestId = strtolower($meta['RID']);
                $fingerprint = strtolower($meta['RH1']);
                if (preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D', $requestId) !== 1
                    || preg_match('/^[a-f0-9]{64}$/D', $fingerprint) !== 1
                    || ($journalRequestId !== null && !hash_equals($journalRequestId, $requestId))
                    || ($journalFingerprint !== null && !hash_equals($journalFingerprint, $fingerprint))) {
                    throw new RuntimeException('PACK_SNAPSHOT_NOT_READY');
                }
                $journalRequestId = $requestId;
                $journalFingerprint = $fingerprint;
            }

            $rowPackId = self::positiveInt($meta['PACK'], true);
            if ($packId === null) {
                $packId = $rowPackId;
            } elseif ($packId !== $rowPackId) {
                throw new RuntimeException('PACK_PAYMENT_NOT_AVAILABLE');
            }

            $ordinal = self::positiveInt($meta['PACK_ORDINAL']);
            if (isset($ordinals[$ordinal])) {
                throw new RuntimeException('PACK_PAYMENT_NOT_AVAILABLE');
            }
            $ordinals[$ordinal] = true;

            $base = self::cents($meta['PACK_BASE']);
            $discount = self::cents($meta['PACK_DISCOUNT']);
            $total = self::cents($meta['PACK_TOTAL']);
            $discountPctCents = self::cents($meta['PACK_DISCOUNT_PCT']);
            if ($discountPctCents > 10000) {
                throw new RuntimeException('PACK_PAYMENT_NOT_AVAILABLE');
            }
            $discountPct = self::amount($discountPctCents);
            if ($base - $discount !== $total) {
                throw new RuntimeException('PACK_PAYMENT_NOT_AVAILABLE');
            }
            // PACK_DISCOUNT_PCT is a two-decimal *display* percentage. The
            // persisted PACK_DISCOUNT and PACK_TOTAL are authoritative cents.
            // Reconstruct only the descriptive percentage (same half-up rule
            // as PackEnrollmentMoneyAllocator), never cents from rounded %.
            // Values are bounded by cents() to <= 999999999999, so *10000
            // is safe on 64-bit PHP even for the maximum valid component.
            $roundedPercentHundredths = $base === 0 ? 0 : intdiv(
                $discount * 10000 + intdiv($base, 2), $base
            );
            if ($roundedPercentHundredths !== $discountPctCents) {
                throw new RuntimeException('PACK_PAYMENT_NOT_AVAILABLE');
            }

            $dbTotal = self::cents((string) ($row['A_PAGAR'] ?? ''));
            if ($dbTotal !== $total) {
                throw new RuntimeException('PACK_PAYMENT_NOT_AVAILABLE');
            }

            $rowIdpag = (int) ($row['IDPAG'] ?? 0);
            if ($rowIdpag !== $idpag) {
                throw new RuntimeException('PACK_PAYMENT_NOT_AVAILABLE');
            }

            $paid = self::cents((string) ($row['PAGAMENT'] ?? '0.00'));
            if ($paid < 0 || $paid > $total) {
                throw new RuntimeException('PACK_PAYMENT_NOT_AVAILABLE');
            }

            $currentBilling = [
                'name' => trim((string) ($row['NOM'] ?? '') . ' ' . (string) ($row['COGNOMS'] ?? '')),
                'nif' => trim((string) ($row['DNI'] ?? '')),
                'address' => trim((string) ($row['ADRECA'] ?? '')),
                'cp' => trim((string) ($row['Codi_Postal'] ?? '')),
                'city' => trim((string) ($row['Poblacio'] ?? '')),
                'email' => trim((string) ($row['CORREU'] ?? '')),
                'country' => 'ES',
            ];
            if ($currentBilling['name'] === '' || $currentBilling['nif'] === '') {
                throw new RuntimeException('PACK_PAYMENT_NOT_AVAILABLE');
            }
            if ($billing === null) {
                $billing = $currentBilling;
            } elseif ($billing !== $currentBilling) {
                throw new RuntimeException('PACK_PAYMENT_NOT_AVAILABLE');
            }

            $items[] = [
                'ordinal' => $ordinal,
                'inscription' => [
                    'ID' => (int) ($row['ID'] ?? 0),
                    'IDPAG' => $idpag,
                    'ANY' => (int) ($row['ANY'] ?? 0),
                    'MES' => (string) ($row['MES'] ?? ''),
                    'CURS' => (string) ($row['CURS'] ?? ''),
                    'NOM' => (string) ($row['NOM'] ?? ''),
                    'COGNOMS' => (string) ($row['COGNOMS'] ?? ''),
                    'DNI' => (string) ($row['DNI'] ?? ''),
                    'CORREU' => (string) ($row['CORREU'] ?? ''),
                    'ADRECA' => (string) ($row['ADRECA'] ?? ''),
                    'Codi_Postal' => (string) ($row['Codi_Postal'] ?? ''),
                    'Poblacio' => (string) ($row['Poblacio'] ?? ''),
                    'A_PAGAR' => self::amount($total),
                    'TOTAL' => self::amount($total),
                    'IMPORT_BASE' => self::amount($base),
                    'DESC_IMPORT' => self::amount($discount),
                    'DESC_PCT' => $discountPct,
                    'FRACCIONAT' => (int) ($row['FRACCIONAT'] ?? 0),
                    'OBSERVACIONS' => (string) ($row['OBSERVACIONS'] ?? ''),
                ],
                'course' => [
                    'NOM_CURS' => trim((string) ($row['NOM_CURS'] ?? '')),
                ],
            ];

            if ($items[array_key_last($items)]['inscription']['ID'] <= 0
                || $items[array_key_last($items)]['course']['NOM_CURS'] === ''
            ) {
                throw new RuntimeException('PACK_PAYMENT_NOT_AVAILABLE');
            }

            $pendingByInscription[(int)$memberId] = $total - $paid;
            $totalCents += $total;
            $paidCents += $paid;
            $fraccionat = $fraccionat || ((int) ($row['FRACCIONAT'] ?? 0) === 1);
        }

        $providedDocument = self::normalizeDocument(
            (string) ($post['dni'] ?? '')
        );
        $expectedDocument = self::normalizeDocument(
            (string) ($billing['nif'] ?? '')
        );
        if ($providedDocument === ''
            || $expectedDocument === ''
            || !hash_equals($expectedDocument, $providedDocument)
        ) {
            throw new RuntimeException('PACK_PAYMENT_IDENTITY_MISMATCH');
        }

        ksort($ordinals);
        $expectedOrdinal = 1;
        foreach (array_keys($ordinals) as $ordinal) {
            if ($ordinal !== $expectedOrdinal++) {
                throw new RuntimeException('PACK_PAYMENT_NOT_AVAILABLE');
            }
        }
        usort($items, static fn (array $a, array $b): int => $a['ordinal'] <=> $b['ordinal']);

        // An explicitly enabled DEV/TEST checkout may request another
        // fraction. WEB's paid projection is NOT the fiscal ledger: SIF must
        // compare it against its locked coverage before opening Redsys.
        // Defaults remain legacy full-charge only, including historical debt.
        // Match SIF's runtime environment allowlist, without importing SIF
        // services into WEB. Flags alone must not open this path in PRE/PROD.
        $environment = strtoupper(trim((string) (getenv('SIF_ENV') ?: '')));
        $fractionalCheckout = in_array($environment, ['TEST', 'TESTING', 'DEV', 'DEVELOPMENT'], true)
            && (getenv('SIF_REDSYS_PACK_FRACTION_CHECKOUT_ENABLED') === '1')
            && (getenv('SIF_SHARED_RECEIPT_ATOMIC_ENABLED') === '1')
            && (getenv('SIF_REDSYS_PACK_BILLING_CONFIRM_ENABLED') === '1');
        $recipientCheckout = in_array($environment, ['TEST','TESTING','DEV','DEVELOPMENT'], true)
            && getenv('SIF_UC088_RECIPIENT_CHECKOUT_ENABLED') === '1'
            && getenv('SIF_SHARED_RECEIPT_ATOMIC_ENABLED') === '1'
            && getenv('SIF_REDSYS_PACK_BILLING_CONFIRM_ENABLED') === '1';
        $fractionalCheckout = $fractionalCheckout || $recipientCheckout;
        $selectedIds = array_keys(array_filter($pendingByInscription, static fn(int $pending):bool=>$pending>0));
        if ($recipientCheckout && ($post['uc088_choose']??null)==='1' && !array_key_exists('pack_selected_ids',$post)) {
            throw new RuntimeException('PACK_PAYMENT_NOT_AVAILABLE');
        }
        if (array_key_exists('pack_selected_ids', $post)) {
            if (!$recipientCheckout || !is_array($post['pack_selected_ids']) || !array_is_list($post['pack_selected_ids'])
                || $post['pack_selected_ids'] === []) throw new RuntimeException('PACK_PAYMENT_NOT_AVAILABLE');
            $selected=[];
            foreach($post['pack_selected_ids'] as $raw) {
                if ((!is_int($raw)&&!is_string($raw)) || preg_match('/^[1-9][0-9]*$/D',(string)$raw)!==1
                    || (string)(int)$raw!==(string)$raw || !array_key_exists((int)$raw,$pendingByInscription)
                    || isset($selected[(int)$raw])) throw new RuntimeException('PACK_PAYMENT_NOT_AVAILABLE');
                $selected[(int)$raw]=true;
            }
            $selectedIds=array_keys($selected);
        }
        sort($selectedIds,SORT_NUMERIC);
        if ($paidCents !== 0 && !$fractionalCheckout) {
            throw new RuntimeException('PACK_PARTIAL_REQUIRES_RECONCILIATION');
        }

        $pendingCents = $totalCents - $paidCents;
        if ($pendingCents <= 0) {
            throw new RuntimeException('PACK_PAYMENT_NOT_AVAILABLE');
        }

        if (array_key_exists('uc088_pay_selected_total', $post)
            && (!$recipientCheckout || $post['uc088_pay_selected_total'] !== '1')) {
            throw new RuntimeException('PACK_PAYMENT_NOT_AVAILABLE');
        }
        $requestedRaw = isset($post['uc088_pay_selected_total'])
            ? self::amount(array_sum(array_intersect_key($pendingByInscription, array_fill_keys($selectedIds, true))))
            : trim(str_replace(',', '.', (string) ($post['importPagare'] ?? '')));
        $requestedCents = self::cents($requestedRaw);
        if ($requestedCents <= 0 || $requestedCents > $pendingCents
            || (!$fractionalCheckout && $requestedCents !== $pendingCents)) {
            throw new RuntimeException('PACK_PAYMENT_NOT_AVAILABLE');
        }

        if ($recipientCheckout) {
            $selectedPending=0;$earlierPending=0;
            foreach($selectedIds as $id){
                if($pendingByInscription[$id]<=0 || $requestedCents<=$earlierPending)throw new RuntimeException('PACK_PAYMENT_NOT_AVAILABLE');
                $selectedPending+=$pendingByInscription[$id];$earlierPending=$selectedPending;
            }
            if ($requestedCents > $selectedPending) throw new RuntimeException('PACK_PAYMENT_NOT_AVAILABLE');
        }
        $checkout = [
            'idpag' => $idpag,
            'pack_id' => $packId,
            'source_type' => 'PACK',
            'source_id' => (string) $packId,
            'total_amount' => self::amount($totalCents),
            'already_paid_amount' => self::amount($paidCents),
            'pending_amount' => self::amount($pendingCents),
            'payment_amount' => self::amount($requestedCents),
            'fraccionat' => $fraccionat || $paidCents > 0 || $requestedCents < $pendingCents,
            'snapshot' => [
                'pack' => ['ID_PACK' => $packId, 'TITOL' => 'Pack ' . $packId],
                'billing' => $billing,
                'items' => $items,
                'payment' => [
                    'idpag' => $idpag,
                    'amount' => self::amount($requestedCents),
                ],
            ],
        ];
        if ($recipientCheckout) {
            $checkout['snapshot']['uc088_selection']=$selectedIds;
            $checkout['recipient_selection']=$selectedIds;
            $checkout['pending_by_inscription']=$pendingByInscription;
        }
        if ($fractionalCheckout) {
            // This projection is a consistency assertion, not authorization
            // to issue an invoice or proof that the money reached SIF.
            $checkout['snapshot']['legacy_paid_before'] = self::amount($paidCents);
            $checkout['snapshot']['legacy_pending_amount'] = self::amount($pendingCents);
        }
        return $checkout;
    }

    private static function metadata(string $observations): array
    {
        $result = [];
        // The canonical enrollment writer emits one value for each PACK field.
        // Do not silently accept a second, contradictory PACK|/PACK_TOTAL|
        // value and let the last token overwrite the commercial agreement.
        $immutableFields = [
            'PACK' => true, 'PACK_ORDINAL' => true, 'PACK_BASE' => true,
            'PACK_DISCOUNT' => true, 'PACK_DISCOUNT_PCT' => true,
            'PACK_TOTAL' => true, 'RID' => true, 'RH1' => true,
        ];
        foreach (preg_split('/\s+/', trim($observations)) ?: [] as $token) {
            $parts = explode('|', $token, 2);
            if (count($parts) === 2) {
                $key = strtoupper(trim($parts[0]));
                if (isset($immutableFields[$key]) && array_key_exists($key, $result)) {
                    throw new RuntimeException('PACK_SNAPSHOT_NOT_READY');
                }
                $result[$key] = trim($parts[1]);
            }
        }
        return $result;
    }

    private static function positiveInt(mixed $value, bool $legacyPackId = false): int
    {
        if (!is_string($value) && !is_int($value)) {
            throw new RuntimeException('PACK_PAYMENT_NOT_AVAILABLE');
        }
        $raw = (string) $value;
        // The legacy enrollment writer inserts ID_PACK as raw text with %s
        // after SQL numeric lookups, so PACK|0021 can exist legitimately.
        // Its value is still exactly 21, never an overflowing float alias.
        // PACK_ORDINAL comes from %d and must remain canonical.
        if ($legacyPackId) {
            if (preg_match('/^[0-9]+$/D', $raw) !== 1) {
                throw new RuntimeException('PACK_PAYMENT_NOT_AVAILABLE');
            }
            $raw = ltrim($raw, '0');
        }
        if (preg_match('/^[1-9][0-9]*$/D', $raw) !== 1
            || (string) (int) $raw !== $raw) {
            throw new RuntimeException('PACK_PAYMENT_NOT_AVAILABLE');
        }
        return (int) $raw;
    }

    private static function normalizeDocument(string $value): string
    {
        $normalized = strtoupper(trim($value));
        $normalized = preg_replace('/[^A-Z0-9]/', '', $normalized);

        return is_string($normalized) ? $normalized : '';
    }

    private static function cents(string $value): int
    {
        $value = trim(str_replace(',', '.', $value));
        if (!preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D', $value)) {
            throw new RuntimeException('PACK_PAYMENT_NOT_AVAILABLE');
        }
        [$euros, $decimal] = array_pad(explode('.', $value, 2), 2, '');
        return (int) $euros * 100 + (int) str_pad($decimal, 2, '0');
    }

    private static function amount(int $cents): string
    {
        return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}
