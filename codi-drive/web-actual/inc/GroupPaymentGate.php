<?php

declare(strict_types=1);

/**
 * Server-authoritative checkout guard for UC-016 group payments.
 *
 * The automatic SIF cutover only accepts a new group charge when the group has
 * no previous payment. Historical/partial groups remain on reconciliation so
 * the SIF never guesses how a previous amount was allocated across members.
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
            "SELECT i.ID, i.IDPAG, i.ANY, i.MES, i.CURS, i.Grup, i.NOM, i.COGNOMS,
                    i.DNI, i.CORREU, i.A_PAGAR, i.PAGAMENT, i.FACTURA_RELACIONADA,
                    c.NOM_CURS
             FROM inscripcions i
             INNER JOIN curs c ON c.ANY=i.ANY AND c.MES=i.MES AND c.CURS=i.CURS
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
            $rowGrup,
            $rowNom,
            $rowCognoms,
            $rowDni,
            $rowCorreu,
            $rowAPagar,
            $rowPagament,
            $rowFacturaRelacionada,
            $rowNomCurs
        );

        $rows = [];
        while ($stmt->fetch()) {
            $rows[] = [
                'ID' => $rowId,
                'IDPAG' => $rowIdpag,
                'ANY' => $rowAny,
                'MES' => $rowMes,
                'CURS' => $rowCurs,
                'Grup' => $rowGrup,
                'NOM' => $rowNom,
                'COGNOMS' => $rowCognoms,
                'DNI' => $rowDni,
                'CORREU' => $rowCorreu,
                'A_PAGAR' => $rowAPagar,
                'PAGAMENT' => $rowPagament,
                'FACTURA_RELACIONADA' => $rowFacturaRelacionada,
                'NOM_CURS' => $rowNomCurs,
            ];
        }
        $stmt->close();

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
            $respNom,
            $respCognoms,
            $respDni,
            $respCorreu,
            $respAdreca,
            $respCp,
            $respPoblacio
        );
        if (!$stmtResponsible->fetch()) {
            $stmtResponsible->close();
            throw new RuntimeException('GROUP_PAYMENT_NOT_AVAILABLE');
        }
        $responsible = [
            'NOM' => $respNom,
            'COGNOMS' => $respCognoms,
            'DNI' => $respDni,
            'CORREU' => $respCorreu,
            'ADRECA' => $respAdreca,
            'Codi_Postal' => $respCp,
            'Poblacio' => $respPoblacio,
        ];
        $stmtResponsible->close();

        return self::authorizeRows($rows, $responsible, $post, $idpag);
    }

    public static function authorizeRows(
        array $rows,
        array $responsible,
        array $post,
        int $idpag
    ): array {
        if ($rows === []) {
            throw new RuntimeException('GROUP_PAYMENT_NOT_AVAILABLE');
        }

        $billing = self::billing($responsible);
        $items = [];
        $totalCents = 0;
        $paidCents = 0;
        $ordinal = 1;

        foreach ($rows as $row) {
            $rowIdpag = (int) ($row['IDPAG'] ?? 0);
            if ($rowIdpag !== $idpag) {
                throw new RuntimeException('GROUP_PAYMENT_NOT_AVAILABLE');
            }

            $inscriptionId = self::positiveInt($row['ID'] ?? null);
            $total = self::cents((string) ($row['A_PAGAR'] ?? ''));
            $paid = self::cents((string) ($row['PAGAMENT'] ?? '0.00'));
            if ($total <= 0 || $paid < 0 || $paid > $total) {
                throw new RuntimeException('GROUP_PAYMENT_NOT_AVAILABLE');
            }

            $courseCode = trim((string) ($row['CURS'] ?? ''));
            $month = trim((string) ($row['MES'] ?? ''));
            $year = (int) ($row['ANY'] ?? 0);
            $courseTitle = trim((string) ($row['NOM_CURS'] ?? ''));
            $participantName = trim(
                (string) ($row['NOM'] ?? '') . ' ' . (string) ($row['COGNOMS'] ?? '')
            );
            $participantNif = trim((string) ($row['DNI'] ?? ''));
            if ($courseCode === '' || $month === '' || $year <= 0
                || $courseTitle === '' || $participantName === '' || $participantNif === ''
            ) {
                throw new RuntimeException('GROUP_PAYMENT_NOT_AVAILABLE');
            }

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
                    'DNI' => $participantNif,
                    'CORREU' => (string) ($row['CORREU'] ?? ''),
                    'FACTURA_RELACIONADA' => $row['FACTURA_RELACIONADA'] ?? null,
                    'A_PAGAR' => self::amount($total),
                    'TOTAL' => self::amount($total),
                    'IMPORT_BASE' => self::amount($total),
                    'DESC_IMPORT' => '0.00',
                    'PAGAMENT' => self::amount($paid),
                ],
                'course' => [
                    'NOM_CURS' => $courseTitle,
                ],
            ];

            $totalCents += $total;
            $paidCents += $paid;
        }

        // Current automatic GRUP invoicing can only prove a full new charge.
        // Partial/historical groups need an allocation-aware reconciliation flow.
        if ($paidCents !== 0) {
            throw new RuntimeException('GROUP_PARTIAL_REQUIRES_RECONCILIATION');
        }

        $pendingCents = $totalCents - $paidCents;
        if ($pendingCents <= 0) {
            throw new RuntimeException('GROUP_PAYMENT_NOT_AVAILABLE');
        }

        $requested = self::cents((string) ($post['importPagare'] ?? ''));
        if ($requested !== $pendingCents) {
            throw new RuntimeException('GROUP_PAYMENT_NOT_AVAILABLE');
        }

        return [
            'idpag' => $idpag,
            'source_type' => 'GRUP',
            'source_id' => (string) $idpag,
            'total_amount' => self::amount($totalCents),
            'already_paid_amount' => self::amount($paidCents),
            'pending_amount' => self::amount($pendingCents),
            'payment_amount' => self::amount($requested),
            'snapshot' => [
                'responsible' => $responsible,
                'billing' => $billing,
                'items' => $items,
                'payment' => [
                    'idpag' => $idpag,
                    'amount' => self::amount($requested),
                    'paid_before' => self::amount($paidCents),
                ],
            ],
        ];
    }

    private static function billing(array $responsible): array
    {
        $name = trim(
            (string) ($responsible['NOM'] ?? '') . ' ' . (string) ($responsible['COGNOMS'] ?? '')
        );
        $nif = trim((string) ($responsible['DNI'] ?? ''));
        if ($name === '' || $nif === '') {
            throw new RuntimeException('GROUP_PAYMENT_NOT_AVAILABLE');
        }

        return [
            'name' => $name,
            'nif' => $nif,
            'email' => trim((string) ($responsible['CORREU'] ?? '')),
            'address' => trim((string) ($responsible['ADRECA'] ?? '')),
            'cp' => trim((string) ($responsible['Codi_Postal'] ?? '')),
            'city' => trim((string) ($responsible['Poblacio'] ?? '')),
            'country' => 'ES',
        ];
    }

    private static function positiveInt(mixed $value): int
    {
        $raw = trim((string) $value);
        if ($raw === '' || !ctype_digit($raw) || (int) $raw <= 0) {
            throw new RuntimeException('GROUP_PAYMENT_NOT_AVAILABLE');
        }

        return (int) $raw;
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
