<?php

declare(strict_types=1);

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
            "SELECT i.ID, i.IDPAG, i.ANY, i.MES, i.CURS, i.NOM, i.COGNOMS, i.DNI,
                    i.CORREU, i.A_PAGAR, i.PAGAMENT, i.FACTURA_RELACIONADA,
                    i.FRACCIONAT, i.\`INSC CURS\`, c.NOM_CURS
             FROM inscripcions i
             INNER JOIN curs c ON c.ANY=i.ANY AND c.MES=i.MES AND c.CURS=i.CURS
             WHERE i.IDPAG=?
               AND i.TIPUS_INSC='G'
               AND i.\`INSC CURS\` IN ('0','1','M')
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
            $rowNom,
            $rowCognoms,
            $rowDni,
            $rowCorreu,
            $rowAPagar,
            $rowPagament,
            $rowFacturaRelacionada,
            $rowFraccionat,
            $rowInscCurs,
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
                'NOM' => $rowNom,
                'COGNOMS' => $rowCognoms,
                'DNI' => $rowDni,
                'CORREU' => $rowCorreu,
                'A_PAGAR' => $rowAPagar,
                'PAGAMENT' => $rowPagament,
                'FACTURA_RELACIONADA' => $rowFacturaRelacionada,
                'FRACCIONAT' => $rowFraccionat,
                'INSC CURS' => $rowInscCurs,
                'NOM_CURS' => $rowNomCurs,
            ];
        }
        $stmt->close();
        if ($rows === []) {
            throw new RuntimeException('GROUP_PAYMENT_NOT_AVAILABLE');
        }

        $stmtResp = $db->prepare(
            'SELECT NOM, COGNOMS, DNI, CORREU, ADRECA, Codi_Postal, Poblacio
             FROM respGrups WHERE IDPAG=?'
        );
        if (!$stmtResp) {
            throw new RuntimeException('GROUP_PAYMENT_NOT_AVAILABLE');
        }
        $stmtResp->bind_param('d', $idpag);
        $stmtResp->execute();
        $stmtResp->bind_result(
            $respNom,
            $respCognoms,
            $respDni,
            $respCorreu,
            $respAdreca,
            $respCp,
            $respPoblacio
        );
        if (!$stmtResp->fetch()) {
            $stmtResp->close();
            throw new RuntimeException('GROUP_PAYMENT_NOT_AVAILABLE');
        }
        $stmtResp->close();

        return self::authorizeRows($rows, [
            'NOM' => $respNom,
            'COGNOMS' => $respCognoms,
            'DNI' => $respDni,
            'CORREU' => $respCorreu,
            'ADRECA' => $respAdreca,
            'Codi_Postal' => $respCp,
            'Poblacio' => $respPoblacio,
        ], $post, $idpag);
    }

    public static function authorizeRows(
        array $rows,
        array $responsible,
        array $post,
        int $idpag
    ): array {
        $name = trim((string) ($responsible['NOM'] ?? '') . ' ' . (string) ($responsible['COGNOMS'] ?? ''));
        $nif = trim((string) ($responsible['DNI'] ?? ''));
        $email = trim((string) ($responsible['CORREU'] ?? ''));
        if ($name === '' || $nif === '' || $email === '') {
            throw new RuntimeException('GROUP_PAYMENT_NOT_AVAILABLE');
        }

        $totalCents = 0;
        $paidCents = 0;
        $items = [];
        foreach ($rows as $row) {
            if ((int) ($row['IDPAG'] ?? 0) !== $idpag || (int) ($row['ID'] ?? 0) <= 0) {
                throw new RuntimeException('GROUP_PAYMENT_NOT_AVAILABLE');
            }
            $total = self::cents((string) ($row['A_PAGAR'] ?? ''));
            $paid = self::cents((string) ($row['PAGAMENT'] ?? '0.00'));
            if ($total <= 0 || $paid < 0 || $paid > $total) {
                throw new RuntimeException('GROUP_PAYMENT_NOT_AVAILABLE');
            }
            $courseTitle = trim((string) ($row['NOM_CURS'] ?? ''));
            if ($courseTitle === '') {
                throw new RuntimeException('GROUP_PAYMENT_NOT_AVAILABLE');
            }

            $totalCents += $total;
            $paidCents += $paid;
            $items[] = [
                'inscription' => [
                    'ID' => (int) $row['ID'],
                    'IDPAG' => $idpag,
                    'ANY' => (int) ($row['ANY'] ?? 0),
                    'MES' => (string) ($row['MES'] ?? ''),
                    'CURS' => (string) ($row['CURS'] ?? ''),
                    'NOM' => (string) ($row['NOM'] ?? ''),
                    'COGNOMS' => (string) ($row['COGNOMS'] ?? ''),
                    'DNI' => (string) ($row['DNI'] ?? ''),
                    'CORREU' => (string) ($row['CORREU'] ?? ''),
                    'A_PAGAR' => self::amount($total),
                    'PAGAMENT' => self::amount($paid),
                    'FACTURA_RELACIONADA' => $row['FACTURA_RELACIONADA'] ?? null,
                    'FRACCIONAT' => (int) ($row['FRACCIONAT'] ?? 0),
                    'INSC CURS' => (string) ($row['INSC CURS'] ?? ''),
                ],
                'course' => [
                    'NOM_CURS' => $courseTitle,
                ],
            ];
        }

        $pendingCents = $totalCents - $paidCents;
        if ($pendingCents <= 0) {
            throw new RuntimeException('GROUP_PAYMENT_NOT_AVAILABLE');
        }

        $requested = self::cents((string) ($post['importPagare'] ?? ''));
        if ($requested <= 0 || $requested > $pendingCents) {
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
            'responsible' => [
                'name' => $name,
                'nif' => $nif,
                'email' => $email,
            ],
            'snapshot' => [
                'responsible' => [
                    'NOM' => (string) ($responsible['NOM'] ?? ''),
                    'COGNOMS' => (string) ($responsible['COGNOMS'] ?? ''),
                    'DNI' => $nif,
                    'CORREU' => $email,
                    'ADRECA' => (string) ($responsible['ADRECA'] ?? ''),
                    'Codi_Postal' => (string) ($responsible['Codi_Postal'] ?? ''),
                    'Poblacio' => (string) ($responsible['Poblacio'] ?? ''),
                ],
                'items' => $items,
                'payment' => [
                    'idpag' => $idpag,
                    'amount' => self::amount($requested),
                    'paid_before' => self::amount($paidCents),
                    'pending_before' => self::amount($pendingCents),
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
        [$euros, $decimals] = array_pad(explode('.', $value, 2), 2, '');
        return (int) $euros * 100 + (int) str_pad($decimals, 2, '0');
    }

    private static function amount(int $cents): string
    {
        return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}
