<?php

declare(strict_types=1);

/**
 * Server-authoritative checkout guard for Redsys group payments.
 *
 * The SIF cutover deliberately accepts only a fresh group obligation:
 * every group inscription must have PAGAMENT=0 and the requested charge
 * must equal the complete group total. Historical/partial groups remain
 * outside this path and require reconciliation.
 */
final class GroupPaymentGate
{
    public static function assertCanPrepare(mysqli $db, array $post): array
    {
        $idpagRaw = trim((string) ($post['idPag'] ?? ''));
        if ($idpagRaw === '' || !ctype_digit($idpagRaw) || (int) $idpagRaw <= 0) {
            throw new RuntimeException('GROUP_PAYMENT_NOT_AVAILABLE');
        }
        $idpag = (int) $idpagRaw;

        $stmt = $db->prepare(
            "SELECT i.ID, i.IDPAG, i.ANY, i.MES, i.CURS, i.`Grup`, i.TIPUS_INSC,
                    i.NOM, i.COGNOMS, i.DNI, i.CORREU, i.FACTURA_RELACIONADA,
                    i.A_PAGAR, i.PAGAMENT, i.FRACCIO, i.FRACCIONAT,
                    i.pag_observacions, c.NOM_CURS
             FROM inscripcions i
             INNER JOIN curs c
                ON c.ANY=i.ANY AND c.MES=i.MES AND c.CURS=i.CURS
             WHERE i.IDPAG=? AND i.TIPUS_INSC='G'
               AND i.`INSC CURS` IN ('0','1','M')
             ORDER BY i.ID"
        );
        if (!$stmt) {
            throw new RuntimeException('GROUP_PAYMENT_NOT_AVAILABLE');
        }
        $stmt->bind_param('d', $idpag);
        $stmt->execute();
        $stmt->store_result();
        $stmt->bind_result(
            $rowId,
            $rowIdpag,
            $rowAny,
            $rowMes,
            $rowCurs,
            $rowGroup,
            $rowType,
            $rowName,
            $rowSurname,
            $rowDni,
            $rowEmail,
            $rowRelatedInvoice,
            $rowAmount,
            $rowPaid,
            $rowFraction,
            $rowFractional,
            $rowPaymentObservations,
            $rowCourseTitle
        );

        $rows = [];
        while ($stmt->fetch()) {
            $rows[] = [
                'ID' => $rowId,
                'IDPAG' => $rowIdpag,
                'ANY' => $rowAny,
                'MES' => $rowMes,
                'CURS' => $rowCurs,
                'Grup' => $rowGroup,
                'TIPUS_INSC' => $rowType,
                'NOM' => $rowName,
                'COGNOMS' => $rowSurname,
                'DNI' => $rowDni,
                'CORREU' => $rowEmail,
                'FACTURA_RELACIONADA' => $rowRelatedInvoice,
                'A_PAGAR' => $rowAmount,
                'PAGAMENT' => $rowPaid,
                'FRACCIO' => $rowFraction,
                'FRACCIONAT' => $rowFractional,
                'pag_observacions' => $rowPaymentObservations,
                'NOM_CURS' => $rowCourseTitle,
            ];
        }
        $stmt->close();

        if ($rows === []) {
            throw new RuntimeException('GROUP_PAYMENT_NOT_AVAILABLE');
        }

        $stmtResponsible = $db->prepare(
            'SELECT NOM, COGNOMS, DNI, CORREU, ADRECA, Codi_Postal, Poblacio
             FROM respGrups
             WHERE IDPAG=?'
        );
        if (!$stmtResponsible) {
            throw new RuntimeException('GROUP_PAYMENT_NOT_AVAILABLE');
        }
        $stmtResponsible->bind_param('d', $idpag);
        $stmtResponsible->execute();
        $stmtResponsible->bind_result(
            $responsibleName,
            $responsibleSurname,
            $responsibleDni,
            $responsibleEmail,
            $responsibleAddress,
            $responsiblePostalCode,
            $responsibleCity
        );
        if (!$stmtResponsible->fetch()) {
            $stmtResponsible->close();
            throw new RuntimeException('GROUP_PAYMENT_NOT_AVAILABLE');
        }
        $stmtResponsible->close();

        return self::authorizeRows(
            $rows,
            [
                'NOM' => $responsibleName,
                'COGNOMS' => $responsibleSurname,
                'DNI' => $responsibleDni,
                'CORREU' => $responsibleEmail,
                'ADRECA' => $responsibleAddress,
                'Codi_Postal' => $responsiblePostalCode,
                'Poblacio' => $responsibleCity,
            ],
            $post,
            $idpag
        );
    }

    /** Pure policy over server-fetched rows for deterministic tests. */
    public static function authorizeRows(
        array $rows,
        array $responsible,
        array $post,
        int $idpag
    ): array {
        if ($idpag <= 0 || $rows === []) {
            throw new RuntimeException('GROUP_PAYMENT_NOT_AVAILABLE');
        }

        $billing = [
            'name' => trim(
                (string) ($responsible['NOM'] ?? '')
                . ' '
                . (string) ($responsible['COGNOMS'] ?? '')
            ),
            'nif' => trim((string) ($responsible['DNI'] ?? '')),
            'email' => trim((string) ($responsible['CORREU'] ?? '')),
            'address' => trim((string) ($responsible['ADRECA'] ?? '')),
            'cp' => trim((string) ($responsible['Codi_Postal'] ?? '')),
            'city' => trim((string) ($responsible['Poblacio'] ?? '')),
            'country' => 'ES',
        ];
        if ($billing['name'] === '' || $billing['nif'] === '' || $billing['email'] === '') {
            throw new RuntimeException('GROUP_PAYMENT_NOT_AVAILABLE');
        }

        $totalCents = 0;
        $paidCents = 0;
        $items = [];
        $ordinal = 1;

        foreach ($rows as $row) {
            if (!is_array($row)
                || (int) ($row['IDPAG'] ?? 0) !== $idpag
                || (string) ($row['TIPUS_INSC'] ?? '') !== 'G'
            ) {
                throw new RuntimeException('GROUP_PAYMENT_NOT_AVAILABLE');
            }

            $inscriptionId = (int) ($row['ID'] ?? 0);
            $year = (int) ($row['ANY'] ?? 0);
            $month = trim((string) ($row['MES'] ?? ''));
            $courseCode = trim((string) ($row['CURS'] ?? ''));
            $courseTitle = trim((string) ($row['NOM_CURS'] ?? ''));
            if ($inscriptionId <= 0
                || $year <= 0
                || $month === ''
                || $courseCode === ''
                || $courseTitle === ''
            ) {
                throw new RuntimeException('GROUP_PAYMENT_NOT_AVAILABLE');
            }

            $relatedInvoice = $row['FACTURA_RELACIONADA'] ?? null;
            if ($relatedInvoice !== null
                && trim((string) $relatedInvoice) !== ''
                && is_numeric($relatedInvoice)
                && (int) $relatedInvoice > 0
            ) {
                throw new RuntimeException('GROUP_REQUIRES_RECONCILIATION');
            }

            $amountCents = self::cents((string) ($row['A_PAGAR'] ?? ''));
            $rowPaidCents = self::cents((string) ($row['PAGAMENT'] ?? '0.00'));
            if ($amountCents <= 0 || $rowPaidCents < 0 || $rowPaidCents > $amountCents) {
                throw new RuntimeException('GROUP_PAYMENT_NOT_AVAILABLE');
            }

            $totalCents += $amountCents;
            $paidCents += $rowPaidCents;

            $items[] = [
                'ordinal' => $ordinal++,
                'inscription' => [
                    'ID' => $inscriptionId,
                    'IDPAG' => $idpag,
                    'ANY' => $year,
                    'MES' => $month,
                    'CURS' => $courseCode,
                    'Grup' => (string) ($row['Grup'] ?? ''),
                    'TIPUS_INSC' => 'G',
                    'NOM' => (string) ($row['NOM'] ?? ''),
                    'COGNOMS' => (string) ($row['COGNOMS'] ?? ''),
                    'DNI' => (string) ($row['DNI'] ?? ''),
                    'CORREU' => (string) ($row['CORREU'] ?? ''),
                    'FACTURA_RELACIONADA' => $row['FACTURA_RELACIONADA'] ?? null,
                    'A_PAGAR' => self::amount($amountCents),
                    'PAGAMENT' => self::amount($rowPaidCents),
                    'FRACCIO' => $row['FRACCIO'] ?? 0,
                    'FRACCIONAT' => $row['FRACCIONAT'] ?? 0,
                    'pag_observacions' => (string) ($row['pag_observacions'] ?? ''),
                ],
                'course' => [
                    'NOM_CURS' => $courseTitle,
                ],
            ];
        }

        // The current SIF group invoice builder emits the whole group obligation.
        // Never route a partially paid group through this full-invoice path.
        if ($paidCents !== 0) {
            throw new RuntimeException('GROUP_PARTIAL_REQUIRES_RECONCILIATION');
        }

        $requestedRaw = trim(str_replace(',', '.', (string) ($post['importPagare'] ?? '')));
        $requestedCents = self::cents($requestedRaw);
        if ($requestedCents <= 0 || $requestedCents !== $totalCents) {
            throw new RuntimeException('GROUP_PAYMENT_NOT_AVAILABLE');
        }

        return [
            'idpag' => $idpag,
            'source_type' => 'GRUP',
            'source_id' => (string) $idpag,
            'total_amount' => self::amount($totalCents),
            'already_paid_amount' => '0.00',
            'pending_amount' => self::amount($totalCents),
            'payment_amount' => self::amount($requestedCents),
            'snapshot' => [
                'responsible' => [
                    'NOM' => trim((string) ($responsible['NOM'] ?? '')),
                    'COGNOMS' => trim((string) ($responsible['COGNOMS'] ?? '')),
                    'DNI' => $billing['nif'],
                    'CORREU' => $billing['email'],
                    'ADRECA' => $billing['address'],
                    'Codi_Postal' => $billing['cp'],
                    'Poblacio' => $billing['city'],
                ],
                'billing' => $billing,
                'items' => $items,
                'payment' => [
                    'idpag' => $idpag,
                    'amount' => self::amount($requestedCents),
                ],
            ],
        ];
    }

    private static function cents(string $value): int
    {
        $value = trim(str_replace(',', '.', $value));
        if (!preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D', $value)) {
            throw new RuntimeException('GROUP_PAYMENT_NOT_AVAILABLE');
        }
        [$euros, $decimal] = array_pad(explode('.', $value, 2), 2, '');

        return (int) $euros * 100 + (int) str_pad($decimal, 2, '0');
    }

    private static function amount(int $cents): string
    {
        return intdiv($cents, 100)
            . '.'
            . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}
