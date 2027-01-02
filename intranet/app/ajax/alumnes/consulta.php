<?php
declare(strict_types=1);

/**
 * DEV-only, allowlisted adapter of the original Consulta / Modifica alumne.
 * It does not expose legacy GET writers or change/cancellation operations.
 */
header('Cache-Control: private, no-store, max-age=0');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');

$root = dirname(__DIR__, 3);



$renderJson = static function (array $payload, int $status = 200): void {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
};
$fail = static function (int $status, string $message) use ($renderJson): void {
    $renderJson(['ok' => false, 'message' => $message], $status);
};
$hasExactFields = static function (array $input, array $expected): bool {
    // Strict allowlist without depending on JSON object insertion order.
    return count($input) === count($expected)
        && array_diff(array_keys($input), $expected) === [];
};
$positiveId = static function (mixed $raw): int {
    if (!is_string($raw) || preg_match('/^[1-9][0-9]{0,9}$/D', $raw) !== 1
        || (int) $raw > 2147483647) throw new RuntimeException('Identificador invàlid', 422);
    return (int) $raw;
};
$readString = static function (mixed $value, int $max = 150): string {
    if (!is_string($value) || strlen($value) > $max * 4
        || preg_match('/\A.{0,'.$max.'}\z/usD', $value) !== 1
        || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $value) === 1) {
        throw new RuntimeException('Camp de consulta invàlid', 422);
    }
    return trim($value);
};
$studentId = static function (mixed $value) use ($readString): string {
    $value = $readString($value, 32);
    if ($value === '' || preg_match('~^[a-z0-9./ -]{1,32}$~iD', $value) !== 1) {
        throw new RuntimeException('Document identificatiu invàlid', 422);
    }
    return $value;
};
$body = static function (int $maxBytes = 16384): array {
    if (preg_match('~^application/json(?:\\s*;\\s*charset=utf-8)?$~iD',
        (string) ($_SERVER['CONTENT_TYPE'] ?? '')) !== 1) {
        throw new RuntimeException('Cal JSON', 415);
    }
    $raw = file_get_contents('php://input', false, null, 0, $maxBytes + 1);
    if (!is_string($raw) || strlen($raw) > $maxBytes) throw new RuntimeException('Petició massa gran', 413);
    try { $data = json_decode($raw, true, 12, JSON_THROW_ON_ERROR); }
    catch (JsonException $error) { throw new RuntimeException('JSON invàlid', 422, $error); }
    if (!is_array($data) || array_is_list($data)) throw new RuntimeException('Objecte JSON requerit', 422);
    return $data;
};

$stage = 'REQUEST';
try {
    require_once $root . '/app/IntranetStudentConsultationAccess.php';
    $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? ''));
    $action = $_GET['action'] ?? null;
    $getActions = ['page'];
    $postReadActions = ['search', 'list', 'student', 'notes', 'enrollment_academic', 'personal_fields', 'identity_fields', 'identity_preview', 'identity_projection_fields', 'identity_projection_preview', 'enrollment_kind', 'refund_summary', 'economic_history', 'enrollment_invoices', 'course_change_context', 'course_change_target', 'course_change_preview', 'cancellation_context', 'withdrawal_transfer_options', 'withdrawal_transfer_preview', 'enrollment_campus', 'wallet_summary', 'wallet_intake_list', 'wallet_intake_preview', 'wallet_transfer_preview', 'wallet_transfer_draft'];
    $postActions = ['add_note', 'hide_note', 'personal_save', 'identity_save', 'identity_projection_save', 'terms_preview', 'terms_confirm', 'payer_v2', 'cancellation_command', 'withdrawal_transfer_confirm', 'wallet_intake_confirm', 'wallet_transfer_confirm', 'wallet_transfer_recover'];
    $postReadActions[]='usoc_entity_transfer_preview';
    $postReadActions[]='usoc_entity_transfer_history';
    $postActions[]='usoc_entity_transfer_confirm';
    $postActions[]='usoc_entity_transfer_recover';
    $postReadActions=array_merge($postReadActions,['wallet_multi_origin_draft','wallet_multi_origin_preview','usoc_entity_invoice_preview','usoc_student_invoice_preview']);
    $postActions=array_merge($postActions,['wallet_multi_origin_confirm','wallet_multi_origin_recover','usoc_entity_invoice_confirm','usoc_entity_invoice_recover','usoc_student_invoice_confirm','usoc_student_invoice_recover']);
    $postReadActions=array_merge($postReadActions,['gift_right_draft','gift_right_preview']);
    $postReadActions=array_merge($postReadActions,['gift_course_draft','gift_course_preview','enrollment_invoice_query','legacy_enrollment_invoices','legacy_enrollment_invoice_preview','legacy_enrollment_invoice_pdf']);
    $postActions=array_merge($postActions,['gift_right_confirm','gift_right_recover']);
    $postActions=array_merge($postActions,['gift_course_confirm','gift_course_recover']);
    $postActions[]='course_change_command';
    $postReadActions[]='payment_balances';
    $postReadActions[]='wallet_case_preview';
    $postActions[]='wallet_case_confirm';
    $postReadActions[]='wallet_retention_preview';
    $postActions[]='wallet_retention_confirm';
    if (!is_string($action) || !in_array(
        $action, array_merge($getActions, $postReadActions, $postActions), true
    )) {
        throw new RuntimeException('Operació desconeguda', 404);
    }
    if ($method !== 'GET' && $method !== 'POST') throw new RuntimeException('Mètode no permès', 405);
    if (($method === 'GET' && !in_array($action, $getActions, true))
        || ($method === 'POST' && !in_array($action, array_merge($postReadActions, $postActions), true))) {
        throw new RuntimeException('Operació no admesa', 405);
    }
    $write = $method === 'POST' && in_array($action, $postActions, true);
    $stage = 'SESSION_ACL';
    [$user, $actor] = IntranetStudentConsultationAccess::open($write);
    $stage = 'CSRF';
    if ($method === 'POST' && in_array($action, $postReadActions, true)) {
        // Read-only POST: CSRF yes, but do NOT require WRITE authorization.
        require_once $root . '/app/IntranetMutationCsrf.php';
        IntranetMutationCsrf::assertValid(IntranetStudentConsultationAccess::CSRF_SCOPE, $_SERVER);
    }
    $stage = 'ACTION';
    $projectionReadable = getenv('SIF_ENV')==='development'
        && getenv('INTRA_ACADEMIC_IDENTITY_PROJECTION_READ_ENABLED')==='1';
    $loadProjection = static function () use ($root): void {
        require_once $root.'/app/IntranetAcademicIdentityProjection.php';
    };
    $legacyRenderer = static function () use ($root,$user): Intranet {
        require_once $root.'/app/Intranet.php';
        require_once $root.'/app/Date.php';
        $intranet = new Intranet(serialize($user), true);
        $intranet->setUrl(IntranetStudentConsultationAccess::ROUTE);
        return $intranet;
    };

    if (in_array($action, ['identity_fields','identity_preview','identity_save','identity_projection_fields','identity_projection_preview','identity_projection_save'],true)) {
        IntranetStudentConsultationAccess::requireEditPermission($user);
        require_once $root.'/app/IntranetStudentIdentityEditor.php';
        $input = $body(5000);
        $loadProjection();
        $projection = str_starts_with($action,'identity_projection_');
        $save = in_array($action,['identity_save','identity_projection_save'],true);
        $preview = in_array($action,['identity_preview','identity_projection_preview'],true);
        $fields = $save || $preview ? ['scope','id','dni','expected','proposed','reason'] : ['scope','id','dni'];
        if ($save) $fields[] = 'ticket';
        if ($projection && ($preview || $save) && array_key_exists('linked',$input)) {
            if (!is_bool($input['linked'])) throw new RuntimeException('Àmbit vinculat invàlid',422);
            $fields[]='linked';
        }
        if (!$hasExactFields($input, $fields)
            || !is_string($input['scope']) || (($preview || $save) && (!is_array($input['expected'])
                || !is_array($input['proposed']) || !is_string($input['reason'])))
            || ($save && (!is_string($input['ticket']) || strlen($input['ticket'])>110))) {
            throw new RuntimeException('Camps d’identitat invàlids',422);
        }
        $id = $positiveId($input['id']);
        $dni = $studentId($input['dni']);
        if ($projection) {
            $renderJson($save || $preview ? IntranetAcademicIdentityProjection::run($input['scope'],$id,$dni,$input['expected'],$input['proposed'],$input['reason'],$actor,$save?$input['ticket']:null,$input['linked']??false)
                : IntranetAcademicIdentityProjection::snapshot($input['scope'],$id,$dni));
            return;
        }
        if (IntranetAcademicIdentityProjection::readable()) throw new RuntimeException('Utilitza la correcció acadèmica separada.',409);
        if ($save) {
            require_once $root.'/app/IntranetStudentIdentityWriter.php';
            $renderJson(['ok'=>true]+IntranetStudentIdentityWriter::run(
                $input['scope'],$id,$dni,$input['expected'],$input['proposed'],$input['reason'],$actor,$input['ticket']));
            return;
        }
        $renderJson($preview
            ? IntranetStudentIdentityEditor::preview($input['scope'],$id,$dni,$input['expected'],$input['proposed'],$input['reason'],$actor)
            : IntranetStudentIdentityEditor::snapshot($input['scope'],$id,$dni));
        return;
    }
    if (in_array($action,['legacy_enrollment_invoices','legacy_enrollment_invoice_preview','legacy_enrollment_invoice_pdf'],true)) {
        $input=$body(1000);
        $pdf=$action==='legacy_enrollment_invoice_pdf';
        $document=$action!=='legacy_enrollment_invoices';
        if (!$hasExactFields($input,$document?['id','dni','document_id']:['id','dni']))
            throw new RuntimeException('Consulta WEB invàlida',422);
        $stage=$document?'LEGACY_INVOICE_DOCUMENT':'LEGACY_INVOICE_LIST';
        require_once $root.'/app/IntranetLegacyEnrollmentInvoices.php';
        $result=IntranetLegacyEnrollmentInvoices::read($user,$positiveId($input['id']),$studentId($input['dni']),
            $document?$positiveId($input['document_id']):null,$document&&!$pdf);
        if (!$document) { $renderJson($result); return; }
        $stage=$pdf?'LEGACY_INVOICE_PDF':'LEGACY_INVOICE_PREVIEW';
        $bytes=$pdf?IntranetLegacyEnrollmentInvoices::pdf($result):IntranetLegacyEnrollmentInvoices::preview($result);
        // Recheck the authorized source after rendering; refuse stale copies.
        $stage='LEGACY_INVOICE_RECHECK';
        if ($result!==IntranetLegacyEnrollmentInvoices::read($user,$positiveId($input['id']),$studentId($input['dni']),$positiveId($input['document_id']),!$pdf))
            throw new RuntimeException('Ha canviat el document WEB. Actualitza les factures.',409);
        if ($pdf) {
            header('Content-Type: application/pdf');
            header('Content-Disposition: inline; filename="factura-historica.pdf"');
        } else {
            // No executable content in the HTML preview, even if opened directly.
            header("Content-Security-Policy: sandbox; default-src 'none'; img-src data:; style-src 'unsafe-inline'; form-action 'none'; base-uri 'none'");
            header('Content-Type: text/html; charset=utf-8');
        }
        echo $bytes;
        return;
    }
    if ($action==='enrollment_invoice_query') {
        $input=$body(1000);
        if (!$hasExactFields($input,['id','dni','offset']) || !is_int($input['offset']) || $input['offset']<0 || $input['offset']>1000000)
            throw new RuntimeException('Consulta invàlida',422);
        require_once $root.'/app/IntranetEnrollmentInvoiceQuery.php';
        $renderJson(IntranetEnrollmentInvoiceQuery::read($user,$positiveId($input['id']),$studentId($input['dni']),$input['offset']));
        return;
    }
    if (in_array($action,['economic_history','enrollment_invoices'],true)) {
        $input = $body(1000);
        if (!$hasExactFields($input, ['id','dni'])) throw new RuntimeException('Consulta invàlida',422);
        require_once $root.'/app/IntranetEnrollmentEconomicHistory.php';
        if ($action==='enrollment_invoices') {
            require_once $root.'/app/LegacyInvoiceReadAuthorization.php';
            LegacyInvoiceReadAuthorization::assertCanView($user,'/alumnes/factura/');
        }
        $renderJson(IntranetEnrollmentEconomicHistory::read($user,$positiveId($input['id']),$studentId($input['dni']),$action==='enrollment_invoices'));
        return;
    }
    if (in_array($action,['withdrawal_transfer_options','withdrawal_transfer_preview','withdrawal_transfer_confirm'],true)) {
        require_once $root.'/app/IntranetStudentWithdrawalTransfer.php';
        $renderJson(IntranetStudentWithdrawalTransfer::run($user,$action,$body(1800)));
        return;
    }
    if (in_array($action,['wallet_case_preview','wallet_case_confirm'],true)) {
        $confirm=$action==='wallet_case_confirm';
        $fields=['id','dni','intent','payment','kind','duplicate_of','cents','reason'];
        if ($confirm) $fields[]='review_token';
        $input=$body(5000);
        if (!$hasExactFields($input,$fields)) throw new RuntimeException('Consulta invàlida',422);
        require_once $root.'/app/IntranetEnrollmentWalletReader.php';
        $result=IntranetEnrollmentWalletReader::operatorRequest($user,$positiveId($input['id']),$studentId($input['dni']),$input,$confirm);
        $renderJson($result,$result['ok']?200:409);
        return;
    }
    if (in_array($action,['wallet_retention_preview','wallet_retention_confirm'],true)) {
        $confirm=$action==='wallet_retention_confirm';
        $input=$body(6400);
        $fields=['id','dni','case_id'];
        if ($confirm) $fields=array_merge($fields,['version','agreement','reason','selected','review_token']);
        if (!$hasExactFields($input,$fields)) throw new RuntimeException('Consulta invàlida',422);
        require_once $root.'/app/IntranetWalletRetention.php';
        $renderJson(IntranetWalletRetention::run($user,$positiveId($input['id']),$studentId($input['dni']),$input,$confirm));
        return;
    }
    if (in_array($action,['wallet_intake_list','wallet_intake_preview','wallet_intake_confirm'],true)) {
        $input=$body(1200);
        $fields=match($action) {
            'wallet_intake_list'=>['id','dni','after'],
            'wallet_intake_preview'=>['id','dni','request_id'],
            default=>['id','dni','request_id','review_token'],
        };
        if (!$hasExactFields($input,$fields)) throw new RuntimeException('Consulta invàlida',422);
        require_once $root.'/app/IntranetEnrollmentWalletReader.php';
        $renderJson(IntranetEnrollmentWalletReader::intake($user,$positiveId($input['id']),$studentId($input['dni']),$action,$input));
        return;
    }
    if($action==='usoc_entity_transfer_history'){
        $input=$body(500);
        if(!$hasExactFields($input,['id','dni']))throw new RuntimeException('Consulta invàlida',422);
        require_once $root.'/app/IntranetEnrollmentWalletReader.php';
        $renderJson(IntranetEnrollmentWalletReader::usocEntityInvoice($user,$positiveId($input['id']),$studentId($input['dni']),$action,$input));
        return;
    }
    if(in_array($action,['usoc_entity_transfer_preview','usoc_entity_transfer_confirm','usoc_entity_transfer_recover'],true)){
        $input=$body(15000);$fields=['id','dni','request_id','origin'];
        if($action!=='usoc_entity_transfer_recover'&&array_key_exists('funding',$input))$fields[]='funding';
        if($action!=='usoc_entity_transfer_recover'&&array_key_exists('amount_cents',$input))$fields[]='amount_cents';
        if($action==='usoc_entity_transfer_confirm')$fields[]='review_token';
        if(!$hasExactFields($input,$fields))throw new RuntimeException('Consulta invàlida',422);
        $input['origin']=$positiveId($input['origin']);
        require_once $root.'/app/IntranetEnrollmentWalletReader.php';
        $renderJson(IntranetEnrollmentWalletReader::usocEntityInvoice($user,$positiveId($input['id']),$studentId($input['dni']),$action,$input));
        return;
    }
    if(in_array($action,['usoc_entity_invoice_preview','usoc_entity_invoice_confirm','usoc_entity_invoice_recover','usoc_student_invoice_preview','usoc_student_invoice_confirm','usoc_student_invoice_recover'],true)){
        $input=$body(5000);$fields=['id','dni','request_id'];
        if(!str_ends_with($action,'_recover')){
            $fields[]='billing';
            if(str_starts_with($action,'usoc_student_invoice_'))$fields[]='collection';
        }
        if(str_ends_with($action,'_confirm')){$fields[]='review_token';$fields[]='delivery';}
        if(!$hasExactFields($input,$fields))throw new RuntimeException('Consulta invàlida',422);
        require_once $root.'/app/IntranetEnrollmentWalletReader.php';
        $renderJson(IntranetEnrollmentWalletReader::usocEntityInvoice($user,$positiveId($input['id']),$studentId($input['dni']),$action,$input));
        return;
    }
    if(in_array($action,['wallet_multi_origin_draft','wallet_multi_origin_preview','wallet_multi_origin_confirm','wallet_multi_origin_recover'],true)){
        $input=$body(12000);$fields=['id','dni','request_id','origins'];
        if($action==='wallet_multi_origin_confirm')$fields[]='review_token';
        if(!$hasExactFields($input,$fields)||!is_array($input['origins'])||!array_is_list($input['origins'])
            ||count($input['origins'])<2||count($input['origins'])>10)throw new RuntimeException('Consulta invàlida',422);
        foreach($input['origins'] as &$origin){
            $keys=['id','dni'];if($action==='wallet_multi_origin_draft')$keys[]='amount_cents';
            if(!is_array($origin)||!$hasExactFields($origin,$keys))throw new RuntimeException('Origen invàlid',422);
            $origin['id']=$positiveId($origin['id']);$origin['dni']=$studentId($origin['dni']);
        }
        unset($origin);
        require_once $root.'/app/IntranetEnrollmentWalletReader.php';
        $renderJson(IntranetEnrollmentWalletReader::multiOrigin($user,$positiveId($input['id']),$studentId($input['dni']),$action,$input));
        return;
    }
    if (in_array($action,['wallet_transfer_preview','wallet_transfer_confirm','wallet_transfer_recover','wallet_transfer_draft'],true)) {
        $input=$body(9000);
        $fields=['id','dni','counterpart','direction','request_id'];
        if(in_array($action,['wallet_transfer_preview','wallet_transfer_confirm'],true)&&array_key_exists('usoc_funding',$input))
            $fields[]='usoc_funding';
        if ($action==='wallet_transfer_confirm') {
            $fields[]='review_token';$fields[]='reason';
            if(array_key_exists('amount_cents',$input))$fields[]='amount_cents';
        }
        if ($action==='wallet_transfer_draft') $fields[]='amount_cents';
        if (!$hasExactFields($input,$fields)) throw new RuntimeException('Consulta invàlida',422);
        require_once $root.'/app/IntranetEnrollmentWalletReader.php';
        $renderJson(IntranetEnrollmentWalletReader::transfer($user,$positiveId($input['id']),$studentId($input['dni']),
            $positiveId($input['counterpart']),$action,$input));
        return;
    }
    if(in_array($action,['gift_course_draft','gift_course_preview','gift_course_confirm','gift_course_recover'],true)){
        $input=$body(1200);$fields=['id','dni','year','month','course','request_id'];
        if($action==='gift_course_confirm')$fields[]='review_token';
        if(!$hasExactFields($input,$fields))throw new RuntimeException('Consulta invàlida',422);
        require_once $root.'/app/IntranetEnrollmentWalletReader.php';
        $renderJson(IntranetEnrollmentWalletReader::giftCourseChange($user,$positiveId($input['id']),$studentId($input['dni']),$action,$input));
        return;
    }
    if(in_array($action,['gift_right_draft','gift_right_preview','gift_right_confirm','gift_right_recover'],true)){
        $input=$body(1200);$fields=['id','dni','counterpart','request_id'];
        if($action==='gift_right_confirm')$fields[]='review_token';
        if(!$hasExactFields($input,$fields))throw new RuntimeException('Consulta invàlida',422);
        require_once $root.'/app/IntranetEnrollmentWalletReader.php';
        $renderJson(IntranetEnrollmentWalletReader::giftRight($user,$positiveId($input['id']),$studentId($input['dni']),
            $positiveId($input['counterpart']),$action,$input));
        return;
    }
    if ($action === 'payment_balances') {
        $input=$body(2000);
        if (!$hasExactFields($input,['ids','dni'])||!is_array($input['ids'])) throw new RuntimeException('Consulta invàlida',422);
        require_once $root.'/app/IntranetEnrollmentBalanceReader.php';
        $renderJson(IntranetEnrollmentBalanceReader::read($user,$input['ids'],$studentId($input['dni'])));
        return;
    }
    if ($action === 'wallet_summary') {
        $stage = 'WALLET_SUMMARY_INPUT';
        $input=$body(1000);
        if (!$hasExactFields($input,['id','dni'])) throw new RuntimeException('Consulta invàlida',422);
        require_once $root.'/app/IntranetEnrollmentWalletReader.php';
        $renderJson(IntranetEnrollmentWalletReader::read($user,$positiveId($input['id']),$studentId($input['dni']),
            static function (string $checkpoint) use (&$stage): void { $stage=$checkpoint; }));
        return;
    }
    if ($action === 'refund_summary') {
        $input = $body(1000);
        if (!$hasExactFields($input, ['dni'])) throw new RuntimeException('Consulta invàlida', 422);
        require_once $root . '/app/IntranetEnrollmentRefundSummary.php';
        $renderJson(IntranetEnrollmentRefundSummary::read($user, $actor, $studentId($input['dni'])));
        return;
    }
    if ($action === 'page' || $action === 'search') {
        require_once $root.'/app/IntranetStudentSearchReader.php';
    }
    if ($action === 'page') {
        $stage = 'WEB_SEARCH_CATALOG';
        header('Content-Type: text/html; charset=utf-8');
        echo IntranetStudentSearchReader::render(IntranetStudentSearchReader::catalog());
        return;
    }
    if ($action === 'search') {
        $stage = 'FILTERS';
        header('Content-Type: application/json; charset=utf-8');
        $input = $body(6000);
        if (!$hasExactFields($input, ['filters'])) {
            throw new RuntimeException('Filtres invàlids', 422);
        }
        $filters = $input['filters'];
        if (!is_array($filters) || array_is_list($filters)) {
            throw new RuntimeException('Filtres invàlids', 422);
        }
        // The original search predicates and their AND/intersection semantics.
        // The isolated WEB reader uses the same fixed columns and LIKE semantics.
        $originalFilters = [
            'dni' => 'buscaDNIDni', 'email' => 'buscaDNICorreu',
            'nom' => 'buscaDNINom', 'cog' => 'buscaDNICog',
            'tel' => 'buscaDNITel', 'any' => 'buscaDNIAny',
            'mes' => 'buscaDNIMes', 'curs' => 'buscaDNICurs',
            'inscrit' => 'buscaDNIInsc', 'cert' => 'buscaDNICert',
            'poblacio' => 'buscaDNIPobl', 'perfil' => 'buscaDNIPerf',
            'titol' => 'buscaDNITitol', 'com-ha-pagat' => 'buscaDNIComPag',
            'obs-pag' => 'buscaDNIObsPag', 'reclamat' => 'buscaDNIRec',
            'obs' => 'buscaDNIObs', 'comentaris' => 'buscaDNIComent',
            'data-baixa' => 'buscaDNIDatBaix', 'perenne' => 'buscaDNIPerenne',
        ];
        if (array_diff(array_keys($filters), array_keys($originalFilters)) !== []) {
            throw new RuntimeException('Filtre desconegut', 422);
        }
        // Validate every supplied filter, even if an earlier intersection
        // would be empty. The result limit applies to the final intersection.
        $activeFilters = [];
        foreach ($originalFilters as $field => $sqlKey) {
            if (!array_key_exists($field, $filters)) continue;
            $value = $readString($filters[$field], 100);
            if ($value !== '') $activeFilters[$field] = $value;
        }
        if ($activeFilters === []) throw new RuntimeException('Indica algun criteri de cerca', 422);
        $ids = null;
        $aliasUnavailable = false;
        $paymentMethod = $activeFilters['com-ha-pagat'] ?? null;
        $web = new ConnexioWeb();
        try {
            if (array_diff_key($activeFilters,['com-ha-pagat'=>true])!==[]) {
                $stage = 'WEB_SEARCH_CONNECT';
                $web->connectarBD();
            }
            foreach ($activeFilters as $field => $value) {
                if ($field === 'com-ha-pagat') continue;
                $stage = 'WEB_SEARCH_' . strtoupper(str_replace('-', '_', $field));
                $values = IntranetStudentSearchReader::matching($web,$field,$value);
                $stage = 'ACADEMIC_ALIAS_SEARCH';
                try {
                    if ($projectionReadable && in_array($field,['dni','email'],true)) {
                        $loadProjection();
                        $evidence=IntranetAcademicIdentityProjection::searchAliasEvidence($field,$value);
                        $values=array_values(array_unique(array_merge($values,$evidence['ids'])));
                        $aliasUnavailable=$aliasUnavailable||$evidence['partial'];
                    }
                } catch (Throwable $aliasError) {
                    if (!$aliasError instanceof mysqli_sql_exception && in_array($aliasError->getCode(),[401,403,413,422],true)) throw $aliasError;
                    // Optional corrected identity journal must not take down the
                    // historical student search. Explicitly mark the result partial;
                    // never claim that a corrected identity was absent.
                    $aliasUnavailable = true;
                    error_log('INTRA_DEV_STUDENT_ALIAS_SEARCH_UNAVAILABLE class='.get_class($aliasError)
                        .($aliasError instanceof mysqli_sql_exception?' mysql_errno='.(int)$aliasError->getCode().' sqlstate='.$aliasError->getSqlState():''));
                }
                $ids = $ids === null ? $values : array_values(array_intersect($ids,$values));
                if ($ids === []) break;
            }
        } finally { $web->desconectarBD(); }
        // Other predicates remain independent per DNI; payment is applied
        // last solely to reduce the server-side candidate batch.
        if ($paymentMethod !== null && $ids !== []) {
            require_once $root . '/app/IntranetStudentPaymentMethodFilter.php';
            $stage = 'SIF_PAYMENT_METHOD';
            $ids = IntranetStudentPaymentMethodFilter::read($user,$paymentMethod,$ids);
        }
        if (count($ids ?? []) > 2000) throw new RuntimeException('Acota la cerca a menys de 2.000 alumnes', 413);
        $selectable = IntranetStudentSearchReader::selectableMatches($ids ?? []);
        $renderJson(['ok' => true, 'identity_aliases_unavailable' => $aliasUnavailable]+$selectable);
        return;
    }
    if ($write) {
        $input = $body($action === 'personal_save' ? 100000 : 16384);
        if ($action==='payer_v2') {
            require_once $root.'/app/IntranetPayerV2.php';
            $renderJson(['ok'=>true]+IntranetPayerV2::dispatch($user,$positiveId($input['id']??null),
                $studentId($input['dni']??null),$input));
            return;
        }
        if ($action === 'terms_preview' || $action === 'terms_confirm') {
            if (getenv('INTRA_COURSE_TERMS_DEV')!=='1') throw new RuntimeException('No disponible',404);
            $confirm=$action==='terms_confirm';
            if (!$hasExactFields($input,$confirm?['id','dni','command','ticket']:['id','dni','command'])
                || !is_array($input['command']) || ($confirm && !is_string($input['ticket']))) {
                throw new RuntimeException('Proposta invàlida',422);
            }
            $id=$positiveId($input['id']);
            $dni=$studentId($input['dni']);
            require_once $root.'/app/IntranetStudentPersonalEditor.php';
            require_once $root.'/app/IntranetEnrollmentPaymentReader.php';
            IntranetStudentPersonalEditor::snapshot('payment',$id,$dni);
            IntranetEnrollmentPaymentReader::assertMetadataEditAccess($id,$user);
            [$signedActor,$roles]=SifAuthenticatedActor::fromUser($user);
            $result=(SifInternalApiClient::forStudentConsultation('TERMS'))->courseTerms($signedActor,$roles,$id,$dni,
                $input['command'],$input['ticket']??null);
            $renderJson(['ok'=>true,'result'=>$result]);
            return;
        }
        if ($action==='course_change_command') {
            $stage='COURSE_CHANGE_COMMAND';
            if (!$hasExactFields($input,['id','dni','action','payload'])
                || !in_array($input['action'],['confirm','resume','status'],true)
                || !is_array($input['payload'])) throw new RuntimeException('Ordre de canvi invàlida',422);
            require_once $root.'/app/IntranetCourseChangeCommand.php';
            $renderJson(IntranetCourseChangeCommand::run($user,$actor,$positiveId($input['id']),$studentId($input['dni']),
                $input['action'],$input['payload']));
            return;
        }
        if ($action === 'cancellation_command') {
            if (!$hasExactFields($input,['id','dni','action','payload'])
                || !in_array($input['action'],['prepare','resume','confirm','propose_rectification','apply_signed'],true)
                || !is_array($input['payload']) || ($input['action']==='resume' && $input['payload']!==[])) {
                throw new RuntimeException('Ordre de baixa invàlida',422);
            }
            require_once $root.'/app/IntranetCancellationCommand.php';
            try {
                $renderJson(IntranetCancellationCommand::run($user,$positiveId($input['id']),$studentId($input['dni']),
                    $input['action'],$input['payload']));
            } catch (IntranetCancellationValidation $validation) {
                // Only local, fixed validation messages may reach the operator.
                // Preserve authenticated PAY/native refusal status; never turn
                // schema or writer readiness into a generic business conflict.
                $status=(int)$validation->getCode();
                $fail(in_array($status,[403,409,422,503],true)?$status:409,$validation->getMessage());
            } catch (Throwable $failure) {
                // A failed prepare may precede the first durable journal row.
                // Keep the refusal and the recovery instruction; give support
                // a correlation reference without exposing exception messages,
                // SQL, credentials, personal identifiers or source paths.
                $reference=bin2hex(random_bytes(8));
                $status=(int)$failure->getCode();
                $previewFailure=$failure instanceof IntranetCancellationPreviewFailure ? $failure : null;
                if ($previewFailure) $failure=$previewFailure->getPrevious();
                $sqlState='';
                $driverCode='';
                if ($failure instanceof PDOException && is_array($failure->errorInfo??null)) {
                    $candidate=$failure->errorInfo[0]??null;
                    if (is_string($candidate) && preg_match('/^[A-Z0-9]{5}$/D',$candidate)===1)
                        $sqlState=' sqlstate='.$candidate;
                    $driver=$failure->errorInfo[1]??null;
                    if (is_int($driver) || (is_string($driver)&&preg_match('/^[0-9]{1,9}$/D',$driver)===1))
                        $driverCode=' driver='.(int)$driver;
                }
                $file=basename($failure->getFile());
                if (preg_match('/^[A-Za-z0-9_.-]{1,100}$/D',$file)!==1) $file='unknown';
                error_log('INTRA_CANCELLATION_COMMAND '.get_class($failure).' '.$status
                    .' action='.$input['action'].' file='.$file.' line='.$failure->getLine()
                    .($previewFailure?' stage='.$previewFailure->stage:'')
                    .$sqlState.$driverCode.' reference='.$reference);
                $renderJson(['ok'=>false,'reference'=>$reference,
                    'message'=>($previewFailure?->getMessage() ?? 'No s’ha pogut completar l’operació.')
                        .' Recupera la preparació i revisa la matrícula abans de reintentar. Referència: '.$reference],
                    in_array($status,[403,409,422],true)?$status:503);
            }
            return;
        }
        if ($action === 'personal_save') {
            $stage='INFO_EDIT_INPUT';
            // Modal-only wiring; the general and payment scopes retain their original contract.
            $auditedEnrollment=false;
            if (($input['scope']??null)==='enrollment') {
                require_once $root.'/app/IntranetConsultaInformacioEdit.php';
                $auditedEnrollment=IntranetConsultaInformacioEdit::enabled();
            }
            $expected=$auditedEnrollment?['scope','id','dni','changes','edit_token']:['scope','id','dni','changes'];
            if (!$hasExactFields($input,$expected)
                || !is_string($input['scope']) || !is_array($input['changes'])
                || ($auditedEnrollment && !is_string($input['edit_token']))) {
                throw new RuntimeException('Camps d’edició invàlids', 422);
            }
            $id = $positiveId($input['id']);
            $dni = $studentId($input['dni']);
            IntranetStudentConsultationAccess::requireEditor($input['scope']);
            $stage='INFO_EDIT_DEPENDENCIES';
            require_once $root . '/app/IntranetStudentPersonalEditor.php';
            if ($input['scope'] === 'payment') {
                $stage='INFO_EDIT_PAYMENT_ACCESS';
                require_once $root . '/app/IntranetEnrollmentPaymentReader.php';
                // Recheck selected enrollment and economic scope on every write.
                IntranetStudentPersonalEditor::snapshot('payment', $id, $dni);
                IntranetEnrollmentPaymentReader::assertMetadataEditAccess($id, $user);
            }
            $stage='INFO_EDIT_SAVE';
            if ($auditedEnrollment) {
                IntranetConsultaInformacioEdit::save($actor,$id,$dni,$input['changes'],$input['edit_token']);
            } elseif ($input['scope']==='general' && getenv('INTRA_CONSULTA_INFO_EDIT_DEV')==='1') {
                require_once $root.'/app/IntranetStudentEditAudit.php';
                IntranetStudentEditAudit::save($actor,'general',$id,$dni,$input['changes']);
            } elseif ($input['scope']==='payment' && (getenv('INTRA_PAYMENT_AUDIT_DEV')==='1'
                || getenv('INTRA_COURSE_TERMS_DEV')==='1')) {
                require_once $root.'/app/IntranetPaymentNoteAudit.php';
                IntranetPaymentNoteAudit::save($actor,$id,$dni,$input['changes']);
            } else {
                IntranetStudentPersonalEditor::save($input['scope'], $id, $dni, $input['changes']);
            }
            $renderJson(['ok' => true]);
            return;
        }
        if ($action === 'add_note') {
            if (!$hasExactFields($input, ['dni', 'observacio'])) throw new RuntimeException('Camps no admesos', 422);
            $dni = $studentId($input['dni']);
            $note = $readString($input['observacio'], 1500);
            if ($note === '') throw new RuntimeException('Escriu una observació', 422);
            if (strpbrk($note, '<>') !== false) {
                throw new RuntimeException('Caràcters no admesos en una observació', 422);
            }
            require_once $root.'/app/IntranetStudentNotesWriter.php';
            IntranetStudentNotesWriter::add($dni,$note,$actor);
            $renderJson(['ok' => true]);
            return;
        }
        if ($action === 'hide_note') {
            if (!$hasExactFields($input, ['id', 'dni'])) throw new RuntimeException('Camps no admesos', 422);
            $id = $positiveId($input['id']);
            $dni = $studentId($input['dni']);
            require_once $root.'/app/IntranetStudentNotesWriter.php';
            IntranetStudentNotesWriter::hide($id,$dni);
            $renderJson(['ok' => true]);
            return;
        }
    }

    header('Content-Type: text/html; charset=utf-8');
    if ($action === 'list') {
        // Read-only POST avoids the Apache request-line limit for up to 2,000
        // documents and keeps all searched DNI out of URL access logs.
        $input = $body(85000);
        if (!$hasExactFields($input, ['ids', 'orderBy', 'asc'])) {
            throw new RuntimeException('Camps del llistat invàlids', 422);
        }
        $ids = $input['ids'];
        if (!is_array($ids) || !array_is_list($ids)
            || count($ids) < 1 || count($ids) > 2000) {
            throw new RuntimeException('Llistat invàlid', 422);
        }
        foreach ($ids as $dni) $studentId($dni);
        $order = $input['orderBy'];
        $asc = $input['asc'];
        if (!is_string($order) || !in_array($order, ['cog', 'nom', 'dni'], true)
            || !is_int($asc) || !in_array($asc, [0, 1], true)) {
            throw new RuntimeException('Ordre invàlid', 422);
        }
        $stage = 'WEB_LIST';
        require_once $root.'/app/IntranetStudentListReader.php';
        echo IntranetStudentListReader::render(IntranetStudentListReader::read($ids),$order,$asc);
        if ($projectionReadable) echo '<p class="small text-muted">El DNI del llistat és la referència històrica. Consulta la identitat acadèmica corregida a la fitxa.</p>';
        return;
    }
    if ($action === 'student') {
        $input = $body(3000);
        if (!$hasExactFields($input, ['dni', 'cercaPer'])) {
            throw new RuntimeException('Camps de consulta d’alumne invàlids', 422);
        }
        $dni = $studentId($input['dni']);
        $label = $readString($input['cercaPer'], 400);
        $stage = 'WEB_STUDENT';
        try {
            if (!class_exists(DOMDocument::class)) throw new RuntimeException('Renderitzador DOM no disponible',503);
            $intranet=$legacyRenderer();
            $html = $intranet->mostrarInformacioUsuari_Alumnes($dni, $label);
            $stage = 'SANITIZE_STUDENT';
            require_once $root.'/app/IntranetAcademicCertificateService.php';
            try {
                $certificateModes = IntranetAcademicCertificateService::availableModes($dni);
            } catch (Throwable $certificateError) {
                // Certificate unavailability must not block other student actions.
                error_log('INTRA_ACADEMIC_CERTIFICATE_LIST_UNAVAILABLE class='.get_class($certificateError));
                $certificateModes = [];
            }
            $html = IntranetStudentConsultationAccess::readOnlyHtml($html, 'student', $certificateModes);
            require_once $root.'/app/IntranetStudentProfileDetails.php';
            $html = IntranetStudentProfileDetails::enrich($html,$dni);
            $stage = 'WEB_STUDENT_ENROLLMENT_SCOPE';
            require_once $root.'/app/IntranetStudentEnrollmentScope.php';
            $html = IntranetStudentEnrollmentScope::read($html,$dni);
        } catch (Throwable $profileError) {
            // Only recover from unavailable rendering/dependencies. Do not
            // turn an explicit 4xx or authorization failure into a profile.
            if (!$profileError instanceof mysqli_sql_exception && in_array($profileError->getCode(),[401,403,404,409,413,422],true)) throw $profileError;
            error_log('INTRA_DEV_STUDENT_PROFILE_RECOVERY stage='.$stage.' class='.get_class($profileError)
                .($profileError instanceof mysqli_sql_exception?' mysql_errno='.(int)$profileError->getCode().' sqlstate='.$profileError->getSqlState():''));
            $stage='WEB_STUDENT_NATIVE_RECOVERY';
            require_once $root.'/app/IntranetStudentProfileRecovery.php';
            $html=IntranetStudentProfileRecovery::read($dni,$label);
        }
        if ($projectionReadable) {
            try { $loadProjection(); $html .= IntranetAcademicIdentityProjection::profileSummaries($dni); }
            catch (Throwable $error) {
                error_log('INTRA_ACADEMIC_PROJECTION_PROFILE_UNAVAILABLE class='.get_class($error)
                    .($error instanceof mysqli_sql_exception?' mysql_errno='.(int)$error->getCode().' sqlstate='.$error->getSqlState():''));
                $html .= '<section class="prisma-academic-identity-summary alert alert-warning w-100" role="status">No s’ha pogut verificar la identitat acadèmica corregida. Es mostren les referències històriques. Revisa la incidència abans d’emetre certificats.</section>';
            }
        }
        echo $html;
        return;
    }
    if ($action === 'personal_fields') {
        $stage='INFO_EDIT_ACL';
        // This is the editor snapshot, not a public read of contact details.
        IntranetStudentConsultationAccess::requireEditPermission($user);
        $stage='INFO_EDIT_INPUT';
        $input = $body(1000);
        if (!$hasExactFields($input, ['scope', 'id', 'dni']) || !is_string($input['scope'])) {
            throw new RuntimeException('Camps d’edició invàlids', 422);
        }
        $id = $positiveId($input['id']);
        $dni = $studentId($input['dni']);
        IntranetStudentConsultationAccess::requireEditor($input['scope']);
        $stage='INFO_EDIT_DEPENDENCIES';
        require_once $root . '/app/IntranetStudentPersonalEditor.php';
        if ($input['scope']==='enrollment') {
            $stage='INFO_ENROLLMENT_EDITOR';
            require_once $root.'/app/IntranetConsultaInformacioEdit.php';
            if (IntranetConsultaInformacioEdit::enabled()) {
                $renderJson(IntranetConsultaInformacioEdit::snapshot($actor,$id,$dni));
                return;
            }
        }
        $stage='INFO_EDIT_PERSONAL_SNAPSHOT';
        $snapshot = IntranetStudentPersonalEditor::snapshot($input['scope'], $id, $dni);
        if ($input['scope'] === 'payment') {
            $stage='INFO_EDIT_PAYMENT_ACCESS';
            require_once $root . '/app/IntranetEnrollmentPaymentReader.php';
            IntranetEnrollmentPaymentReader::assertMetadataEditAccess($id, $user);
        }
        // Do not display a writable editor which cannot journal its save.
        // Match the existing personal_save gates; never enable a new mode.
        $generalAudit=$input['scope']==='general' && getenv('INTRA_CONSULTA_INFO_EDIT_DEV')==='1';
        $paymentAudit=$input['scope']==='payment' && (getenv('INTRA_PAYMENT_AUDIT_DEV')==='1'
            || getenv('INTRA_COURSE_TERMS_DEV')==='1');
        if ($generalAudit || $paymentAudit) {
            $stage='INFO_EDIT_SECRET';
            require_once $root.'/app/IntranetConsultaInformacioEdit.php';
            if ($generalAudit && (strlen((string)getenv('INTRA_CONSULTA_INFO_EDIT_AUDIT_SECRET'))<32
                || !function_exists('sodium_crypto_aead_xchacha20poly1305_ietf_encrypt'))) {
                throw new IntranetConsultaInfoEditUnavailable('AUDIT_SECRET',new RuntimeException('Auditoria no disponible',503));
            }
            if ($paymentAudit) {
                require_once $root.'/app/IntranetPaymentNoteAudit.php';
                IntranetPaymentNoteAudit::assertConfigured();
            }
            $stage='INFO_EDIT_JOURNAL';
            $journal=IntranetStudentAuditJournal::open();
            try { $journal->assertNoPending($id); }
            finally { $journal->desconectarBD(); }
            $stage='INFO_EDIT_WEB_PROBE';
            IntranetStudentAdminWebWriter::probe($input['scope'],$id,$dni,$snapshot['fields']);
        }
        $renderJson($snapshot);
        return;
    }
    if ($action === 'enrollment_kind') {
        $stage = 'ENROLLMENT_KIND_INPUT';
        $input = $body(1000);
        if (!$hasExactFields($input, ['id', 'dni'])) {
            throw new RuntimeException('Camps de matrícula invàlids', 422);
        }
        $id = $positiveId($input['id']);
        $dni = $studentId($input['dni']);
        require_once $root . '/app/IntranetEnrollmentKindReader.php';
        $stage = 'ENROLLMENT_KIND_WEB';
        echo IntranetEnrollmentKindReader::read($id, $dni, static function (int $enrollment, ?int $gift) use ($user, $root): string {
            require_once $root . '/app/SifInternalApiClient.php';
            [$actorId, $roles] = SifAuthenticatedActor::fromUser($user);
            return SifInternalApiClient::forStudentConsultation()->readGiftRedemptionEvidence($actorId, $roles, $enrollment, $gift);
        }, static function (int $enrollment) use ($user, $root, &$stage): array {
            $stage = 'ENROLLMENT_KIND_FAMILY_EVIDENCE';
            require_once $root . '/app/SifInternalApiClient.php';
            [$actorId, $roles] = SifAuthenticatedActor::fromUser($user);
            $result=SifInternalApiClient::forStudentConsultation()->readEnrollmentFamilyHistory($actorId,$roles,$enrollment);
            $stage = 'ENROLLMENT_KIND_WEB_REVALIDATION';
            return $result;
        });
        return;
    }
    if (in_array($action, ['course_change_context','course_change_target','course_change_preview'], true)) {
        // #2007: editor-only preparatory reads. No legacy mutation or SIF command.
        $stage = 'COURSE_CHANGE_ACL';
        IntranetStudentConsultationAccess::requireEditPermission($user);
        $stage = 'COURSE_CHANGE_INPUT';
        $preview = $action === 'course_change_preview';
        $input = $body($preview ? 16000 : 3000);
        $expected = $preview ? ['id','dni','target','draft'] : ($action === 'course_change_target' ? ['id','dni','target'] : ['id','dni']);
        $linkedCase = array_key_exists('refund_case_id',$input);
        if ($linkedCase) {
            $expected[]='refund_case_id';
            if (!is_string($input['refund_case_id'])
                || !preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$input['refund_case_id'])) {
                throw new RuntimeException('Expedient invàlid',422);
            }
        }
        if (!$hasExactFields($input, $expected)
            || ($action !== 'course_change_context' && !is_array($input['target'])) || ($preview && !is_array($input['draft']))) {
            throw new RuntimeException('Camps del canvi invàlids', 422);
        }
        $id = $positiveId($input['id']);
        $dni = $studentId($input['dni']);
        require_once $root . '/app/IntranetCourseChangeReview.php';
        require_once $root . '/app/IntranetCourseChangeCommand.php';
        $result=IntranetCourseChangeReview::read($user,$actor,$id,$dni,$input['target']??null,$input['draft']??null,
            $input['refund_case_id']??null,static function (string $checkpoint) use (&$stage): void { $stage=$checkpoint; });
        if (!$linkedCase) {
            $stage='COURSE_CHANGE_CONFIRMATION';
            $result['confirmation']=IntranetCourseChangeCommand::projection($actor,$id,$dni);
            if ($preview && ($result['confirmation']['status']??null)==='NONE') {
                $block=IntranetCourseChangeCommand::confirmationBlock($result);
                $result['confirmation']['can_confirm']=$block===null&&IntranetCourseChangeCommand::canConfirmEvidence($result);
                if ($block!==null) $result['confirmation']['availability_code']=$block;
            }
        }
        $stage='COURSE_CHANGE_RESPONSE';
        $renderJson($result);
        return;
    }
    if ($action === 'cancellation_context') {
        // #2008: an editor-only read. The legacy cancellation mutation
        // remains inaccessible; no new SIF case or payment side effects.
        IntranetStudentConsultationAccess::requireEditPermission($user);
        $input = $body(1000);
        if (!$hasExactFields($input, ['id', 'dni'])) {
            throw new RuntimeException('Camps de matrícula invàlids', 422);
        }
        $id = $positiveId($input['id']);
        $dni = $studentId($input['dni']);
        require_once $root . '/app/IntranetEnrollmentAcademicReader.php';
        require_once $root . '/app/IntranetEnrollmentPaymentReader.php';
        require_once $root . '/app/SifPaymentLinkAdminService.php';
        require_once $root.'/app/IntranetCancellationCommand.php';
        $stage='CANCELLATION_CONTEXT';
        if (session_status()===PHP_SESSION_ACTIVE) session_write_close();
        echo IntranetEnrollmentAcademicReader::readCancellationContext($id, $dni,
            static function (int $enrollment, string $document, callable $projection) use ($user): string {
                return IntranetCancellationModal::paymentDetail($enrollment,$document,$user,$projection);
            },
            static function (int $enrollment, int $idpag) use ($user): bool {
                $client = getenv('SIF_ENV')==='development' ? SifInternalApiClient::forIndividualCancellation() : null;
                $result = (new SifPaymentLinkAdminService($client))
                    ->previewOriginalCourseLink($user, $enrollment, $idpag);
                if (!is_bool($result['link_blocked'] ?? null)) {
                    throw new RuntimeException('Estat del vincle no verificat', 409);
                }
                return $result['link_blocked'];
            }, $user);
        return;
    }
    if ($action === 'enrollment_campus') {
        $input=$body(1000);
        if (!$hasExactFields($input,['id','dni','fingerprint']) || !is_string($input['fingerprint'])
            || !preg_match('/^[a-f0-9]{64}$/D',$input['fingerprint']))
            throw new RuntimeException('Camps de matrícula invàlids',422);
        $id=$positiveId($input['id']);
        $dni=$studentId($input['dni']);
        // Authentication and CSRF have completed. The optional campus read must
        // not hold the PHP session lock while other financial actions are used.
        if (session_status()===PHP_SESSION_ACTIVE) session_write_close();
        require_once $root.'/app/IntranetEnrollmentAcademicReader.php';
        echo IntranetEnrollmentAcademicReader::readCampusLinks($id,$dni,$input['fingerprint'],
            IntranetStudentConsultationAccess::technicalNotices($actor));
        return;
    }
    if ($action === 'enrollment_academic') {
        $input = $body(1000);
        if (!$hasExactFields($input, ['id', 'dni'])) {
            throw new RuntimeException('Camps de matrícula invàlids', 422);
        }
        $id = $positiveId($input['id']);
        $dni = $studentId($input['dni']);
        require_once $root . '/app/IntranetEnrollmentAcademicReader.php';
        $html = IntranetEnrollmentAcademicReader::read($id, $dni,
            static function (int $enrollment, string $document) use ($root,$user): string {
                require_once $root.'/app/IntranetEnrollmentPaymentReader.php';
                return IntranetEnrollmentPaymentReader::read($enrollment, $document, $user, informationModal:true);
            }, IntranetStudentConsultationAccess::technicalNotices($actor));
        if ($projectionReadable) {
            try { $loadProjection(); $html .= IntranetAcademicIdentityProjection::summary(IntranetAcademicIdentityProjection::enrollment($id,$dni)); }
            catch (Throwable $error) {
                error_log('INTRA_ACADEMIC_PROJECTION_ENROLLMENT_UNAVAILABLE class='.get_class($error));
                $html .= '<section class="prisma-academic-identity-summary alert alert-warning w-100" role="status">No s’ha pogut verificar la identitat acadèmica corregida. Es mostren les referències històriques. Revisa la incidència abans d’emetre certificats.</section>';
            }
        }
        if (getenv('INTRA_CANCELLATION_2008_DEV')==='1') {
            try {
                require_once $root.'/app/IntranetCancellationCommand.php';
                if (IntranetCancellationCommand::recoverable($id,$actor)) {
                    $html .= '<button type="button" class="btn btn-outline-primary" data-resume-baixa>Recupera la baixa pendent</button>';
                }
            } catch (Throwable $error) {
                error_log('INTRA_DEV_STUDENT_CANCELLATION_RECOVERY_UNAVAILABLE class='.get_class($error));
                $html .= '<p role="status">No s’ha pogut verificar si hi ha una baixa pendent de recuperar.</p>';
            }
        }
        echo $html . '<!--info-enrollment-' . $id . '-end-->';
        return;
    }
    if ($action === 'notes') {
        $input = $body(1000);
        if (!$hasExactFields($input, ['dni'])) {
            throw new RuntimeException('Camps de consulta d’observacions invàlids', 422);
        }
        $dni = $studentId($input['dni']);
        $stage='WEB_NOTES';
        require_once $root.'/app/IntranetStudentNotesReader.php';
        echo IntranetStudentNotesReader::read($dni);
        return;
    }
} catch (Throwable $error) {
    if (in_array($action??null,['personal_fields','personal_save'],true)
        && class_exists(IntranetStudentPersonalEditor::class,false)
        && $error instanceof RuntimeException && $error->getCode()===409
        && $error->getMessage()==='Legacy economic or unqualified SQL blocked; use the authorized SIF operation') {
        // Keep the denial, but distinguish this from a changed enrollment.
        require_once $root.'/app/IntranetConsultaInformacioEdit.php';
        $error=IntranetConsultaInfoEditUnavailable::wrap('WRITER_CONFIG',$error);
    }
    $status = (int) $error->getCode();
    if ($error instanceof mysqli_sql_exception || !in_array($status, [401, 403, 404, 405, 409, 413, 415, 422, 503], true)) $status = 503;
    // For UC071, distinguish PHP runtime/deployment errors without logging the
    // raw message, trace, full path, SQL or values from the student's record.
    $courseChangeDiagnostic = '';
    $isEditor=in_array($action??null,['personal_fields','personal_save'],true);
    if ($isEditor && class_exists(IntranetConsultaInfoEditUnavailable::class,false)
        && method_exists(IntranetConsultaInfoEditUnavailable::class,'diagnostic')) {
        $scope=is_array($input??null)&&in_array($input['scope']??null,['general','enrollment','payment'],true)?$input['scope']:'unknown';
        $courseChangeDiagnostic=' scope='.$scope.' '.IntranetConsultaInfoEditUnavailable::diagnostic($error);
    } elseif (in_array($action ?? null, ['course_change_context','course_change_target','course_change_preview','personal_fields','personal_save'], true)
        && $error instanceof Error) {
        $safeFile = basename($error->getFile());
        if (preg_match('/^[A-Za-z0-9_.-]{1,100}[.]php$/D', $safeFile) !== 1) $safeFile = 'unknown';
        $description = $error->getMessage();
        $kind = match (true) {
            str_starts_with($description,'Call to undefined method ') => 'MISSING_METHOD',
            str_starts_with($description,'Call to undefined function ') => 'MISSING_FUNCTION',
            preg_match('/^(?:Class|Interface|Trait) .+ not found$/D', $description) === 1 => 'MISSING_TYPE',
            str_starts_with($description,'Failed opening required ') => 'REQUIRE_FAILED',
            str_starts_with($description,'Undefined constant ') => 'MISSING_CONSTANT',
            $error instanceof TypeError => 'TYPE_ERROR',
            $error instanceof ParseError => 'PARSE_ERROR',
            default => 'OTHER_PHP_ERROR',
        };
        $courseChangeDiagnostic = ' php_kind='.$kind.' php_site='.$safeFile.':'.$error->getLine();
    }
    error_log('INTRA_DEV_STUDENT_CONSULTATION_FAIL action='
        . (is_string($action ?? null) ? preg_replace('/[^a-z_]/', '', $action) : 'unknown')
        . ' stage=' . $stage . ' class=' . get_class($error) . ' status=' . $status
        . ' reference=' . ($reference = bin2hex(random_bytes(8)))
        . $courseChangeDiagnostic
        . ($error instanceof mysqli_sql_exception ? ' mysql_errno='.(int)$error->getCode().' sqlstate='.$error->getSqlState() : ''));
    // SQL errors may contain private values. Only the authenticated operator
    // sees the fixed editing stage, never arbitrary messages, SQL or values.
    $message=$status>=500?'Consulta d’alumne temporalment no disponible. Referència: '.$reference:$error->getMessage();
    if ($status===503 && in_array($action??null,['personal_fields','personal_save'],true)
        && isset($actor) && IntranetStudentConsultationAccess::technicalNotices($actor)) {
        // The journal may be wrapped by the modal snapshot or be the direct
        // failure of an audited save. Only Meriem's existing DEV technical
        // display policy can receive the allowlisted setting identifiers.
        $journalError=$error instanceof IntranetStudentAuditJournalUnavailable?$error:null;
        if ($error instanceof IntranetConsultaInfoEditUnavailable) {
            $message='Edició temporalment no disponible. Comprovació: '.$error->stage.'. Referència: '.$reference;
            if ($error->stage==='PAYMENT_AUDIT_SECRET') {
                $message.=' Comprova la clau INTRA_PAYMENT_AUDIT_SECRET o, només si no està configurada, INTRA_CONSULTA_INFO_EDIT_AUDIT_SECRET. No són credencials MySQL.';
            } elseif ($error->stage==='WRITER_DML_UNKNOWN') {
                $message.=' L’intent d’auditoria s’ha de conciliar abans de repetir l’edició.';
            } elseif ($error->stage==='WRITER_DEPLOYMENT') {
                $message.=' Comprova la versió de TransitionalDedicatedWebWriter.php a app/. No cal cap compte nou.';
            } elseif (str_starts_with($error->stage,'WRITER_')) {
                $message.=' La connexió WEB no està qualificada per a aquest editor. No s’ha saltat la protecció fiscal.';
            }
            if ($error->getPrevious() instanceof IntranetStudentAuditJournalUnavailable) $journalError=$error->getPrevious();
        } elseif ($journalError!==null) {
            $message='Edició temporalment no disponible. Comprovació: AUDIT_JOURNAL_'.$journalError->stage.'. Referència: '.$reference;
        } elseif ($error instanceof Error) {
            $message='Edició temporalment no disponible. Comprovació: '.$stage.' (error PHP). Referència: '.$reference;
        }
        // Same DEV-only technical ACL as the fixed stage, no raw Throwable
        // text, SQL, stack traces, paths, credentials or student values.
        if (class_exists(IntranetConsultaInfoEditUnavailable::class,false)
            && method_exists(IntranetConsultaInfoEditUnavailable::class,'diagnostic')
            && ($error instanceof Error || $error instanceof IntranetConsultaInfoEditUnavailable)) {
            $message.=' Diagnòstic: '.IntranetConsultaInfoEditUnavailable::diagnostic($error).'.';
        }
        if ($journalError!==null && $journalError->stage==='CONFIG_MISSING') {
            $missing=$journalError->missingSettings??[];
            if ($missing!==[]) $message.=' Configuració INTRA absent (només noms de variables): '.implode(', ',$missing).'.';
            $message.=' Revisa el perfil INTRA existent SIF_LEGACY_INTRANET_DB; no cal un nou compte d’auditoria.';
        } elseif ($journalError!==null && $journalError->stage==='CONFIG_NOT_INDEPENDENT') {
            // An older FTP deployment still has the superseded credential guard.
            $message.=' Actualitza IntranetStudentAuditJournal.php; el journal ha de reutilitzar el perfil INTRA existent.';
        }
    }
    if (in_array($action??null,['enrollment_invoice_query','enrollment_invoices','legacy_enrollment_invoices','legacy_enrollment_invoice_preview','legacy_enrollment_invoice_pdf'],true)) {
        header('X-Intra-Invoice-Reference: '.$reference);
    }
    if (in_array($action??null,['legacy_enrollment_invoices','legacy_enrollment_invoice_preview','legacy_enrollment_invoice_pdf'],true)) {
        if ($status===503 && class_exists(IntranetLegacyEnrollmentInvoices::class,false)) {
            if ($error instanceof IntranetLegacyInvoiceGroupUnavailable) {
                error_log('INTRA_LEGACY_INVOICE_GROUP_FAIL reference='.$reference.' owner='.$error->owner.' mysql_errno='.$error->mysqlErrno);
                if (isset($actor) && IntranetStudentConsultationAccess::technicalNotices($actor))
                    $message=IntranetLegacyEnrollmentInvoices::sqlDiagnostic($error->mysqlErrno,$error->owner).' Referència: '.$reference;
            } elseif ($error instanceof mysqli_sql_exception && isset($actor) && IntranetStudentConsultationAccess::technicalNotices($actor)) {
                $message=IntranetLegacyEnrollmentInvoices::sqlDiagnostic((int)$error->getCode()).' Referència: '.$reference;
            }
        }
    }
    $fail($status,$message);
}

