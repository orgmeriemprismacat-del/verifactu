<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');

$root = dirname(__DIR__, 3);
require_once $root . '/app/ManualInvoiceWorkspaceAccess.php';
require_once $root . '/app/IntranetMutationCsrf.php';
require_once $root . '/app/ManualInvoiceEntityReadModel.php';
require_once $root . '/app/ManualInvoiceDraftPreview.php';
require_once $root . '/app/Uc002PaymentAccess.php';

$db = null;
try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        header('Allow: POST');
        throw new RuntimeException('Només POST', 405);
    }
    $identity=ManualInvoiceWorkspaceAccess::open(true);
    ManualInvoiceWorkspaceAccess::assertSameOrigin($_SERVER);
    IntranetMutationCsrf::assertValid(ManualInvoiceWorkspaceAccess::CSRF_SCOPE, $_SERVER);

    $raw = file_get_contents('php://input', false, null, 0, 16385);
    if (!is_string($raw) || strlen($raw)>16384) {
        throw new InvalidArgumentException('Petició massa gran', 413);
    }
    $input = Uc002PaymentAccess::readJson($raw, (string) ($_SERVER['CONTENT_TYPE'] ?? ''));
    $action = $input['action'] ?? null;

    if ($action === 'SEARCH_ENTITY') {
        if (array_keys($input) !== ['action', 'term']) {
            throw new InvalidArgumentException('Cerca no vàlida', 422);
        }
        $db = new ConnexioIntranet();
        $db->connectarBD();
        $entities = (new ManualInvoiceEntityReadModel())->search($db, $input['term']);
        $response = ['ok'=>true,'status'=>'READ_ONLY','entities'=>$entities];
    } elseif ($action === 'DETAIL_ENTITY') {
        if (array_keys($input) !== ['action', 'entity_id']) {
            throw new InvalidArgumentException('Identitat d’entitat no vàlida', 422);
        }
        $db = new ConnexioIntranet();
        $db->connectarBD();
        $proposal = (new ManualInvoiceEntityReadModel())->detail($db, $input['entity_id']);
        $response = ['ok'=>true,'status'=>'READ_ONLY','proposal'=>$proposal];
    } elseif ($action === 'PREVIEW') {
        $draft = ManualInvoiceDraftPreview::build($input);
        if ($draft['entity_id'] !== null) {
            // This is a candidate view only: re-read the entity to disclose
            // that changed fiscal data never persist automatically to its card.
            $db = new ConnexioIntranet();
            $db->connectarBD();
            $saved = (new ManualInvoiceEntityReadModel())->detail($db, $draft['entity_id']);
            $snapshot = $saved['billing'];
            foreach (['name','nif','address','cp','city','province','country'] as $field) {
                if (($snapshot[$field] ?? null) !== ($draft['billing'][$field] ?? null)
                    && ($snapshot[$field] ?? null) !== null) {
                    $draft['warnings'][] = 'Dades de factura diferents de la fitxa: no es modificarà l’entitat guardada.';
                    break;
                }
            }
        }
        $response = ['ok'=>true,'status'=>'DRAFT_PREVIEW_ONLY','preview'=>$draft,
            'issued'=>false,'payment_registered'=>false,'pdf_generated'=>false];
    } elseif ($action === 'CREATE_ENTITY' || $action === 'UPDATE_ENTITY') {
        // A separate restricted INTRA writer, never the SELECT-only DB.
        require_once $root . '/app/ManualInvoiceEntityWriterConnection.php';
        require_once $root . '/app/ManualInvoiceEntityWriter.php';
        $writerDb=ManualInvoiceEntityWriterConnection::open();
        $response=['ok'=>true] + (new ManualInvoiceEntityWriter())->save(
            $writerDb,$input,(string)$identity['actor_id']
        );
    } elseif ($action === 'ISSUE' || $action === 'SEND_MAIL') {
        // No direct generic issueInvoice call. CURS/PACK/GRUP bank receipts
        // require server-owned UC023 evidence and fiscal coverage first.
        http_response_code(503);
        echo json_encode([
            'ok'=>false,'status'=>'SAFETY_GATE_NOT_RELEASED',
            'issued'=>false,'payment_registered'=>false,'mail_sent'=>false,
            'message'=>'Pendent d’integració i validació del circuit autoritzat SIF.'
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return;
    } else {
        throw new InvalidArgumentException('Acció de factura manual no admesa', 422);
    }

    echo json_encode($response, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $error) {
    $status = (int) $error->getCode();
    if (!in_array($status, [400,401,403,404,405,409,413,415,422,503], true)) $status=503;
    http_response_code($status);
    error_log('INTRA_MANUAL_INVOICE_WORKSPACE ' . $error::class . ' ' . $status);
    echo json_encode([
        'ok'=>false,'status'=>'REQUEST_REJECTED','issued'=>false,
        'payment_registered'=>false,'mail_sent'=>false,
        'message'=>$status>=500 ? 'El servei de factura manual no està disponible'
            : $error->getMessage()
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} finally {
    if ($db instanceof ConnexioIntranet) {
        try { $db->closeStmt(); } catch (Throwable) {}
        $db->desconectarBD();
    }
}
