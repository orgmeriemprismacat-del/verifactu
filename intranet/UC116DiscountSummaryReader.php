<?php
declare(strict_types=1);

/** WEB-inscripcions read-only: no SIF joins and no new documentary case. */
final class UC116DiscountSummaryReader
{
    private const COLUMNS = 'ID,IDPAG,CURS,`ANY`,MES,TIPUS_DESC,VALID_DESC,A_PAGAR,PAGAMENT';

    public function detail(ConnexioWeb $web, int $id): array
    {
        if ($id < 1) throw new RuntimeException('UC116_INVALID_INSCRIPTION', 422);
        $stmt = $web->prepare('SELECT ' . self::COLUMNS . ' FROM inscripcions WHERE ID=? LIMIT 2');
        if (!$stmt->bind_param('i', $id) || !$stmt->execute() || !$stmt->store_result()) {
            throw new RuntimeException('UC116_WEB_READ_UNAVAILABLE', 503);
        }
        if ($stmt->num_rows !== 1) throw new RuntimeException('UC116_WEB_INSCRIPTION_MISSING_OR_AMBIGUOUS', 409);
        $rows = $this->readRows($stmt, 1);
        if (count($rows) !== 1) {
            throw new RuntimeException('UC116_WEB_INSCRIPTION_MISSING_OR_AMBIGUOUS', 409);
        }
        return UC116DiscountSummary::present($rows[0]);
    }

    public function historicPage(ConnexioWeb $web, int $before): array
    {
        if ($before < 1 || $before > 2147483647) {
            throw new RuntimeException('UC116_HISTORY_CURSOR_INVALID', 422);
        }
        // Includes historical 5-8 discounts even when they never had
        // discount_validation / UC116_DOC; metadata only, no auto-approval.
        $sql = 'SELECT ' . self::COLUMNS . ' FROM inscripcions '
            . 'WHERE TIPUS_DESC IN (5,6,7,8) AND ID<? ORDER BY ID DESC LIMIT 51';
        $stmt = $web->prepare($sql);
        if (!$stmt->bind_param('i', $before) || !$stmt->execute() || !$stmt->store_result()) {
            throw new RuntimeException('UC116_WEB_READ_UNAVAILABLE', 503);
        }
        $rows = array_map(
            static fn(array $row): array => UC116DiscountSummary::present($row),
            $this->readRows($stmt, 50)
        );
        return [
            'entries' => $rows,
            'has_more' => $stmt->num_rows > 50,
            'next_before' => count($rows) ? (string) end($rows)['id_insc'] : null,
        ];
    }

    /**
     * Exact-document administrative lookup for Consulta alumne (issue #1120).
     * This is NOT identity verification, account ownership or payment approval.
     * Return only the IDs/course labels necessary to select an enrollment.
     */
    public function searchDocument(ConnexioWeb $web, string $document): array
    {
        $document = self::documentQuery($document);
        // Scope to exactly one document and bound the result. Never echo DNI.
        $stmt = $web->prepare('SELECT ' . self::COLUMNS
            . ' FROM inscripcions WHERE DNI=? ORDER BY ID DESC LIMIT 21');
        if (!$stmt->bind_param('s', $document) || !$stmt->execute() || !$stmt->store_result()) {
            throw new RuntimeException('UC116_WEB_READ_UNAVAILABLE', 503);
        }
        $rows = $this->readRows($stmt, 20);
        $entries = [];
        foreach ($rows as $row) {
            $view = UC116DiscountSummary::present($row);
            $entries[] = [
                'id_insc' => $view['id_insc'],
                'course' => $view['course'],
                'edition' => $view['edition'],
            ];
        }
        return [
            'entries' => $entries,
            'has_more' => $stmt->num_rows > 20,
            'limited' => true,
        ];
    }

    /**
     * Accept the academic document alphabet and 3–30 character limit (UC087).
     * A lookup does not verify a checksum, type, country or ownership. Keep
     * legacy punctuation values readable and never remove internal separators:
     * the SQL predicate must still compare the exact stored DNI value.
     */
    public static function documentQuery($value): string
    {
        if (!is_string($value) || strlen($value) > 30
            || preg_match('/\A[A-Za-z0-9 .\\/-]{3,30}\z/D', $value) !== 1) {
            throw new RuntimeException('UC1120_DOCUMENT_QUERY_INVALID', 422);
        }
        return strtoupper($value);
    }

    /** @return list<array<string,mixed>> */
    private function readRows(mysqli_stmt $stmt, int $limit): array
    {
        // SQL returns at most one look-ahead row beyond the visible page.
        // Read that bounded result completely, including EOF: a false fetch
        // or a premature end must not become a successful partial list.
        $expected = $stmt->num_rows;
        if (!is_int($expected) || $expected < 0 || $expected > $limit + 1) {
            throw new RuntimeException('UC116_WEB_READ_COUNT_INVALID', 503);
        }
        // Bind once before iterating the stored result. Rebinding on every
        // fetch could invalidate reference storage on some mysqli versions.
        $id=$idpag=$course=$year=$month=$type=$status=$payable=$paid=null;
        if (!$stmt->bind_result($id,$idpag,$course,$year,$month,$type,$status,$payable,$paid)) {
            throw new RuntimeException('UC116_WEB_READ_BINDING_FAILED', 503);
        }
        $rows=[]; $seen=0;
        while (($fetched = $stmt->fetch()) !== null) {
            if ($fetched !== true || $seen >= $expected) {
                throw new RuntimeException('UC116_WEB_READ_FETCH_FAILED', 503);
            }
            ++$seen;
            if (count($rows) < $limit) {
                $rows[]=[
                    'ID'=>$id,'IDPAG'=>$idpag,'CURS'=>$course,'ANY'=>$year,
                    'MES'=>$month,'TIPUS_DESC'=>$type,'VALID_DESC'=>$status,
                    'A_PAGAR'=>$payable,'PAGAMENT'=>$paid,
                ];
            }
        }
        if ($stmt->errno !== 0) {
            throw new RuntimeException('UC116_WEB_READ_FETCH_FAILED', 503);
        }
        if ($seen !== $expected) {
            throw new RuntimeException('UC116_WEB_READ_INCOMPLETE', 503);
        }
        return $rows;
    }
}
