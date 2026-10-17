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
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $stmt->store_result();
        if ($stmt->num_rows !== 1) throw new RuntimeException('UC116_WEB_INSCRIPTION_MISSING_OR_AMBIGUOUS', 409);
        $fields = $this->read($stmt);
        return UC116DiscountSummary::present($fields);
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
        $stmt->bind_param('i', $before);
        $stmt->execute();
        $stmt->store_result();
        $rows = [];
        while ($row = $this->read($stmt)) {
            if (count($rows) < 50) $rows[] = UC116DiscountSummary::present($row);
            else break;
        }
        return [
            'entries' => $rows,
            'has_more' => $stmt->num_rows > 50,
            'next_before' => count($rows) ? (string) end($rows)['id_insc'] : null,
        ];
    }

    /** @return array<string,mixed>|null */
    private function read(mysqli_stmt $stmt): ?array
    {
        $id=$idpag=$course=$year=$month=$type=$status=$payable=$paid=null;
        if (!$stmt->bind_result($id,$idpag,$course,$year,$month,$type,$status,$payable,$paid)) {
            throw new RuntimeException('UC116_WEB_READ_BINDING_FAILED', 503);
        }
        if (!$stmt->fetch()) return null;
        return [
            'ID'=>$id,'IDPAG'=>$idpag,'CURS'=>$course,'ANY'=>$year,'MES'=>$month,
            'TIPUS_DESC'=>$type,'VALID_DESC'=>$status,'A_PAGAR'=>$payable,'PAGAMENT'=>$paid,
        ];
    }
}
