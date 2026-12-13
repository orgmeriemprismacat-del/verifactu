<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/DeveloperInvoiceAssignmentAccess.php';
require_once dirname(__DIR__) . '/DeveloperInvoiceAssignmentPreview.php';
require_once dirname(__DIR__) . '/IntranetDevHome.php';
require_once dirname(__DIR__) . '/IntranetDevAccess.php';
require_once dirname(__DIR__) . '/SifInternalApiClient.php';

function assignmentEsc(mixed $value): string {
    return htmlspecialchars(is_scalar($value) ? (string)$value : '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
function assignmentRequireResponse(array $r): array {
    if (($r['ok'] ?? false)!==true || ($r['_http_status'] ?? null)!==200)
        throw new RuntimeException('Consulta SIF no disponible o no autoritzada',503);
    return $r;
}
function assignmentFindEnrollments(string $field, string $term): array {
    require_once dirname(__DIR__).'/ConnexioWeb.php';
    $where = match($field) {
        'id' => 'ID = ?',
        'dni' => 'UPPER(TRIM(DNI)) = UPPER(?)',
        'email' => 'LOWER(TRIM(CORREU)) = LOWER(?)',
        'name' => "UPPER(TRIM(CONCAT_WS(' ',NOM,COGNOMS))) = UPPER(?)",
        default => throw new InvalidArgumentException('Criteri d’inscripció invàlid',422),
    };
    if ($field==='id' && (!preg_match('/^[1-9][0-9]{0,9}$/D',$term) || (int)$term>2147483647))
        throw new InvalidArgumentException('ID invàlid',422);
    $reader=new ConnexioWeb();
    try {
        $reader->connectarBD();
        if ($reader->connexio->query('SELECT DATABASE()')->fetch_row()!==['web_dev'])
            throw new RuntimeException('Base WEB DEV no verificada',503);
        $stmt=$reader->prepare('SELECT ID,NOM,COGNOMS FROM inscripcions WHERE '.$where.' ORDER BY ID LIMIT 26');
        $stmt->bind_param('s',$term); $stmt->execute(); $stmt->store_result();
        $stmt->bind_result($id,$name,$surname);
        $rows=[];
        while($stmt->fetch()) $rows[]=['id'=>(int)$id,'name'=>trim((string)$name.' '.(string)$surname)];
        return $rows;
    } finally { $reader->desconectarBD(); }
}
function assignmentInvoiceFields(array $i): string {
    return assignmentEsc($i['num_visible'] ?? '') . ' · ' . assignmentEsc($i['billing']['name'] ?? '')
        . ' · ' . assignmentEsc($i['totals']['total'] ?? '') . ' € · ' . assignmentEsc($i['estat_cobrament'] ?? '');
}

try {
    header('Cache-Control: private, no-store, max-age=0');
    header('Referrer-Policy: no-referrer');
    header('X-Content-Type-Options: nosniff');
    [$user,$actor,$roles]=DeveloperInvoiceAssignmentAccess::open();
    $csrf=IntranetMutationCsrf::token(DeveloperInvoiceAssignmentAccess::CSRF);
    $logout=$_SESSION['dev_csrf'] ?? null;
    if (!is_string($logout) || $logout==='') throw new RuntimeException('Sessió incompleta',401);
    $method=$_SERVER['REQUEST_METHOD'] ?? '';
    if (!in_array($method,['GET','POST'],true) || $_GET!==[]) throw new RuntimeException('Petició invàlida',405);
    $results=[]; $invoice=null; $detail=[]; $observations=[]; $totals=null; $message=''; $reason=''; $rows=[]; $enrollmentMatches=[];
    if ($method==='POST') {
        DeveloperInvoiceAssignmentAccess::assertPost($_SERVER,$_POST,$csrf);
        $action=$_POST['action'] ?? '';
        if (!in_array($action,['search','select','enrollments','preview'],true)) throw new RuntimeException('Operació no disponible',403);
        try {
            DeveloperInvoiceAssignmentAccess::assertReadEndpoint(getenv('SIF_INTERNAL_API_URL'),
                getenv('SIF_INTERNAL_API_SIGNED_PATH') ?: '/api/factures/query.php','/api/factures/query.php');
            DeveloperInvoiceAssignmentAccess::assertReadEndpoint(getenv('SIF_STUDENT_ECONOMIC_API_URL'),
                getenv('SIF_INTERNAL_STUDENT_ECONOMICS_SIGNED_PATH') ?: '/api/students/economics.php','/api/students/economics.php');
            $client=new SifInternalApiClient();
            if ($action==='search') {
                $field=$_POST['field'] ?? '';
                $term=$_POST['term'] ?? '';
                if (!is_string($field) || !in_array($field,['num_visible','uuid_factura','billing_nif','billing_email'],true)
                    || !is_string($term) || trim($term)==='' || strlen($term)>190) throw new InvalidArgumentException('Cerca invàlida',422);
                $term=trim($term);
                if ($field==='uuid_factura') $term=DeveloperInvoiceAssignmentPreview::uuid($term);
                $r=assignmentRequireResponse($client->searchInvoices($actor,$roles,[$field=>$term],25));
                $results=$r['results'] ?? [];
                if (!is_array($results)) throw new RuntimeException('Resposta de cerca no vàlida',503);
                if ($results===[]) $message='No s’han trobat factures visibles.';
                elseif (!empty($r['has_more'])) $message='Hi ha més resultats: concreta la cerca.';
            } else {
                $uuid=DeveloperInvoiceAssignmentPreview::uuid($_POST['uuid'] ?? null);
                $detail=assignmentRequireResponse($client->viewInvoice($actor,$roles,$uuid));
                $invoice=$detail['invoice'] ?? null;
                if (!is_array($invoice) || strtolower((string)($invoice['uuid_factura'] ?? ''))!==$uuid
                    || !is_array($invoice['totals'] ?? null) || !is_array($invoice['billing'] ?? null))
                    throw new RuntimeException('Factura no disponible',503);
                if ($action==='enrollments') {
                    $field=$_POST['enrollment_field'] ?? '';
                    $term=$_POST['enrollment_term'] ?? '';
                    if (!is_string($field) || !is_string($term) || trim($term)==='' || strlen($term)>190)
                        throw new InvalidArgumentException('Cerca d’inscripció invàlida',422);
                    $enrollmentMatches=assignmentFindEnrollments($field,trim($term));
                    if (count($enrollmentMatches)>25) { array_pop($enrollmentMatches); $message='Més de 25 coincidències: concreta la cerca.'; }
                    elseif ($enrollmentMatches===[]) $message='No s’han trobat inscripcions.';
                }
                if ($action==='preview') {
                    $reason=$_POST['reason'] ?? '';
                    if (!is_string($reason) || strlen(trim($reason))<5 || strlen($reason)>500)
                        throw new InvalidArgumentException('Indica un motiu de 5 a 500 caràcters',422);
                    $rows=DeveloperInvoiceAssignmentPreview::rows($_POST['ids'] ?? null,$_POST['amounts'] ?? null);
                    $totals=DeveloperInvoiceAssignmentPreview::totals($rows,DeveloperInvoiceAssignmentPreview::cents($invoice['totals']['total'] ?? null));
                    foreach ($rows as $id=>$amount) {
                        $economic=assignmentRequireResponse($client->viewStudentEconomics($actor,$roles,$id));
                        if (($economic['read_only'] ?? false)!==true || ($economic['projection'] ?? null)!=='FULL'
                            || (int)($economic['person']['anchor_enrollment_id'] ?? 0)!==$id
                            || !is_array($economic['enrollments'] ?? null) || !is_array($economic['fact_rels'] ?? null))
                            throw new RuntimeException('No hi ha una consulta econòmica completa',503);
                        $matches=array_values(array_filter($economic['enrollments'],static fn($e)=>is_array($e) && (int)($e['ID'] ?? 0)===$id));
                        if (count($matches)!==1) throw new RuntimeException('Inscripció no disponible',503);
                        $e=$matches[0];
                        $links=array_values(array_filter($economic['fact_rels'],static fn($f)=>is_array($f) && (int)($f['SOURCE_ID'] ?? 0)===$id));
                        $observations[]=['id'=>$id,'name'=>trim((string)($e['NOM'] ?? '').' '.(string)($e['COGNOMS'] ?? '')),
                            'amount'=>$amount,'related'=>count($links)];
                    }
                    $message='Proposta de revisió preparada. No s’ha comprovat la cobertura disponible ni s’ha desat cap assignació.';
                }
            }
        } catch (Throwable $e) {
            $totals=null; $observations=[];
            $message=$e instanceof InvalidArgumentException ? $e->getMessage() : 'No s’ha pogut completar la consulta. Revisa permisos o configuració SIF.';
            error_log('DEVELOPER_INVOICE_ASSIGNMENT_READ_FAILED class='.get_class($e));
        }
    }
    ob_start();
    ?>
    <section class="container-fluid py-3">
      <h2>Assignar factura a inscripcions</h2>
      <p class="alert alert-warning">DEV · Només Developer. Consultes i proposta de revisió. No es pot confirmar ni modificar cap factura o cobrament.</p>
      <?php if ($message!==''): ?><p role="status" class="alert alert-info"><?=assignmentEsc($message)?></p><?php endif; ?>
      <div class="card mb-3"><div class="card-body">
      <h3>1. Cercar factura existent</h3>
      <form method="post" action="<?=DeveloperInvoiceAssignmentAccess::ROUTE?>">
        <input type="hidden" name="csrf" value="<?=assignmentEsc($csrf)?>">
        <input type="hidden" name="action" value="search">
        <label for="assignment-field">Criteri</label>
        <select class="form-select" id="assignment-field" name="field">
          <option value="num_visible">Número fiscal</option><option value="uuid_factura">UUID</option>
          <option value="billing_nif">NIF del destinatari</option><option value="billing_email">Correu fiscal</option>
        </select>
        <label for="assignment-term">Valor exacte</label>
        <input class="form-control" id="assignment-term" name="term" required maxlength="190">
        <button class="btn btn-primary mt-2" type="submit">Cercar</button>
      </form>
      <?php foreach ($results as $result): $i=$result['invoice'] ?? null; if (!is_array($i)) continue; ?>
      <form class="border rounded p-2 mt-2" method="post" action="<?=DeveloperInvoiceAssignmentAccess::ROUTE?>">
        <input type="hidden" name="csrf" value="<?=assignmentEsc($csrf)?>">
        <input type="hidden" name="action" value="select">
        <input type="hidden" name="uuid" value="<?=assignmentEsc($i['uuid_factura'] ?? '')?>">
        <p><?=assignmentInvoiceFields($i)?></p><button class="btn btn-outline-primary" type="submit">Seleccionar factura</button>
      </form>
      <?php endforeach; ?>
      </div></div>
      <?php if (is_array($invoice)): ?>
      <div class="card mb-3"><div class="card-body">
        <h3>2. Factura seleccionada</h3>
        <p><?=assignmentInvoiceFields($invoice)?></p>
        <p>Tipus: <?=assignmentEsc($invoice['tipus_factura'] ?? '')?> · Estat fiscal: <?=assignmentEsc($invoice['estat_factura'] ?? '')?> · AEAT: <?=assignmentEsc($invoice['estat_aeat'] ?? '')?></p>
        <p>Relacions actuals: <?=count($detail['relations'] ?? [])?> · Moviments registrats: <?=count($detail['payments'] ?? [])?></p>
        <p>La disponibilitat real d’assignació encara no està certificada.</p>
        <?php foreach (($detail['lines'] ?? []) as $line): if (!is_array($line)) continue; ?>
          <p><?=assignmentEsc($line['CONCEPTE'] ?? '')?> · <?=assignmentEsc($line['TOTAL'] ?? '')?> €</p>
        <?php endforeach; ?>
        <h3>3. Inscripcions i imports proposats</h3>
        <form method="post" class="border rounded p-2 mb-3" action="<?=DeveloperInvoiceAssignmentAccess::ROUTE?>">
          <input type="hidden" name="csrf" value="<?=assignmentEsc($csrf)?>">
          <input type="hidden" name="action" value="enrollments">
          <input type="hidden" name="uuid" value="<?=assignmentEsc($invoice['uuid_factura'])?>">
          <label for="enrollment-field">Cercar inscripcions (identificació, no elegibilitat)</label>
          <select class="form-select" id="enrollment-field" name="enrollment_field">
            <option value="id">ID inscripció</option><option value="dni">DNI</option>
            <option value="email">Correu</option><option value="name">Nom i cognoms exactes</option>
          </select>
          <label for="enrollment-term">Valor exacte</label>
          <input class="form-control" id="enrollment-term" name="enrollment_term" required maxlength="190">
          <button type="submit" class="btn btn-outline-primary mt-2">Cercar inscripcions</button>
        </form>
        <?php if ($enrollmentMatches!==[]): ?>
        <table class="table"><thead><tr><th>ID</th><th>Alumne</th></tr></thead><tbody>
          <?php foreach($enrollmentMatches as $m): ?><tr><td><?=assignmentEsc($m['id'])?></td><td><?=assignmentEsc($m['name'])?></td></tr><?php endforeach; ?>
        </tbody></table>
        <p>Introdueix només els IDs que vols revisar a la taula següent.</p>
        <?php endif; ?>
        <form method="post" action="<?=DeveloperInvoiceAssignmentAccess::ROUTE?>">
          <input type="hidden" name="csrf" value="<?=assignmentEsc($csrf)?>">
          <input type="hidden" name="action" value="preview">
          <input type="hidden" name="uuid" value="<?=assignmentEsc($invoice['uuid_factura'])?>">
          <div class="table-responsive"><table class="table"><thead><tr><th>ID inscripció</th><th>Import proposat (€)</th></tr></thead><tbody>
          <?php $entries=array_keys($rows); for($n=0;$n<10;$n++): $id=$entries[$n] ?? ''; ?>
          <tr><td><input class="form-control" aria-label="ID inscripció <?=$n+1?>" name="ids[]" inputmode="numeric" maxlength="10" value="<?=assignmentEsc($id)?>"></td>
          <td><input class="form-control" aria-label="Import <?=$n+1?>" name="amounts[]" inputmode="decimal" maxlength="12" value="<?=$id!=='' ? assignmentEsc(number_format($rows[$id]/100,2,'.','')) : ''?>"></td></tr>
          <?php endfor; ?></tbody></table></div>
          <label for="assignment-reason">Motiu i evidència de correspondència</label>
          <textarea class="form-control" id="assignment-reason" name="reason" required minlength="5" maxlength="500"><?=assignmentEsc($reason)?></textarea>
          <button type="submit" class="btn btn-primary mt-2">Previsualitzar proposta</button>
        </form>
      </div></div>
      <?php endif; ?>
      <?php if ($totals!==null): ?>
      <div class="card mb-3"><div class="card-body"><h3>4. Revisió (no vinculant)</h3>
        <table class="table"><thead><tr><th>ID</th><th>Alumne</th><th>Import proposat</th><th>Relacions detectades*</th></tr></thead><tbody>
        <?php foreach($observations as $o): ?><tr><td><?=assignmentEsc($o['id'])?></td><td><?=assignmentEsc($o['name'])?></td><td><?=DeveloperInvoiceAssignmentPreview::money($o['amount'])?></td><td><?=assignmentEsc($o['related'])?></td></tr><?php endforeach; ?>
        </tbody></table>
        <p>*Relacions amb identificador coincident; no acrediten cobertura fiscal ni absència de conflictes.</p>
        <p>Import proposat: <?=DeveloperInvoiceAssignmentPreview::money($totals['proposed'])?> · Diferència respecte al total original: <?=DeveloperInvoiceAssignmentPreview::money($totals['difference'])?></p>
        <p>Falten la validació canònica de cobertura, receptor, servei, pagaments i concurrència. No es pot desar.</p>
        <button class="btn btn-secondary" type="button" disabled>Confirmar assignació (pendent SIF)</button>
      </div></div>
      <?php endif; ?>
    </section>
    <?php
    $content=(string)ob_get_clean();
    $reader=new ConnexioIntranet();
    try {
        $reader->connectarBD();
        $shell=IntranetDevHome::render($reader,$user,'','<input type="hidden" name="csrf" value="'.assignmentEsc($logout).'">',null,
            ['route'=>DeveloperInvoiceAssignmentAccess::ROUTE,'content'=>$content]);
    } finally { $reader->desconectarBD(); }
    IntranetDevAccess::renderDeveloperInvoiceAssignmentPortal($shell);
} catch (Throwable $e) {
    $status=(int)$e->getCode();
    http_response_code(in_array($status,[401,403,404,405,422],true)?$status:503);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Apartat no disponible o accés no autoritzat.';
}
