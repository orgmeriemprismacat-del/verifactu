<?php
declare(strict_types=1);
require_once __DIR__ . '/ConnexioWeb.php';
require_once __DIR__ . '/SifAuthenticatedActor.php';

/**
 * Transitional #2006. Selected enrollment WEB projection and positive SIF
 * attributed payment-method evidence only. Not a ledger or payment command.
 */
final class IntranetEnrollmentPaymentReader
{
    public const SQL = 'SELECT A_PAGAR, PAGAMENT, `DATA PAG` AS DATA_PAG, IDPAG,
        pag_observacions AS PAG_OBSERVACIONS, FRACCIONAT, FRACCIO,
        FACTURA_RELACIONADA, data_reclamacio AS DATA_RECLAMACIO, reclamat AS RECLAMAT, TIPUS_INSC
        FROM inscripcions WHERE ID = ? AND BINARY DNI = BINARY ? LIMIT 2';

    public static function read(int $id, string $dni, Usuari $user, ?callable $onProjection = null, ?SifInternalApiClient $scopedClient = null, ?callable $onMethodFailure = null, bool $informationModal = false): string
    {
        $stage = 'WEB_SCOPE';
        try {
            $scope=new ConnexioWeb();
            try {
                $scope->connectarBD();
                $check=$scope->prepareIndependent('SELECT ID FROM inscripcions WHERE ID=? AND BINARY DNI=BINARY ? LIMIT 2');
                try {
                    if (!$check->bind_param('is',$id,$dni) || !$check->execute() || !$check->store_result()
                        || $check->num_rows!==1) throw new RuntimeException('Àmbit de matrícula WEB no disponible',409);
                } finally { $check->close(); }
            } finally { $scope->desconectarBD(); }
            // Reuse #2005's stronger attribution and historical document
            // checks instead of duplicating them or inferring from invoices.
            require_once __DIR__ . '/SifInternalApiClient.php';
            [$actor, $roles] = SifAuthenticatedActor::fromUser($user);
            $stage = 'TRANSPORT';
            $client = $scopedClient ?? SifInternalApiClient::forStudentConsultation();
            $stage='SIF_METHODS';
            $partialBalance=null;
            $evidence = $onProjection !== null && $scopedClient === null && getenv('SIF_ENV')==='development'
                ? $client->withdrawalPaymentMethods($actor,$roles,$id)
                : self::methodEvidence($id,
                    static function (string $method) use ($client,$actor,$roles,$id,$scopedClient,$informationModal): array {
                        // Only the modal may accept a genuine service outage. The client
                        // normalizes invalid HTTP 200 payloads and other statuses to 503.
                        try {
                            return $client->searchEnrollmentPaymentMethods($actor,$roles,$method,0,[$id],$scopedClient===null);
                        } catch (RuntimeException $error) {
                            if (!$informationModal) throw $error;
                            $failure=$client->cancellationLookupFailure();
                            $status=self::modalFailureStatus((int)$error->getCode(),$failure);
                            $reference=$failure['reference']??'';
                            if (is_string($reference)&&preg_match('/^[a-f0-9]{16}$/D',$reference))
                                error_log('INTRA_CONSULTA_INFO_PAYMENT_SELECTOR status='.$status.' reference='.$reference);
                            if ($status===409) throw $error;
                            throw new RuntimeException('Selector econòmic no disponible',$status,$error);
                        }
                    },$informationModal,$informationModal ? static function () use ($user,$id,$dni,$client,$actor,$roles,&$partialBalance): void {
                        // Independent existing UC042 authorization. Do not make a
                        // successful read of the complete fiscal history a prerequisite
                        // for seeing the selected WEB fields when ALL selectors fail.
                        require_once __DIR__.'/IntranetEnrollmentEconomicHistory.php';
                        if (IntranetEnrollmentEconomicHistory::readiness()!=='READY')
                            throw new RuntimeException('Consulta econòmica no disponible',503);
                        try {
                            IntranetEnrollmentEconomicHistory::read($user,$id,$dni);
                        } catch (RuntimeException $error) {
                            if (!in_array($error->getCode(),[502,503,504],true)) throw $error;
                            // The separate signed balance route must itself succeed
                            // with FULL and exact ID/DNI. Never use its local fallback.
                            $partialBalance=self::validatedPartialBalance(
                                $client->viewEnrollmentBalances($actor,$roles,[$id],$dni),$id);
                        }
                    } : null,$informationModal ? static fn():array=>
                        $client->viewEnrollmentBalances($actor,$roles,[$id],$dni) : null);
            $partialBalance=$evidence['partial_balance']??$partialBalance;
            $complete=$evidence['review']===[] && ($evidence['unavailable']??[])===[];
            $stage = $informationModal ? 'INVOICE_ENTRY' : 'WEB_DETAIL';
            $invoiceEntry=false;
            try {
                require_once __DIR__ . '/Uc007InvoiceEntryPageTag.php';
                $invoiceEntry = Uc007InvoiceEntryPageTag::pageReady();
            } catch (Throwable $error) {
                if (!$informationModal) throw $error;
                error_log('INTRA_CONSULTA_INFO_INVOICE_ENTRY_UNAVAILABLE class='.get_class($error));
            }

            // Revalidate the selected academic enrollment AFTER the SIF read;
            // never read the whole IDPAG family or use a client-supplied IDPAG.
            $stage = $informationModal ? 'WEB_PAYMENT_FIELDS' : 'WEB_DETAIL';
            $web = new ConnexioWeb();
            $web->connectarBD();
            try {
                $stmt = $web->prepareIndependent(self::SQL);
                if (!$stmt instanceof mysqli_stmt) throw new RuntimeException('WEB payment read unavailable');
                try {
                    if (!$stmt->bind_param('is', $id, $dni) || !$stmt->execute() || !$stmt->store_result()
                        || $stmt->num_rows !== 1) {
                        throw new RuntimeException('WEB payment scope unavailable');
                    }
                    $row = [];
                    $bindings = [];
                    $metadata = $stmt->result_metadata();
                    if ($metadata === false) throw new RuntimeException('WEB payment metadata unavailable');
                    try {
                        foreach ($metadata->fetch_fields() as $field) {
                            $row[$field->name] = null;
                            $bindings[] = &$row[$field->name];
                        }
                    } finally {
                        $metadata->free();
                    }
                    if (!$stmt->bind_result(...$bindings) || $stmt->fetch() !== true || $stmt->errno !== 0) {
                        throw new RuntimeException('WEB payment read incomplete');
                    }
                    if ($partialBalance!==null) self::assertPartialBalanceMatches($partialBalance,$row);
                    if ($complete) {
                        $row['PREVIEW'] = self::previewSource($web, $id, $dni);
                        if (getenv('INTRA_COURSE_TERMS_DEV')==='1' && $row['TIPUS_INSC']==='I') {
                            try {
                                IntranetStudentConsultationAccess::requireEditPermission($user);
                                require_once __DIR__.'/IntranetCourseTermsHistory.php';
                                $history=IntranetCourseTermsHistory::read($web,$id,$dni);
                            } catch (Throwable) { $history=''; }
                        }
                    }
                    $stage = 'RENDER';
                    $payerEntry=$onProjection===null && (!$informationModal || $complete) && self::canOpenPayerManagement($row,$user);
                    // AL-021 only: the optional course tariff is not payer eligibility.
                    // Keep the complete economic read, current ACL and existing gates.
                    if ($payerEntry && $complete && getenv('INTRA_PAYER_V2_DEV')==='1' && getenv('SIF_ENV')==='development') {
                        try {
                            require_once __DIR__.'/IntranetPayerEnrollmentScope.php';
                            $row['PAYER_V2_SCOPE']=IntranetPayerEnrollmentScope::entry($web,$id,$dni,$row['IDPAG']);
                            if ($row['PAYER_V2_SCOPE']==='UNAVAILABLE')
                                error_log('INTRA_PAYER_V2_FAIL stage=ENTRY_SCOPE status=409');
                        } catch (Throwable $error) {
                            $row['PAYER_V2_SCOPE']='UNAVAILABLE';
                            error_log('INTRA_PAYER_V2_FAIL stage=ENTRY_SCOPE class='.get_class($error).' code='.(int)$error->getCode());
                        }
                    }
                    $html = self::render($row,$evidence,$id,$invoiceEntry,$payerEntry,$onProjection===null?($history??''):'',$informationModal && $onProjection===null);
                    // #2008: only a complete scoped read may populate the draft.
                    $stage = 'PROJECTION';
                    if ($onProjection !== null && $complete && $evidence['review'] === [] && $html !== self::unavailable()) {
                        $onProjection(array_intersect_key($row, array_flip(['A_PAGAR','PAGAMENT','FACTURA_RELACIONADA']))
                            + ['direct_evidence'=>$evidence['matched']!==[]]);
                    }
                    return $html;
                } finally {
                    $stmt->close();
                }
            } finally {
                if ($web->connexio instanceof mysqli) $web->desconectarBD();
            }
        } catch (Throwable $error) {
            if ($onProjection !== null) {
                error_log('INTRA_CANCELLATION_PAYMENT stage='.$stage.' class='.get_class($error).' code='.(int)$error->getCode());
                if ($stage==='SIF_METHODS' && $onMethodFailure !== null) {
                    $failure=isset($client)?$client->cancellationLookupFailure():null;
                    $onMethodFailure($failure['status']??(int)$error->getCode(),$failure['reference']??'',$failure['source']??'');
                }
                // Only the cancellation projection needs the three WEB columns.
                // Keep the full SIF evidence requirement even if optional fields fail.
                if ($stage==='WEB_DETAIL' && $evidence['review'] === []
                    && !in_array((int)$error->getCode(),[401,403,404,409],true)) {
                    try {
                        $snapshot = self::withdrawalAmounts($id,$dni);
                        $onProjection($snapshot + ['direct_evidence'=>$evidence['matched']!==[]]);
                        return '<p>Imports de la matrícula verificats. El detall ampliat del pagament no està disponible.</p>';
                    } catch (Throwable $failure) {
                        error_log('INTRA_CANCELLATION_PAYMENT stage=WEB_AMOUNTS class='.get_class($failure).' code='.(int)$failure->getCode());
                    }
                }
            }
            // Academic details remain available; no fallback to legacy
            // payment data, no exception messages, identifiers or links.
            error_log('INTRA_DEV_ENROLLMENT_PAYMENT_READ_UNAVAILABLE stage='.$stage.' class=' . get_class($error)
                .($error instanceof mysqli_sql_exception?' mysql_errno='.(int)$error->getCode().' sqlstate='.$error->getSqlState():'')
                .' code='.(int)$error->getCode());
            return self::unavailable();
        }
    }

    private static function withdrawalAmounts(int $id,string $dni): array
    {
        $web=new ConnexioWeb();
        $web->connectarBD();
        try {
            $stmt=$web->prepareIndependent('SELECT A_PAGAR,PAGAMENT,FACTURA_RELACIONADA FROM inscripcions
                WHERE ID=? AND BINARY DNI=BINARY ? LIMIT 2');
            try {
                if (!$stmt->bind_param('is',$id,$dni) || !$stmt->execute() || !$stmt->store_result()
                    || $stmt->num_rows!==1 || !$stmt->bind_result($price,$paid,$invoice)
                    || $stmt->fetch()!==true || $stmt->errno!==0) {
                    throw new RuntimeException('Matrícula no verificada',409);
                }
                return ['A_PAGAR'=>$price,'PAGAMENT'=>$paid,'FACTURA_RELACIONADA'=>$invoice];
            } finally { $stmt->close(); }
        } finally { $web->desconectarBD(); }
    }

    /** Optional reference tariff. Missing or ambiguous data must not disable the existing editor. */
    private static function previewSource(ConnexioWeb $web, int $id, string $dni): ?array
    {
        $sql = 'SELECT c.NOM_CURS, i.`INSC CURS`, p.IMPORT
                FROM inscripcions i INNER JOIN curs c
                  ON c.ANY=i.ANY AND c.MES=i.MES AND c.CURS=i.CURS
                LEFT JOIN preu p ON p.ID=c.ID_PREU AND p.DATAI <= CURRENT_TIMESTAMP
                  AND (p.DATAF IS NULL OR p.DATAF >= CURRENT_TIMESTAMP)
                WHERE i.ID=? AND i.DNI=? LIMIT 2';
        try {
            $stmt = $web->prepareIndependent($sql);
            if (!$stmt instanceof mysqli_stmt) return null;
            try {
                if (!$stmt->bind_param('is', $id, $dni) || !$stmt->execute() || !$stmt->store_result()
                    || $stmt->num_rows !== 1 || !$stmt->bind_result($title, $state, $tariff)
                    || $stmt->fetch() !== true || $stmt->errno !== 0) return null;
                return ['course' => $title, 'active' => (string) $state === '1', 'tariff' => $tariff];
            } finally {
                $stmt->close();
            }
        } catch (Throwable $error) {
            error_log('INTRA_DEV_OPTIONAL_TARIFF_UNAVAILABLE class=' . get_class($error));
            return null;
        }
    }

    /** Administrative edit cannot bypass the SIF FULL-scope read boundary. */
    public static function assertMetadataEditAccess(int $id, Usuari $user): void
    {
        require_once __DIR__ . '/SifInternalApiClient.php';
        [$actor, $roles] = SifAuthenticatedActor::fromUser($user);
        $client = SifInternalApiClient::forStudentConsultation();
        $evidence = self::methodEvidence($id,
            static fn (string $method): array =>
                $client->searchEnrollmentPaymentMethods($actor, $roles, $method, 0, [$id], true));
        if ($evidence['review'] !== []) {
            throw new RuntimeException('Atribució econòmica pendent de revisar. Edició no disponible.', 409);
        }
    }

    /** Existing OTP contact management only; this does not issue a PAY link. */
    private static function canOpenPayerManagement(array $row, Usuari $user): bool
    {
        if (($row['TIPUS_INSC'] ?? null) !== 'I'
            || getenv('SIF_PAYMENT_ACCESS_OTP_ENABLED') !== '1') return false;
        try {
            require_once __DIR__ . '/IntranetPaymentLinkAuthorization.php';
            IntranetPaymentLinkAuthorization::assertCanWrite($user);
            return true;
        } catch (Throwable $ignored) {
            return false;
        }
    }

    /** Fail closed on normalized denial or invalid successful payload; only
     * known HTTP gateway/service failures can be treated as partial. */
    public static function modalFailureStatus(int $code, ?array $failure): int
    {
        $status=$failure['status']??null;
        if ($code===409 && $status===409) return 409;
        if (in_array($status,[502,503,504],true) && in_array($code,[502,503,504],true)) return $status;
        // PAY versions before the standardized 503 mapping return HTTP 500
        // with a correlated owner reference. This is a service failure, not
        // authorization. The fallback still needs a successful independent
        // selected-enrollment read; never treat 401/403/409 or malformed 200 as temporary.
        if ($status===500 && $code===503 && is_string($failure['reference']??null)
            && preg_match('/^[a-f0-9]{16}$/D',$failure['reference'])) return 503;
        // A missing or malformed response, access denial or transport
        // configuration failure is not corroborated temporary evidence.
        return 403;
    }

    /** Bounded to four canonical selectors for one selected enrollment. */
    public static function methodEvidence(int $id, callable $search, bool $allowPartial = false, ?callable $authorizePartial = null, ?callable $authorizeReview = null): array
    {
        if ($id < 1 || $id > 2147483647) throw new InvalidArgumentException('Invalid enrollment');
        $matched = [];
        $review = [];
        $unavailable=[];
        $completed = 0;
        foreach (['TPV', 'Transferència', 'Manual', 'Compensació'] as $method) {
            try {
                $page = $search($method);
            } catch (RuntimeException $error) {
                if ($error->getCode() === 409) { $review[] = $method; continue; }
                // A technical failure in one selector must not erase a positive
                // FULL-scope read of another, but denial and malformed evidence
                // always fail closed. Only Consulta informació opts in.
                if (!$allowPartial || !in_array($error->getCode(),[502,503,504],true)) throw $error;
                $unavailable[]=$method;
                continue;
            }
            if (!is_array($page) || !array_key_exists('next_after', $page)
                || $page['next_after'] !== null
                || !in_array($page['matches'] ?? null, [[], [$id]], true)) {
                throw new RuntimeException('Invalid payment method evidence');
            }
            ++$completed;
            if ($page['matches'] === [$id]) $matched[] = $method;
        }
        // Do not display WEB payment fields if no FULL-scope read succeeded.
        if ($completed === 0) {
            // An empty/failed selector set never authorizes WEB fields itself.
            // Only independent validated FULL history can authorize read-only
            // projection when every selector is genuinely unavailable.
            if (!$allowPartial) throw new RuntimeException('Payment method evidence unavailable');
            if ($review!==[]) {
                // A 409 remains a review, not a transport outage. Its only
                // alternate authorization is a successful independent exact
                // balance read, which the caller revalidates against WEB.
                if ($authorizeReview===null) throw new RuntimeException('Payment method evidence needs review',409);
                $partialBalance=self::validatedPartialBalance($authorizeReview(),$id);
            } else {
                if ($authorizePartial===null || count($unavailable)!==4)
                    throw new RuntimeException('Payment method evidence unavailable');
                $authorizePartial();
            }
        }
        return ['matched' => $matched, 'review' => $review]+($allowPartial?['unavailable'=>$unavailable]:[])
            +(isset($partialBalance)?['partial_balance'=>$partialBalance]:[]);
    }

    /** Only a successful PAY response with positive FULL selected-enrollment
     * scope can replace an unavailable history read. Never use local fallback
     * or assert monetary availability from a REVIEW/regal row. */
    public static function validatedPartialBalance(array $reply,int $id): array
    {
        $status=$reply['_http_status']??null;
        if ($status!==200)
            throw new RuntimeException('Consulta econòmica no disponible',in_array($status,[401,403,409],true)?$status:503);
        require_once __DIR__.'/IntranetEnrollmentBalanceReader.php';
        $validated=IntranetEnrollmentBalanceReader::project($reply,[$id])['rows'][0];
        if (!in_array($validated['status'],['WEB_ONLY','RECEIPTS_MATCHED'],true))
            throw new RuntimeException('Imports de la matrícula no acreditats',409);
        return $validated;
    }

    /** Recheck the independently read authoritative WEB amount tuple before
     * displaying the modal. The alternate read grants no write permission. */
    public static function assertPartialBalanceMatches(array $balance,array $row): void
    {
        $cents=static function(mixed $amount):?int {
            if ((!is_string($amount)&&!is_int($amount))
                || !preg_match('/^(0|[1-9][0-9]{0,9})(?:[.]([0-9]{1,2}))?$/D',(string)$amount,$m)) return null;
            return (int)$m[1]*100+(int)str_pad($m[2]??'',2,'0');
        };
        if ($cents($row['A_PAGAR']??null)!==($balance['total_cents']??null)
            || $cents($row['PAGAMENT']??null)!==($balance['paid_cents']??null))
            throw new RuntimeException('Han canviat els imports de la matrícula',409);
    }

    private static function escape(mixed $value): string
    {
        return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public static function unavailable(): string
    {
        return '<section id="prisma-academic-payment" class="my-3 border rounded p-3 text-start">'
            . '<p class="titol-apartat">Dades pagament</p><p class="mb-0" role="status">'
            . 'Dades de pagament no disponibles o sense permís de consulta econòmica. '
            . 'No es pot confirmar l’estat del pagament.</p><div class="v12-payment-invoice-entry"></div></section>';
    }

    /** Display the exact WEB preference, never infer it from payment amounts or history. */
    public static function installmentPreference(mixed $value): string
    {
        return match ($value) {
            0, '0' => 'No',
            1, '1' => 'Sí',
            null, '' => 'No consta',
            default => 'Valor històric no vàlid: ' . (string) $value,
        };
    }

    public static function render(array $row, array $evidence, int $id, bool $invoiceEntry = false,
        bool $payerEntry = false, string $history = '', bool $informationModal = false): string
    {
        $labels = [
            'A_PAGAR' => 'A PAGAR', 'PAGAMENT' => 'PAGAMENT', 'DATA_PAG' => 'DATA PAGAMENT',
            'IDPAG' => 'IDPAG', 'PAG_OBSERVACIONS' => 'OBS. PAGAMENT',
            'FRACCIONAT' => 'FRACCIONAT', 'FRACCIO' => 'COM HA FRACCIONAT (HISTÒRIC)',
            'FACTURA_RELACIONADA' => 'REFERÈNCIA FACTURA WEB',
            'DATA_RECLAMACIO' => 'DATA RECLAMACIÓ', 'RECLAMAT' => 'RECLAMAT',
        ];
        $names = $evidence['matched'] ?? null;
        $review = $evidence['review'] ?? null;
        $unavailable = $evidence['unavailable'] ?? [];
        $allowed = ['TPV', 'Transferència', 'Manual', 'Compensació'];
        if (!is_array($names) || !is_array($review) || !array_is_list($names) || !array_is_list($review)
            || array_diff($names, $allowed) !== [] || array_diff($review, $allowed) !== []
            || !is_array($unavailable) || !array_is_list($unavailable) || array_diff($unavailable,$allowed)!==[]
            || array_intersect($names,$unavailable)!==[] || array_intersect($review,$unavailable)!==[]
            || array_intersect($names, $review) !== [] || $id < 1 || $id > 2147483647) {
            return self::unavailable();
        }
        $complete=$review===[] && $unavailable===[];
        $source = $row['PREVIEW'] ?? null;
        $preview = $complete && is_array($source) && $source['active']
            ? '<span hidden class="v3-preview-source" data-active="1" data-terms="' . (
                getenv('INTRA_COURSE_TERMS_DEV')==='1' && ($row['TIPUS_INSC']??null)==='I' ? '1' : '0'
            ) . '" data-course="' . self::escape($source['course'])
                . '" data-tariff="' . self::escape($source['tariff']) . '"></span>'
            : '';
        $html = '<section id="prisma-academic-payment" class="v12-native-panel"'
            .(($unavailable!==[]||$review!==[])?' data-info-payment-unavailable="1"':'').'>'
            . '<p class="titol-apartat">Dades pagament</p>'
            . $preview
            . ($complete ? '<button type="button" class="btn btn-outline-primary prisma-edit-payment mb-2" style="display:none">Edita observacions i reclamacions</button>' : '')
            . '<details class="info-proof-details"><summary>Origen dels imports WEB</summary><p class="small text-muted text-start w-100">Projecció WEB de la matrícula seleccionada. '
            . 'Els imports, la data i la referència històrica no acrediten per si sols el saldo, '
            . 'un cobrament confirmat ni una factura emesa al SIF.</p></details>'
            . '<div class="apartat v12-native-payment v12-grouped-payment">';
        $groups=['Imports registrats a WEB'=>['A_PAGAR','PAGAMENT'],
            'Dades del pagament'=>['DATA_PAG','IDPAG','FACTURA_RELACIONADA'],
            'Fraccionament'=>['FRACCIONAT','FRACCIO'],
            'Observacions i reclamació'=>['PAG_OBSERVACIONS','RECLAMAT','DATA_RECLAMACIO']];
        foreach ($groups as $heading=>$keys) {
            $html .= '<section class="v12-field-group"><h3>'.self::escape($heading).'</h3><div class="v12-field-grid">';
            foreach ($keys as $field) {
                $label=$labels[$field];
                if (!array_key_exists($field, $row)) return self::unavailable();
                $value = $field === 'FRACCIONAT' ? self::installmentPreference($row[$field]) : $row[$field];
                if ($informationModal) {
                    if (in_array($field,['DATA_PAG','DATA_RECLAMACIO'],true)) {
                        require_once __DIR__.'/IntranetConsultaInformacioFields.php';
                        $value=IntranetConsultaInformacioFields::compactDateLabel($row[$field]);
                    } elseif ($value===null || $value==='') $value='—';
                }
                // Preserve zeros, historical amounts and long notes; never
                // calculate monetary state from these projected fields.
                $html .= '<div class="field-wrap v12-native-value'.(in_array($field,['PAG_OBSERVACIONS','RECLAMAT','FRACCIO'],true)?' v12-field-wide':'').'"><p class="v12-field-label">'
                    . self::escape($label) . '</p><p id="prisma-payment-field-' . strtolower($field)
                    . '" class="form-control no-edit v12-field-value">'
                    . self::escape($value) . '</p>';
                if ($field === 'FRACCIONAT') {
                    $html .= '<details class="info-proof-details"><summary>Condicions del fraccionament</summary><p class="small text-muted mb-0">Modalitat registrada a WEB. '
                        . 'Canviar-la afecta els imports que PAY pot acceptar; no és una dada administrativa.</p></details>';
                } elseif ($field === 'FRACCIO') {
                    $html .= '<details class="info-proof-details"><summary>Origen de l’històric</summary><p class="small text-muted mb-0">Text històric conservat, no acredita cobraments ni defineix un calendari nou. '
                        . 'Els moviments confirmats es consulten al SIF.</p></details>';
                }
                $html .= '</div>';
            }
            if ($heading === 'Dades del pagament') {
                $html .= '<div class="field-wrap v12-native-value"><p class="v12-field-label">MÈTODE</p>'
                    . '<p class="form-control no-edit v12-field-value">'
                    . self::escape($names === [] ? ($informationModal && !$complete
                        ? ($unavailable!==[] ? 'No disponible' : 'Pendent de conciliar') : 'No acreditat') : implode(' · ', $names))
                    . '</p></div>';
            }
            $html .= '</div></section>';
        }
        $html .= '</div><div class="w-100 text-start mt-2"><details class="info-proof-details">'
            . '<summary>Evidència dels mètodes de pagament</summary><p class="small text-muted mb-2">'
            . 'MÈTODES AMB EVIDÈNCIA ATRIBUÏDA SIF O HISTÒRIC WEB VERIFICAT. '
            . self::escape($names === [] ? ($informationModal && !$complete
                ? 'Evidència incompleta; no es pot concloure que no hi hagi cobraments'
                : 'Sense coincidències acreditades en els mètodes consultats') : implode(' · ', $names))
            . '. La compensació no és un nou cobrament extern. '
            . 'La transferència pot incloure l’històric Caixa/BBVA. Aquesta evidència no acredita el saldo, '
            . 'la conciliació d’imports ni l’absència de cobraments.</p></details>';
        if ($review !== []) {
            $html .= '<p class="alert alert-warning" role="status">Atribució pendent de conciliar: '
                . self::escape(implode(' · ', $review)) . '. No es pot garantir el resultat d’aquests mètodes.</p>';
        }
        if ($unavailable!==[]) {
            $html.='<p class="alert alert-warning" role="status">Consulta parcial de mètodes: '
                .self::escape(implode(' · ',$unavailable)).'. No disponibles temporalment. No es pot confirmar el conjunt de pagaments.</p>';
        }
        if ($complete) $html.=$history;
        if ($invoiceEntry) {
            // Same canonical enrollment fragment as the existing row action.
            // The UC007 destination independently rechecks ACL and resolves
            // zero/one/multiple invoices, including new SIF-only documents.
            $html .= '<p><a class="btn btn-outline-primary" href="/alumnes/factura/#/enrollment/'
                . $id . '" target="_blank" rel="noopener noreferrer">Consultar factures de la matrícula</a></p>';
        } else {
            $html .= '<div class="v12-payment-invoice-entry"><p class="small text-muted">Consulta directa de factures no habilitada.</p></div>';
        }
        if ($payerEntry && $complete && ($row['TIPUS_INSC'] ?? null) === 'I') {
            if ($review===[] && getenv('INTRA_PAYER_V2_DEV')==='1' && getenv('SIF_ENV')==='development') {
                $payerScope=$row['PAYER_V2_SCOPE']??'UNAVAILABLE';
                if ($payerScope==='ELIGIBLE') {
                    $html.='<div class="w-100 mb-2 d-flex align-items-center justify-content-between flex-wrap gap-2">'
                        .'<div class="payer-v2-summary small" aria-live="polite"></div>'
                        .'<button type="button" class="btn btn-primary payer-v2-open">Gestionar pagador</button></div>';
                } else {
                    $html.='<p class="small text-muted" role="status">'.($payerScope==='INELIGIBLE'
                        ? 'El gestor del pagador requereix una matrícula individual inscrita amb una ordre de pagament única.'
                        : 'No s’ha pogut acreditar l’accés al gestor del pagador. Torna a consultar la matrícula.').'</p>';
                }
            }
            // Prefill only; the destination checks its own permission, OTP
            // policy, signed request and CSRF before any contact mutation.
            $html .= '<p><a class="btn btn-outline-primary" href="/alumnes-autoritzar-pagador.php?id_insc='
                . $id . '" target="_blank" rel="noopener noreferrer">Accés PAY · Gestionar OTP i pagador autoritzat</a></p>';
        }
        $termsEntry = $preview !== '' && getenv('INTRA_COURSE_TERMS_DEV') === '1' && ($row['TIPUS_INSC'] ?? null) === 'I';
        $html .= '<details class="info-proof-details"><summary>Disponibilitat de les gestions</summary><p class="small mb-2">' . ($termsEntry
            ? 'Les condicions de pagament i els recordatoris requereixen una previsualització i confirmació amb PAY.'
            : 'Revisió de condicions de pagament i recordatoris no habilitada per a aquesta matrícula.')
            . '</p><p class="small mb-0" role="status">Les entrades disponibles depenen dels permisos i del circuit transitori. '
            . 'No es pot registrar un cobrament, modificar la data de pagament ni generar un enllaç PAY nou des d’aquesta consulta. Es pot consultar una invitació versionada vigent si el servei ho autoritza.'
            . '</p></details></div></section>';
        return $html;
    }
}

