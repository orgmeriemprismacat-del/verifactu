<?php
// UC004: configurable DEV release, before authentication or any SQL.
require_once dirname(__DIR__, 2) . '/SifInvoiceBeforePaymentAccess.php';
if (!SifInvoiceBeforePaymentAccess::devEnabled()) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: private, no-store, max-age=0');
    http_response_code(503);
    echo json_encode(['ok'=>false,'status'=>'UNAVAILABLE','code'=>'UC004_DEV_FLAG_OFF']);
    return;
}

// UC-004 P06: read-only inscription search protected by the same edit role as
// invoice preview/confirmation. Historical original/ and codi-drive/ stay intact.
chdir(dirname(__DIR__, 3));

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'GET') {
    http_response_code(405);
    header('Allow: GET');
    echo 'Method not allowed';
    return;
}

ob_start();
require_once dirname(__DIR__, 2) . '/inc/comprovarSessio.php';
ob_end_clean();

if (!isset($configOk) || !$configOk || !isset($_SESSION['usuari'])) {
    http_response_code(401);
    echo 'Session not authorized';
    return;
}

require_once dirname(__DIR__, 2) . '/SifUc004InscriptionSearchInput.php';
require_once dirname(__DIR__, 2) . '/SifUc004InscriptionSearchHtml.php';

$user = null;
$connection = null;
try {
    require_once dirname(__DIR__, 2) . '/LegacyInvoiceMutationAuthorization.php';
    LegacyInvoiceMutationAuthorization::assertSameOrigin();
    $user = SifInvoiceBeforePaymentAccess::devUser(true);

    $dniPattern = SifUc004InscriptionSearchInput::prefixPattern($_GET['dni'] ?? null);

    // Use a literal, validated prefix with a bound parameter; preserve the
    // legacy selection constraints and escape all dynamic fields
    // instead of calling Intranet's HTML-concatenation XSS sink.
    $connection = new ConnexioWeb();
    $connection->connectarBD();
    $stmt = $connection->prepare(
        'SELECT i.ID, i.NOM, i.COGNOMS, i.CORREU, i.DNI, i.TELEFON,
                i.ADRECA, i.Codi_Postal, i.Poblacio, i.PERFIL, i.Titulacio,
                i.ANY, i.MES, i.CURS, c.NOM_CURS, c.HORES, i.`INSC CURS`,
                i.A_PAGAR, i.IDPAG, i.TIPUS_INSC, i.TIPUS_DESC, i.VALID_DESC, i.USOC_PAYMENT_MODEL
         FROM inscripcions AS i
         INNER JOIN curs AS c
           ON i.ANY = c.ANY AND i.MES = c.MES AND i.CURS = c.CURS
         WHERE i.DNI LIKE ?
           AND (i.FACTURA_RELACIONADA IS NULL OR i.FACTURA_RELACIONADA = \'\' OR i.FACTURA_RELACIONADA = \'0\')
           AND i.`INSC CURS` IN (\'0\', \'1\', \'M\')
           AND COALESCE(CAST(i.DATA_BAIXA AS CHAR), \'\') IN (\'\', \'0000-00-00\', \'0000-00-00 00:00:00\')
           AND i.A_PAGAR > 0 AND COALESCE(i.PAGAMENT, 0) = 0
         ORDER BY i.DATA_INSC DESC, i.ID DESC
         LIMIT 500'
    );
    if (!$stmt) {
        throw new RuntimeException('Could not prepare UC-004 inscription query', 503);
    }
    $stmt->bind_param('s', $dniPattern);
    if (!$stmt->execute()) {
        throw new RuntimeException('Could not execute UC-004 inscription query', 503);
    }
    $stmt->store_result();
    $stmt->bind_result(
        $idInsc, $nom, $cognoms, $correu, $dniRow, $telefon,
        $adreca, $cp, $poblacio, $perfil, $titulacio,
        $any, $mes, $curs, $titol, $hores, $inscrit, $apagar, $idPag, $type, $discountType, $discountValid, $usocModel
    );

    $rows = [];
    while ($stmt->fetch()) {
        $id = (int) $idInsc;
        if ($id <= 0) {
            continue;
        }
        $model = (string) $usocModel;
        $validModel = ($model === '' && (int) $discountType !== 4)
            || (in_array($model, ['AFFILIATE_DISCOUNT', 'ENTITY_FINANCING'], true)
                && (int) $discountType === 4 && (string) $discountValid === '1');
        $rows[] = [
            'id' => $id,
            'any' => $any,
            'mes' => $mes,
            'curs' => $curs,
            'titol' => $titol,
            'hores' => $hores,
            'inscrit' => (string) $inscrit === '1',
            'nom' => $nom,
            'cognoms' => $cognoms,
            'dni' => $dniRow,
            'apagar' => $apagar,
            'idpag' => $idPag,
            // Informational only: PAY independently re-reads this type.
            'kind' => !$validModel ? 'REVIEW' : match ((string)$type) {
                'P' => 'PACK', 'G' => 'GRUP',
                '', 'I' => $usocModel === 'ENTITY_FINANCING' ? 'USOC' : 'CURS',
                default => 'REVIEW',
            },
        ];
    }

    // WEB invoice references are a legacy hint, not fiscal ownership. A
    // missing or unverifiable PAY response must not offer an already claimed
    // enrollment. Send only the authenticated query's candidate IDs.
    if ($rows !== []) {
        require_once dirname(__DIR__, 2) . '/SifInternalApiClient.php';
        $stmt->close();
        $connection->desconectarBD();
        $connection = null;
        $actor = SifInvoiceBeforePaymentAccess::devActor($user);
        $covered = SifInternalApiClient::forUc004()->uc004SearchCoverage(
            $actor['actor_id'], $actor['roles'], array_column($rows, 'id')
        );
        $rows = array_values(array_filter($rows, static fn(array $row):bool => !in_array($row['id'],$covered,true)));
    }
    echo SifUc004InscriptionSearchHtml::render($rows);
} catch (Throwable $exception) {
    $status = (int) $exception->getCode();
    if (!in_array($status, [401, 403, 422, 503], true)) {
        $status = 500;
    }
    http_response_code($status);
    echo match ($status) {
        401 => 'Session not authorized',
        403 => 'Invoice-before-payment access denied',
        422 => 'Invalid NIF/NIE search',
        default => 'Could not load inscription information',
    };
} finally {
    if (is_object($connection) && isset($connection->connexio)
        && $connection->connexio instanceof mysqli) {
        $connection->desconectarBD();
    }
    if (is_object($user)) {
        $_SESSION['usuari'] = serialize($user);
    }
}

