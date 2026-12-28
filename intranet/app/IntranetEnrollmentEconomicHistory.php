<?php
declare(strict_types=1);

/**
 * Selected-enrollment, read-only projection of the already authorized UC042
 * response. No balance calculation, new allocation or payment decision.
 */
final class IntranetEnrollmentEconomicHistory
{
    public static function read(Usuari $user,int $id,string $dni,bool $invoicesOnly=false): array
    {
        $response=self::selectedResponse($user,$id,$dni,$invoicesOnly);
        $projection=self::project($response,$id,$dni,$invoicesOnly);
        if ($invoicesOnly && !$projection['documents']) $projection['legacy_reference']=self::legacyInvoiceReference($id,$dni);
        self::assertEnrollment($id,$dni);
        return $projection;
    }

    /** Same DEV contextual transport as Consulta alumne; no new capability. */
    public static function readiness(): string
    {
        if (getenv('SIF_ENV')!=='development'
            ||getenv('SIF_UC042_ECONOMIC_UI_ENABLED')!=='1'
            ||getenv('SIF_STUDENT_ECONOMIC_READ_ENABLED')!=='1') return 'DISABLED';
        try {
            require_once __DIR__.'/SifInternalApiClient.php';
            SifInternalApiClient::forStudentConsultation()->assertDevStudentEconomicsTransport();
            return 'READY';
        } catch (Throwable) {return 'TARGET_CONFIG';}
    }

    private static function selectedResponse(Usuari $user,int $id,string $dni,bool $invoicesOnly): array
    {
        if (self::readiness()!=='READY') throw new RuntimeException('Consulta de moviments SIF no habilitada.',503);
        self::assertEnrollment($id,$dni);
        require_once __DIR__.'/SifAuthenticatedActor.php';
        [$actor,$roles]=SifAuthenticatedActor::fromUser($user);
        $client=SifInternalApiClient::forStudentConsultation();
        $response=$invoicesOnly?$client->viewSelectedEnrollmentDocuments($actor,$roles,$id,true):$client->viewStudentEconomics($actor,$roles,$id,null,true);
        if (($response['_http_status']??null)!==200) {
            $status=(int)($response['_http_status']??503);
            throw new RuntimeException('No es pot consultar l’historial SIF.',in_array($status,[401,403,404,409],true)?$status:503);
        }
        if ($invoicesOnly && ($response['coverage']??null)!=='SELECTED_DOCUMENTS')
            throw new RuntimeException('Canal documental SIF pendent de desplegament coordinat.',503);
        return $response;
    }

    /** FAC044 read only: validated selected matrícula, exact canonical document.
     * Never infer a PDF, line attribution, fiscal coverage or financial permission. */
    public static function readCaseInvoice(Usuari $user,int $id,string $dni,string $number,string $type): array
    {
        require_once __DIR__.'/LegacyInvoiceReadAuthorization.php';
        LegacyInvoiceReadAuthorization::assertCanView($user,'/alumnes/mostrar-alumne/');
        LegacyInvoiceReadAuthorization::assertCanView($user,'/alumnes/factura/');
        $response=self::selectedResponse($user,$id,$dni,true);
        $result=self::selectCaseInvoice($response,$id,$dni,$number,$type);
        self::assertEnrollment($id,$dni);
        return $result;
    }

    public static function selectCaseInvoice(array $response,int $id,string $dni,string $number,string $type): array
    {
        if (($response['coverage']??null)!=='SELECTED_DOCUMENTS') throw new RuntimeException('Àmbit documental no acreditat.',403);
        self::project($response,$id,$dni,true);
        $matches=[];
        foreach (self::rows($response['invoices']??null) as $view) {
            $inv=$view['invoice'];
            if (strtoupper(trim((string)($inv['num_visible']??'')))!==strtoupper(trim($number))) continue;
            $linked=false;
            foreach (array_merge($view['lines'],$view['relations'],$view['resolved_relations']) as $row)
                if (self::source($row,$id)) $linked=true;
            if ($linked) $matches[]=$view;
        }
        if (count($matches)!==1 || ($matches[0]['invoice']['tipus_factura']??null)!==$type)
            throw new RuntimeException('Factura relacionada no identificada de manera única.',409);
        $view=$matches[0]; $inv=$view['invoice']; $uuid=self::uuid($inv['uuid_factura']);
        $lines=[]; $docs=[];
        // Only lines directly related to the selected enrollment, never other
        // participants' descriptions. PDF itself remains subject to UC080.
        foreach ($view['lines'] as $line) {
            if (!self::source($line,$id)) continue;
            $lines[]=['CONCEPTE'=>self::text($line['CONCEPTE']??null),'DETALL'=>self::text($line['DETALL']??null),
                'TOTAL'=>self::amount($line['TOTAL']??null)];
        }
        foreach (is_array($view['documents']??null)?$view['documents']:[] as $doc) {
            if (!is_array($doc)||self::uuid($doc['UUID_FACTURA']??$doc['uuid_factura']??null)!==$uuid
                ||strtoupper((string)($doc['TIPUS']??$doc['tipus']??''))!=='PDF'
                ||!in_array(strtoupper((string)($doc['ESTAT']??$doc['estat']??'')),['READY','ARCHIVED'],true)) continue;
            if (($pdf=self::id($doc['ID']??$doc['id']??null))!==null)
                $docs[$pdf]=['UUID_FACTURA'=>$uuid,'TIPUS'=>'PDF','ESTAT'=>strtoupper((string)($doc['ESTAT']??$doc['estat'])),'ID'=>$pdf];
        }
        return ['ok'=>true,'contextual'=>true,'invoice'=>['uuid_factura'=>$uuid,'num_visible'=>$inv['num_visible'],
            'tipus_factura'=>$type,'data_emissio'=>self::text($inv['data_emissio']??null),
            'totals'=>['total'=>self::amount($inv['totals']['total']??null)]],
            'lines'=>$lines,'documents'=>array_values($docs)];
    }

    /** Evidence from the exact original WEB group, not a SIF fiscal association.
     * Only after the authorized SIF query succeeded with no results. Never
     * regenerate a fiscal document or authorize PDF by the group reference. */
    public static function legacyInvoiceReference(int $id,string $dni): array
    {
        require_once __DIR__.'/ConnexioWeb.php';
        require_once __DIR__.'/IntranetStudentIdentityEditor.php';
        $web=new ConnexioWeb();
        try {
            $web->connectarBD();
            $rows=IntranetStudentIdentityEditor::rows($web->connexio,
                'SELECT i.FACTURA_RELACIONADA AS LEGACY_GROUP,f.num AS REFERENCE,f.data AS ISSUED_DATE,f.generada AS GENERATED
                 FROM inscripcions i LEFT JOIN factures f ON f.factura_relacionada=i.FACTURA_RELACIONADA AND i.FACTURA_RELACIONADA>0
                 WHERE i.ID=? AND BINARY i.DNI=BINARY ? ORDER BY f.id LIMIT 51','is',[$id,$dni]);
            return self::projectLegacyReference($rows);
        } catch (Throwable $e) {
            error_log('INTRA_CONTEXTUAL_LEGACY_INVOICE_REFERENCE_UNAVAILABLE class='.get_class($e));
            return ['status'=>'UNAVAILABLE','references'=>[]];
        } finally { if ($web->connexio instanceof mysqli) $web->desconectarBD(); }
    }

    public static function projectLegacyReference(array $rows): array
    {
        if (!$rows || count($rows)>50) return ['status'=>'UNAVAILABLE','references'=>[]];
        $group=self::id($rows[0]['LEGACY_GROUP']??null);
        if ($group===null) return ['status'=>'NONE','references'=>[]];
        $references=[];
        foreach ($rows as $row) {
            if (self::id($row['LEGACY_GROUP']??null)!==$group) return ['status'=>'UNAVAILABLE','references'=>[]];
            $ref=self::text($row['REFERENCE']??null);
            if ($ref!==null && $ref!=='') $references[]=['reference'=>$ref,'date'=>self::text($row['ISSUED_DATE']??null),
                'generated'=>($row['GENERATED']??null)!==null];
        }
        return ['status'=>'LINKED','references'=>$references];
    }

    public static function assertEnrollment(int $id,string $dni): void
    {
        require_once __DIR__.'/ConnexioWeb.php';
        $web=new ConnexioWeb();
        $web->connectarBD();
        try {
            $stmt=$web->prepareIndependent('SELECT ID FROM inscripcions WHERE ID=? AND BINARY DNI=BINARY ? LIMIT 2');
            if (!$stmt instanceof mysqli_stmt) throw new RuntimeException('Consulta WEB no disponible.',503);
            try {
                if (!$stmt->bind_param('is',$id,$dni)||!$stmt->execute()||!$stmt->store_result()) {
                    throw new RuntimeException('Consulta WEB no disponible.',503);
                }
                if ($stmt->num_rows!==1) throw new RuntimeException('Ha canviat la matrícula o l’alumne.',409);
            } finally { $stmt->close(); }
        } finally {
            if ($web->connexio instanceof mysqli) $web->desconectarBD();
        }
    }

    private static function id(mixed $value): ?int
    {
        return (is_int($value)||is_string($value))
            && preg_match('/^[1-9][0-9]{0,9}$/D',(string)$value)
            && (float)$value<=2147483647 ? (int)$value : null;
    }

    private static function uuid(mixed $value): ?string
    {
        return is_string($value)&&preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/Di',$value)
            ? strtolower($value) : null;
    }

    private static function rows(mixed $rows): array
    {
        if (!is_array($rows)||!array_is_list($rows)) throw new UnexpectedValueException('Incomplete SIF history');
        foreach ($rows as $row) if (!is_array($row)) throw new UnexpectedValueException('Invalid SIF history row');
        return $rows;
    }

    private static function text(mixed $value): ?string
    {
        return is_string($value)&&strlen($value)<=300&&trim($value)!=='' ? $value : null;
    }

    /** Format only, never add/subtract monetary fields. JSON decimal strings preserve cents. */
    private static function amount(mixed $value): ?string
    {
        if (!is_string($value)&&!is_int($value)) return null;
        return preg_match('/^-?[0-9]{1,12}(?:[.][0-9]{1,2})?$/D',(string)$value)
            ? str_replace('.',',',(string)$value) : null;
    }

    private static function source(array $row,int $id): bool
    {
        return is_string($row['SOURCE_TYPE']??null)
            && in_array(strtoupper($row['SOURCE_TYPE']),['INSCRIPCIO','ENROLLMENT'],true)
            && self::id($row['SOURCE_ID']??null)===$id;
    }

    public static function project(array $response,int $id,string $dni,bool $invoicesOnly=false): array
    {
        if ($id<1||$dni===''||($response['ok']??null)!==true||($response['read_only']??null)!==true
            ||($response['projection']??null)!=='FULL'
            ||self::id($response['person']['anchor_enrollment_id']??null)!==$id
            ||!is_array($response['person']['enrollment_ids']??null)
            ||!in_array($id,$response['person']['enrollment_ids'],true)) {
            throw new RuntimeException('Consulta econòmica no acreditada.',403);
        }
        if (($response['coverage']??null)==='SELECTED_DOCUMENTS'
            && (!$invoicesOnly||$response['person']['enrollment_ids']!==[$id]))
            throw new RuntimeException('Àmbit documental no acreditat.',403);
        $anchors=array_values(array_filter(self::rows($response['enrollments']??null),
            static fn(array $r):bool=>self::id($r['ID']??null)===$id));
        if (count($anchors)!==1||($anchors[0]['DNI']??null)!==$dni) {
            throw new RuntimeException('Ha canviat la matrícula o l’alumne.',409);
        }
        $documents=[]; $exclusive=[]; $invoiceSeen=[];
        foreach (self::rows($response['invoices']??null) as $view) {
            $invoice=$view['invoice']??null;
            $uuid=self::uuid($invoice['uuid_factura']??null);
            if (($view['ok']??null)!==true||!$uuid||isset($invoiceSeen[$uuid])) {
                throw new UnexpectedValueException('Invalid SIF document');
            }
            $invoiceSeen[$uuid]=true;
            $lines=self::rows($view['lines']??null);
            $rels=self::rows($view['relations']??null);
            $resolved=self::rows($view['resolved_relations']??null);
            $explicit=array_merge($lines,$rels);
            $linked=false;
            foreach (array_merge($explicit,$resolved) as $row) {
                if (self::source($row,$id)) $linked=true;
            }
            if (!$linked) continue;
            // Do not infer the student allocation from a document, order or
            // common IDPAG. Only wholly scoped direct lines and relations may
            // carry a DOCUMENT amount; a rectification is never an invoice debt.
            $only=$lines!==[]&&$rels!==[];
            foreach ($explicit as $row) if (!self::source($row,$id)) $only=false;
            foreach ($resolved as $row) if (!self::source($row,$id)) $only=false;
            $ordinary=($invoice['is_rectificative']??null)===false
                &&($invoice['is_rectified_original']??null)===false
                &&($invoice['is_historical']??null)===false
                &&($invoice['estat_factura']??null)==='ISSUED';
            if ($only&&$ordinary) $exclusive[$uuid]=true;
            // Only already-returned PDF metadata from this exact linked
            // document. Delivery still requires UC080's independent ACL,
            // integrity and read-channel checks; no XML, QR or storage path.
            $pdfIds=[]; $hasPdfMetadata=false;
            foreach (is_array($view['documents']??null)?$view['documents']:[] as $document) {
                if (!is_array($document)) continue;
                $documentInvoice=$document['UUID_FACTURA']??$document['uuid_factura']??null;
                if ($documentInvoice!==null && self::uuid($documentInvoice)!==$uuid) continue;
                $type=$document['TIPUS']??$document['tipus']??null;
                $state=$document['ESTAT']??$document['estat']??null;
                if (!is_string($type)||strtoupper($type)!=='PDF') continue;
                $hasPdfMetadata=true;
                if (!is_string($state)||!in_array(strtoupper($state),['READY','ARCHIVED'],true)) continue;
                $pdfId=self::id($document['ID']??$document['id']??null);
                if ($pdfId!==null) $pdfIds[$pdfId]=$pdfId;
            }
            $documents[$uuid]=[
                'pdf_ids'=>array_values($pdfIds),
                'reference'=>self::text($invoice['num_visible']??null)??'Factura SIF',
                'date'=>self::text($invoice['data_emissio']??null),
                'historical'=>($invoice['is_historical']??null)===true,
                'rectificative'=>($invoice['is_rectificative']??null)===true,
                'rectified_original'=>($invoice['is_rectified_original']??null)===true,
                'state'=>self::text($invoice['estat_factura']??null),
                'payment_state'=>self::text($invoice['estat_cobrament']??null),
                'scope'=>$only&&$ordinary?'document':'no_attribution',
                'pending'=>null,
            ];
            if ($invoicesOnly) {
                $total=$invoice['totals']['total']??null;
                $documents[$uuid]['invoice_total']=is_string($total)&&preg_match('/^-?[0-9]{1,12}(?:\\.[0-9]{1,2})?$/D',$total)?$total:null;
                $documents[$uuid]['pdf_diagnostic']=$pdfIds?'READY':($hasPdfMetadata?'NOT_READY':'NO_RECORD');
            }
        }
        if ($invoicesOnly) return ['ok'=>true,'id'=>$id,'coverage'=>'SELECTED_DOCUMENTS',
            'documents'=>array_values($documents),'movements'=>[],'payments'=>[],'actions'=>[]];
        $moves=[]; $moveIds=[]; $relatedPayments=[];
        $rawMoves=self::rows($response['fund_movements']??null);
        foreach ($rawMoves as $row) {
            $uuid=self::uuid($row['UUID_MOVEMENT']??null);
            if (!$uuid) throw new UnexpectedValueException('Invalid movement ID');
            if (self::id($row['ID_INSC_ORIGEN']??null)===$id||self::id($row['ID_INSC_DESTI']??null)===$id) {
                $moveIds[$uuid]=true;
            }
        }
        foreach ($rawMoves as $row) {
            $uuid=self::uuid($row['UUID_MOVEMENT']??null);
            $reversal=self::uuid($row['REVERSES_UUID_MOVEMENT']??null);
            $direct=isset($moveIds[$uuid]);
            if (!$direct&&!isset($moveIds[$reversal??''])) continue;
            if (isset($moves[$uuid])) throw new UnexpectedValueException('Duplicate movement');
            $payment=self::uuid($row['UUID_PAYMENT']??null);
            if ($payment) $relatedPayments[$payment]=true;
            $moves[$uuid]=[
                'date'=>self::text($row['CREATED_AT']??null),
                'type'=>self::text($row['MOVEMENT_TYPE']??null),
                'origin'=>self::id($row['ID_INSC_ORIGEN']??null),
                'destination'=>self::id($row['ID_INSC_DESTI']??null),
                'amount'=>self::amount($row['IMPORT']??null),
                'currency'=>self::text($row['CURRENCY']??null),
                'linked_reversal'=>!$direct,
            ];
        }
        $allocations=[]; $paymentDocuments=[];
        foreach (self::rows($response['payment_allocations']??null) as $row) {
            $doc=self::uuid($row['UUID_FACTURA']??null);
            $pay=self::uuid($row['UUID_PAYMENT']??null);
            if (!$doc||!$pay) throw new UnexpectedValueException('Invalid allocation scope');
            // No participation in the shared invoice implies an enrollment-
            // specific payment. Display only allocations to exclusive documents.
            if (!isset($exclusive[$doc])) continue;
            $relatedPayments[$pay]=true;
            $paymentDocuments[$pay][$doc]=true;
            $allocations[$pay][]=[
                'invoice'=>$documents[$doc]['reference'],
                'amount'=>self::amount($row['IMPORT_ASSIGNAT']??null),
                'type'=>self::text($row['TIPUS_ASSIGNACIO']??null),
            ];
        }
        $payments=[]; $reviewDocs=[];
        foreach (self::rows($response['payments']??null) as $row) {
            $pay=self::uuid($row['UUID_PAYMENT']??null);
            if (!$pay) throw new UnexpectedValueException('Invalid payment scope');
            if (!isset($relatedPayments[$pay])) continue;
            if (isset($payments[$pay])) throw new UnexpectedValueException('Duplicate payment');
            $state=self::text($row['ESTAT']??null);
            if ($state!=='CONFIRMED') foreach ($paymentDocuments[$pay]??[] as $doc=>$_) $reviewDocs[$doc]=true;
            $payments[$pay]=[
                'date'=>self::text($row['DATA_MOVIMENT']??null),
                'type'=>self::text($row['TIPUS_MOVIMENT']??null),
                'method'=>self::text($row['METODE']??null),
                'state'=>$state,
                'idpag'=>self::id($row['IDPAG']??null),
                'transaction_amount'=>self::amount($row['IMPORT']??null),
                'allocations'=>$allocations[$pay]??[],
            ];
        }
        foreach ($paymentDocuments as $pay=>$docs) {
            if (!isset($payments[$pay])) foreach ($docs as $doc=>$_) $reviewDocs[$doc]=true;
        }
        $actions=[]; $review=$response['pending_review']??null;
        if (!is_array($review)) throw new UnexpectedValueException('Missing SIF review');
        foreach (self::rows($review['payment_actions']??null) as $row) {
            $pay=self::uuid($row['UUID_PAYMENT']??null);
            if (!isset($relatedPayments[$pay??''])) continue;
            foreach ($paymentDocuments[$pay]??[] as $doc=>$_) $reviewDocs[$doc]=true;
            $actions[]=['kind'=>'Acció de pagament','date'=>self::text($row['OCCURRED_AT']??null),
                'action'=>self::text($row['ACTION']??null),'state'=>self::text($row['RESULT']??null)];
        }
        foreach (self::rows($review['reconciliation_items']??null) as $row) {
            $pay=self::uuid($row['UUID_PAYMENT']??null);
            $doc=self::uuid($row['UUID_FACTURA']??null);
            if (!isset($exclusive[$doc??''])&&!isset($relatedPayments[$pay??''])) continue;
            if (isset($exclusive[$doc??''])) $reviewDocs[$doc]=true;
            foreach ($paymentDocuments[$pay]??[] as $target=>$_) $reviewDocs[$target]=true;
            $actions[]=['kind'=>'Conciliació','date'=>self::text($row['CREATED_AT']??null),
                'action'=>self::text($row['ITEM_TYPE']??null),'state'=>self::text($row['RESOLUTION_STATUS']??null)];
        }
        $seen=[];
        foreach (self::rows($response['invoice_outstanding']??null) as $row) {
            $doc=self::uuid($row['uuid_factura']??null);
            if (!$doc||isset($seen[$doc])) throw new UnexpectedValueException('Invalid outstanding document');
            $seen[$doc]=true;
            if (!isset($exclusive[$doc])) continue;
            if (isset($reviewDocs[$doc])||!is_string($row['estat_cobrament']??null)
                ||$row['estat_cobrament']!==$documents[$doc]['payment_state']) {
                $documents[$doc]['scope']='review';
                continue;
            }
            $amount=self::amount($row['outstanding']??null);
            if ($amount!==null&&!str_starts_with($amount,'-')) $documents[$doc]['pending']=$amount;
        }
        return ['ok'=>true,'id'=>$id,'coverage'=>'SELECTED_DOCUMENTS_AND_MOVEMENTS',
            'documents'=>array_values($documents),'movements'=>array_values($moves),
            'payments'=>array_values($payments),'actions'=>$actions];
    }
}
