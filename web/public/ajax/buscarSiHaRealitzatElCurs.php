<?php
require_once (is_file(__DIR__ . '/../../app/PrismaWebLayout.php') ? __DIR__ . '/../../app/PrismaWebLayout.php' : __DIR__ . '/../PrismaWebLayout.php');

include PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
include PrismaWebLayout::path('Text.php');

$requestMethod = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$input = $requestMethod === 'POST' ? $_POST : $_GET;
$doc = $input['doc'] ?? '';
$curs = $input['curs'] ?? '';

header('Cache-Control: no-store');
if (!is_string($doc) || !is_string($curs) || trim($doc) === '' || trim($curs) === '') {
    http_response_code(400);
    echo 'Error: dades de consulta incorrectes.';
    return;
}

// Old clients can only match unambiguous, unclassified legacy history.
// A partial or invalid classification must not fall back to the legacy path.
$historyNumber = strtoupper(trim($doc));
$historyType = null;
$historyIssuer = null;
if (array_key_exists('tipus_document', $input) || array_key_exists('pais_emissor_document', $input)) {
    require_once PrismaWebLayout::path('inc/Uc087StudentDocument.php');
    try {
        $identity = Uc087StudentDocument::fromRequest([
            'dni' => $doc,
            'tipus_document' => $input['tipus_document'] ?? null,
            'pais_emissor_document' => $input['pais_emissor_document'] ?? null,
        ]);
    } catch (InvalidArgumentException $invalidDocument) {
        http_response_code(400);
        echo 'Error: document identificatiu incorrecte.';
        return;
    }
    $historyNumber = $identity['number'];
    $historyType = $identity['type'];
    $historyIssuer = $identity['country'];
}

// UC-087/020: a completed course is GENERAT=1, not AP eligibility.
// A normal completed enrollment has no dependency on the REGAL ledger.
// Reconciled gifts still require the exact original count, owner and invoice.
$historyWhere = "i.CURS=? AND i.GENERAT=1 AND BINARY UPPER(TRIM(i.DNI)) = BINARY ?
    AND (
        (BINARY i.TIPUS_DOCUMENT = BINARY ? AND BINARY i.PAIS_EMISSOR_DOCUMENT = BINARY ?)
        OR (i.TIPUS_DOCUMENT IS NULL AND i.PAIS_EMISSOR_DOCUMENT IS NULL
            AND NOT EXISTS (
                SELECT 1 FROM inscripcions uc087_other
                WHERE BINARY UPPER(TRIM(uc087_other.DNI)) = BINARY UPPER(TRIM(i.DNI))
                  AND NOT (uc087_other.TIPUS_DOCUMENT IS NULL AND uc087_other.PAIS_EMISSOR_DOCUMENT IS NULL)
                  AND NOT (BINARY uc087_other.TIPUS_DOCUMENT <=> BINARY ?
                           AND BINARY uc087_other.PAIS_EMISSOR_DOCUMENT <=> BINARY ?)
            ))
    )";
$giftMarker = "(UPPER(COALESCE(i.`INSC CURS`, '')) = 'R' OR UPPER(COALESCE(i.TIPUS_INSC, '')) = 'R' OR UPPER(COALESCE(i.OBSERVACIONS, '')) LIKE '%CURS REGAL%')";
$historyParameters = [$curs, $historyNumber, $historyType, $historyIssuer, $historyType, $historyIssuer];
$mostrar = '';
$connexio = null;
$connected = false;
$stage = 'CONFIG';
$errno = 0;
$sqlstate = 'NONE';
$primaryFailure = null;

try {
    $connexio = new ConnexioBBDDSTMT('READ_ONLY');
    $stage = 'CONNECT';
    $connexio->connectarBD();
    $connected = true;

    // All queries have their own bounded, buffered statement. Do not lose the
    // primary SQL cause when a statement or connection cleanup also fails.
    $read = static function (string $phase, string $sql, string $types, array $parameters, Closure $consume)
        use ($connexio, &$stage, &$errno, &$sqlstate) {
        $stage = $phase . '_PREPARE';
        $stmt = $connexio->prepare($sql);
        if (!$stmt) throw new RuntimeException('ACADEMIC_HISTORY_PREPARE_FAILED', 503);
        $failure = null;
        try {
            $stage = $phase . '_BIND';
            if (!$stmt->bind_param($types, ...$parameters)) throw new RuntimeException('ACADEMIC_HISTORY_BIND_FAILED', 503);
            $stage = $phase . '_EXECUTE';
            if (!$stmt->execute()) throw new RuntimeException('ACADEMIC_HISTORY_EXECUTE_FAILED', 503);
            $stage = $phase . '_BUFFER';
            if (!$stmt->store_result()) throw new RuntimeException('ACADEMIC_HISTORY_BUFFER_FAILED', 503);
            $stage = $phase . '_FETCH';
            return $consume($stmt);
        } catch (Throwable $e) {
            $failure = $e;
            try {
                $errno = (int)$stmt->errno;
                $state = (string)$stmt->sqlstate;
                if (preg_match('/^[0-9A-Z]{5}$/D', $state)) $sqlstate = $state;
            } catch (Throwable) {}
            throw $e;
        } finally {
            if ($failure === null) $stage = $phase . '_CLOSE';
            try { $connexio->closeStmt(); }
            catch (Throwable $cleanup) {
                if ($failure === null) throw $cleanup;
            }
        }
    };

    // An ordinary completed edition proves the warning even if there are also
    // provisional gifts. Return the latest ordinary edition deterministically.
    // Only consult REGAL if the academic history consists of gift candidates.
    $cnsInsc = "SELECT i.ANY, i.MES, CASE WHEN $giftMarker THEN 1 ELSE 0 END
        FROM inscripcions i WHERE $historyWhere
        ORDER BY i.ANY DESC, i.MES DESC, i.ID DESC";
    [$edition, $hasGift] = $read('HISTORY', $cnsInsc, 'ssssss', $historyParameters,
        static function ($stmt): array {
            if (!$stmt->bind_result($year, $month, $isGift)) {
                throw new RuntimeException('ACADEMIC_HISTORY_FETCH_FAILED', 503);
            }
            $hasGift = false;
            while (($fetched = $stmt->fetch()) === true) {
                if ((int)$isGift === 0) return [[$year, $month], $hasGift];
                $hasGift = true;
            }
            if ($fetched !== null || (int)$stmt->errno !== 0) {
                throw new RuntimeException('ACADEMIC_HISTORY_FETCH_FAILED', 503);
            }
            return [null, $hasGift];
        }
    );
    if ($edition === null && $hasGift) {
        // Recheck identity, completion and gift status on this statement.
        // Separate COUNT and EXISTS avoid the correlated SUM with mixed
        // outer/inner operands, retaining exactly-one-code and exact link.
        $cnsGift = "SELECT i.ANY, i.MES FROM inscripcions i
            WHERE $historyWhere AND $giftMarker AND i.A_PAGAR=0
            AND (SELECT COUNT(*) FROM regal g WHERE BINARY g.CODI = BINARY i.pag_observacions) = 1
            AND EXISTS (SELECT 1 FROM regal g
                WHERE BINARY g.CODI = BINARY i.pag_observacions
                  AND g.USAT = i.ID AND g.FACT_REL <=> i.FACTURA_RELACIONADA)
            ORDER BY i.ANY DESC, i.MES DESC, i.ID DESC LIMIT 1";
        $edition = $read('REGAL', $cnsGift, 'ssssss', $historyParameters,
            static function ($stmt): ?array {
                if ($stmt->num_rows === 0) return null;
                if (!$stmt->bind_result($year, $month) || $stmt->fetch() !== true) {
                    throw new RuntimeException('ACADEMIC_HISTORY_GIFT_FETCH_FAILED', 503);
                }
                return [$year, $month];
            }
        );
    }

    if ($edition !== null) {
        [$any, $mes] = $edition;
        $cnsTitol = "SELECT NOM_CURS FROM curs WHERE CURS=? AND `ANY`=? AND MES=?";
        $titol = $read('TITLE', $cnsTitol, 'sis', [$curs, (int)$any, $mes],
            static function ($stmt): ?string {
                // A successfully verified completed enrollment can outlive
                // its old catalogue edition. Preserve the warning, and do
                // not assert a title we cannot prove.
                if ($stmt->num_rows === 0) return null;
                if ($stmt->num_rows !== 1 || !$stmt->bind_result($title) || $stmt->fetch() !== true
                    || !is_string($title) || trim($title) === '') {
                    throw new RuntimeException('ACADEMIC_HISTORY_TITLE_QUERY_FAILED', 503);
                }
                return $title;
            }
        );
        $stage = 'FORMAT';
        if (!preg_match('/^(?:0[1-9]|1[0-2])$/D', (string)$mes)
            || !is_numeric($any) || (int)$any < 1) {
            throw new RuntimeException('ACADEMIC_HISTORY_EDITION_INVALID', 503);
        }
        $objMes = new Text($mes);
        $label = htmlspecialchars($titol ?? $curs, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        // The frontend splits this legacy response on the pipe delimiter.
        $mostrar = str_replace('|', '&#124;', $label) . "|" . (int)$any . "|" . $objMes->obtenirMesLlarg();
    }
} catch (Throwable $error) {
    $primaryFailure = $error;
} finally {
    if ($connected) {
        try { $connexio->desconectarBD(); }
        catch (Throwable $cleanup) {
            if ($primaryFailure === null) {
                $stage = 'DISCONNECT';
                $primaryFailure = $cleanup;
            }
        }
    }
}

if ($primaryFailure !== null) {
    if ($primaryFailure instanceof mysqli_sql_exception) {
        $errno = (int)$primaryFailure->getCode();
        if (method_exists($primaryFailure, 'getSqlState')) {
            $state = $primaryFailure->getSqlState();
            if (is_string($state) && preg_match('/^[0-9A-Z]{5}$/D', $state)) $sqlstate = $state;
        }
    }
    // Safe diagnosis, no SQL, document, course, title, credentials or message.
    $ref = bin2hex(random_bytes(8));
    $reason = in_array($primaryFailure->getMessage(), [
        'WEB_READ_ONLY_SQL_BLOCKED', 'WEB_READ_ONLY_CONNECTION_UNAVAILABLE',
        'WEB_DATABASE_CONFIGURATION_INVALID', 'ACADEMIC_HISTORY_EDITION_INVALID',
    ], true) ? $primaryFailure->getMessage() : 'UNCLASSIFIED';
    error_log('WEB_ACADEMIC_HISTORY_FAILED ref='.$ref.' stage='.$stage
        .' mysql_errno='.$errno.' sqlstate='.$sqlstate.' reason='.$reason
        .' exception='.get_class($primaryFailure).' build=WEB-HISTORY-20261230-01');
    http_response_code(503);
    header('X-Prisma-Enrollment-Incident: '.$ref);
    echo 'Error: no s\'ha pogut consultar l\'historial acadèmic. Referència: '.$ref.'.';
    return;
}
echo $mostrar;
