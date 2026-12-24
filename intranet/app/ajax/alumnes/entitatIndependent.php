<?php
declare(strict_types=1);
$root = dirname(__DIR__, 2);
require_once $root . '/IntranetSectionAccess.php';
require_once $root . '/IntranetMutationCsrf.php';
require_once $root . '/ManualInvoiceEntityReadModel.php';
require_once $root . '/ManualInvoiceEntityWriter.php';
require_once $root . '/ManualInvoiceEntityWriterConnection.php';
require_once $root . '/SifAuthenticatedActor.php';
require_once $root . '/inc/comprovarSessio.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
$db = null;
try {
    IntranetMutationCsrf::assertValid('entitats_independent', $_SERVER);
    $user = IntranetSectionAccess::authorize((bool)($configOk ?? false), '/alumnes/genera-entitat/');
    $raw = file_get_contents('php://input', false, null, 0, 16385);
    if (!is_string($raw) || strlen($raw)>16384) throw new RuntimeException('Petició massa gran',422);
    $data = json_decode($raw,true);
    if (!is_array($data)) throw new RuntimeException('Petició invàlida',422);
    if (($data['action'] ?? '') === 'DETAIL') {
        $db = new ConnexioIntranet();
        $db->connectarBD();
        $result = (new ManualInvoiceEntityReadModel())->detail($db,$data['entity_id'] ?? null);
    } elseif (($data['action'] ?? '') === 'CHECK_NIF') {
        IntranetSectionAccess::authorize((bool)($configOk ?? false), '/alumnes/genera-entitat/', IntranetSectionAccess::WRITE);
        $nif = $data['nif'] ?? null;
        if (!is_string($nif) || !preg_match('/^[A-Za-z0-9]{2,32}$/D', $nif)) throw new InvalidArgumentException('CIF/NIF invàlid',422);
        $db = new ConnexioIntranet(); $db->connectarBD();
        $stmt = $db->prepare('SELECT e.ID, e.RAO, e.ADRECA, e.POBLACIO, CASE WHEN COUNT(r.ID)=1 THEN MAX(r.NOM) ELSE NULL END, CASE WHEN COUNT(r.ID)=1 THEN MAX(r.COGNOMS) ELSE NULL END FROM entitats e LEFT JOIN entitats_resp r ON r.ID_RESP=e.ID_RESP AND r.DATAI<=CURRENT_TIMESTAMP AND (r.DATAF IS NULL OR r.DATAF>=CURRENT_TIMESTAMP) WHERE e.CIF = ? GROUP BY e.ID,e.RAO,e.ADRECA,e.POBLACIO ORDER BY e.ID LIMIT 26');
        if (!$stmt || !$stmt->bind_param('s',$nif) || !$stmt->execute() || !$stmt->store_result() || !$stmt->bind_result($id,$name,$address,$city,$first,$surname)) throw new RuntimeException('Consulta no disponible',503);
        if ($stmt->num_rows > 25) throw new RuntimeException('Massa coincidències; revisa el llistat d’entitats.',422);
        $result = [];
        while (($ok = $stmt->fetch()) === true) $result[] = ['id'=>(int)$id,'name'=>$name,'address'=>$address,'city'=>$city,'responsible_name'=>trim((string)$first.' '.(string)$surname) ?: null];
        if ($ok !== null) throw new RuntimeException('Consulta incompleta',503);
        $db->closeStmt();
    } elseif (($data['action'] ?? '') === 'VALIDATE') {
        IntranetSectionAccess::authorize((bool)($configOk ?? false), '/alumnes/genera-entitat/', IntranetSectionAccess::WRITE);
        $command = $data['command'] ?? null;
        if (!is_array($command) || count($command) !== 6 || array_diff(['action','command_id','entity_id','expected_revision','billing','contact'],array_keys($command))) throw new InvalidArgumentException('Comanda invàlida',422);
        if (!is_string($command['command_id']) || !preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/iD',$command['command_id'])) throw new InvalidArgumentException('Identificador invàlid',422);
        ManualInvoiceEntitySnapshot::input(['billing'=>$command['billing'],'contact'=>$command['contact']]);
        if ($command['action'] === 'CREATE_ENTITY') {
            if ($command['entity_id'] !== null || $command['expected_revision'] !== null) throw new InvalidArgumentException('Alta invàlida',422);
        } elseif ($command['action'] === 'UPDATE_ENTITY') {
            if (!is_int($command['entity_id']) || $command['entity_id'] < 1 || !is_string($command['expected_revision'])) throw new InvalidArgumentException('Edició invàlida',422);
            $db = new ConnexioIntranet(); $db->connectarBD();
            $current = (new ManualInvoiceEntityReadModel())->detail($db,$command['entity_id']);
            if (!hash_equals($current['revision'],$command['expected_revision'])) throw new RuntimeException('La fitxa ha canviat. Torna a obrir-la.',409);
        } else throw new InvalidArgumentException('Acció invàlida',422);
        $result = ['status'=>'VALIDATED_NOT_SAVED'];
    } elseif (($data['action'] ?? '') === 'SAVE') {
        $user = IntranetSectionAccess::authorize((bool)($configOk ?? false), '/alumnes/genera-entitat/', IntranetSectionAccess::WRITE);
        $command = $data['command'] ?? null;
        if (!is_array($command)) throw new InvalidArgumentException('Comanda invàlida',422);
        require_once $root . '/IntranetRuntimeEnvironment.php';
        IntranetRuntimeEnvironment::load();
        if (!(getenv('SIF_ENV') === 'development' && getenv('INTRA_MANUAL_ENTITY_WRITE_DEV_ENABLED') === '1' && getenv('INTRA_INDEPENDENT_ENTITY_WRITE_DEV_ENABLED') === '1')) throw new RuntimeException('Desament d’entitats temporalment desactivat',503);
        [$actor] = SifAuthenticatedActor::fromUser($user);
        $result = (new ManualInvoiceEntityWriter())->save(ManualInvoiceEntityWriterConnection::open(),$command,$actor);
    } else {
        throw new InvalidArgumentException('Acció invàlida',422);
    }
    echo json_encode(['ok'=>true,'result'=>$result],JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    $status = (int)$e->getCode();
    if ($status<400 || $status>599) $status=503;
    http_response_code($status);
    echo json_encode(['ok'=>false,'error'=>$status>=500?'Operació temporalment no disponible':$e->getMessage()],JSON_UNESCAPED_UNICODE);
} finally {
    if ($db instanceof ConnexioIntranet) $db->desconectarBD();
}
