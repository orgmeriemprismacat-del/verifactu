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

chdir(dirname(__DIR__, 3));

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, max-age=0');

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'GET') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
    return;
}

ob_start();
require_once dirname(__DIR__, 2) . '/inc/comprovarSessio.php';
ob_end_clean();

if (!isset($configOk) || !$configOk || !isset($_SESSION['usuari'])) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Session not authorized']);
    return;
}


$user = null;
$connection = null;

try {
    require_once dirname(__DIR__, 2) . '/LegacyInvoiceMutationAuthorization.php';
    LegacyInvoiceMutationAuthorization::assertSameOrigin();
    $user = SifInvoiceBeforePaymentAccess::devUser(true);

    $connection = new ConnexioIntranet();
    $connection->connectarBD();

    // Only the selected entity's address is returned; the list remains minimal.
    if (isset($_GET['entity_id'])) {
        $rawId = $_GET['entity_id'];
        if (!is_string($rawId) || !preg_match('/^[1-9][0-9]{0,9}$/D', $rawId)
            || (int)$rawId > 2147483647) {
            throw new InvalidArgumentException('Entitat invàlida', 422);
        }
        $entityId = (int)$rawId;
        $stmt = $connection->prepare(
            'SELECT e.RAO, e.CIF, e.ADRECA, e.CP, e.POBLACIO FROM entitats e
             WHERE e.ID = ? AND EXISTS (SELECT 1 FROM entitats_resp r
                WHERE r.ID_RESP = e.ID_RESP AND r.DATAI <= CURRENT_TIMESTAMP
                AND (r.DATAF IS NULL OR r.DATAF >= CURRENT_TIMESTAMP)) LIMIT 1'
        );
        $stmt->bind_param('i', $entityId);
        $stmt->execute();
        $stmt->bind_result($name, $nif, $address, $cp, $city);
        $found = $stmt->fetch();
        $legacy = ['name'=>$name, 'nif'=>$nif, 'address'=>$address, 'cp'=>$cp, 'city'=>$city];
        $connection->closeStmt();
        if (!$found) throw new RuntimeException('Entitat no trobada', 404);
        // Read-only contact for this invoice; no dependency on master-data writer grants.
        $stmt = $connection->prepare(
            'SELECT r.NOM, r.COGNOMS, r.CORREU
             FROM entitats e JOIN entitats_resp r ON r.ID_RESP = e.ID_RESP
             WHERE e.ID = ? AND r.DATAI <= CURRENT_TIMESTAMP
               AND (r.DATAF IS NULL OR r.DATAF >= CURRENT_TIMESTAMP)
             ORDER BY r.DATAI DESC LIMIT 2'
        );
        if (!$stmt) throw new RuntimeException('Contact read unavailable', 503);
        $stmt->bind_param('i', $entityId);
        $stmt->execute();
        $stmt->store_result();
        $stmt->bind_result($contactName, $contactSurname, $contactEmail);
        if ($stmt->num_rows !== 1 || !$stmt->fetch()) {
            $connection->closeStmt();
            throw new RuntimeException('Active contact is missing or ambiguous', 409);
        }
        $contact = ['name'=>trim((string)$contactName), 'surname'=>trim((string)$contactSurname),
            'email'=>trim((string)$contactEmail)];
        $connection->closeStmt();
        $fiscal = null;
        $available = true;
        try {
            $stmt = $connection->prepare(
                'SELECT PROVINCIA, PAIS, IDENT_TIPUS, IDENT_PAIS
                 FROM intra_manual_invoice_entity_fiscal WHERE ID_ENTITAT = ?'
            );
            if (!$stmt) throw new RuntimeException('Fiscal read unavailable');
            $stmt->bind_param('i', $entityId);
            $stmt->execute();
            $stmt->bind_result($province, $country, $type, $idCountry);
            if ($stmt->fetch()) {
                $fiscal = ['province'=>$province, 'country'=>$country, 'id_type'=>$type, 'id_country'=>$idCountry];
            }
            $connection->closeStmt();
        } catch (Throwable $unavailable) {
            $available = false;
            error_log('INTRA_UC004_ENTITY_FISCAL_READ_UNAVAILABLE');
        }
        require_once dirname(__DIR__, 2) . '/Uc004EntityFiscalPrefill.php';
        echo json_encode(['ok'=>true,'entity_id'=>$entityId,
            'contact'=>$contact, 'billing'=>Uc004EntityFiscalPrefill::prepare($legacy, $fiscal, $available)],
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return;
    }

    $stmt = $connection->prepare(
        'SELECT DISTINCT e.ID, e.RAO, e.CIF
         FROM entitats AS e
         INNER JOIN entitats_resp AS r ON r.ID_RESP = e.ID_RESP
         WHERE r.DATAI <= CURRENT_TIMESTAMP
           AND (r.DATAF IS NULL OR r.DATAF >= CURRENT_TIMESTAMP)
         ORDER BY e.RAO, e.ID'
    );

    if (!$stmt) {
        throw new RuntimeException('Could not prepare billing entity query');
    }

    $stmt->execute();
    $stmt->store_result();
    $stmt->bind_result($id, $name, $nif);

    $entities = [];
    while ($stmt->fetch()) {
        $entityId = (int) $id;
        $entityName = trim((string) $name);
        $entityNif = trim((string) $nif);

        // UC-087: the selection must not hide an otherwise authorized entity
        // whose historical CIF can be declared explicitly for THIS invoice.
        // The SIF issuer still rejects missing fiscal ID without signed
        // billing_document and a new accepted preview.
        if ($entityId <= 0 || $entityName === '') {
            continue;
        }

        $entities[] = [
            'id' => $entityId,
            'name' => $entityName,
            'nif' => $entityNif,
            'label' => $entityName . ' · '
                . ($entityNif === '' ? 'CIF pendent de confirmar' : $entityNif),
        ];
    }

    $connection->closeStmt();

    echo json_encode([
        'ok' => true,
        'entities' => $entities,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $exception) {
    $status = (int) $exception->getCode();
    if ($status < 400 || $status > 599) {
        $status = 500;
    }

    http_response_code($status);
    echo json_encode([
        'ok' => false,
        'error' => $status === 403 ? 'Invoice-before-payment access denied' : 'Could not load billing entities',
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} finally {
    if (is_object($connection) && isset($connection->connexio) && $connection->connexio instanceof mysqli) {
        $connection->desconectarBD();
    }
    if (is_object($user)) {
        $_SESSION['usuari'] = serialize($user);
    }
}
