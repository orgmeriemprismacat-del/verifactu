<?php
declare(strict_types=1);

/** A browser row is not a document grant. Resolve it from fresh FAC044_READ data. */
final class PendingRefundCaseInvoice
{
    private static function assertCommand(array $cmd): void
    {
        if (count($cmd)!==4||array_diff(array_keys($cmd),['action','case_id','version','invoice_index'])!==[]
            ||($cmd['action']??null)!=='case_invoice_read'
            ||!is_string($cmd['case_id']??null)||!preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/Di',$cmd['case_id'])
            ||!is_int($cmd['version']??null)||$cmd['version']<1||$cmd['version']>4294967295
            ||!is_int($cmd['invoice_index']??null)||$cmd['invoice_index']<0)
            throw new RuntimeException('Invalid case document request',409);
    }

    public static function scope(mixed $cases,array $cmd): array
    {
        self::assertCommand($cmd);
        if (!is_array($cases)||!array_is_list($cases))
            throw new RuntimeException('Invalid case document request',409);
        $matches=array_values(array_filter($cases,static fn($c)=>is_array($c)&&($c['case_id']??null)===$cmd['case_id']));
        if (count($matches)!==1) throw new RuntimeException('Case not visible',403);
        $c=$matches[0]; $ids=$c['enrollment_ids']??null; $dni=$c['dni']??null;
        $f=$c['invoices'][$cmd['invoice_index']]??null;
        if (($c['version']??null)===$cmd['version'] && $ids===[]
            && (($c['usoc_entity_account']??null)===true||($c['uc004_entity_account']??null)===true)
            && is_array($f)&&is_string($f['number']??null)&&trim($f['number'])!==''&&strlen($f['number'])<=40
            && is_string($f['type']??null)&&preg_match('/^[A-Z0-9]{1,8}$/D',$f['type']))
            return ['specialist'=>true,'number'=>$f['number'],'type'=>$f['type']];
        if (($c['version']??null)!==$cmd['version']||!is_array($ids)||!array_is_list($ids)||count($ids)!==1
            ||!is_int($ids[0])||$ids[0]<1||$ids[0]>2147483647||!is_string($dni)||!preg_match('~^[a-z0-9./ -]{1,32}$~iD',$dni)
            ||!is_array($f)||!is_string($f['number']??null)||trim($f['number'])===''||strlen($f['number'])>40
            ||!is_string($f['type']??null)||!preg_match('/^[A-Z0-9]{1,8}$/D',$f['type']))
            throw new RuntimeException('Case document scope unavailable or stale',409);
        return ['id'=>$ids[0],'dni'=>$dni,'number'=>$f['number'],'type'=>$f['type']];
    }

    /** Preserve both the route ACL and independently authorized UC007 read. */
    public static function read(Usuari $user,string $actor,array $scope,array $cmd):array
    {
        if(($scope['specialist']??false)!==true)
            return IntranetEnrollmentEconomicHistory::readCaseInvoice($user,$scope['id'],$scope['dni'],$scope['number'],$scope['type']);
        require_once __DIR__.'/SifInternalApiClient.php';
        require_once __DIR__.'/Uc007InvoiceEntryPageTag.php';
        LegacyInvoiceReadAuthorization::assertCanView($user,'/alumnes/mostrar-alumne/');
        LegacyInvoiceReadAuthorization::assertCanView($user,'/alumnes/factura/');
        if(Uc007InvoiceEntryPageTag::queryReadiness()!=='READY')
            throw new RuntimeException('Specialist invoice read unavailable',503);
        $native=PendingRefundInbox::dispatch($actor,['FAC044_READ'],array_replace($cmd,['action'=>'specialist_invoice_scope']))['scope']??null;
        $uuid=$native['uuid_factura']??null;
        if(!is_string($uuid)||!preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/Di',$uuid)
            ||($native['number']??null)!==$scope['number']||($native['type']??null)!==$scope['type'])
            throw new RuntimeException('Specialist invoice identity mismatch',409);
        [$current,$roles]=SifAuthenticatedActor::fromUser($user);
        if($current!==$actor)throw new RuntimeException('Actor changed',403);
        $view=SifInternalApiClient::forInvoiceQuery()->viewInvoice($actor,$roles,$uuid);
        $inv=$view['invoice']??null;
        if(($view['_http_status']??null)!==200||($view['ok']??null)!==true
            ||($inv['uuid_factura']??null)!==$uuid||($inv['num_visible']??null)!==$scope['number']
            ||($inv['tipus_factura']??null)!==$scope['type']||!is_array($view['documents']??null)||!array_is_list($view['documents']))
            throw new RuntimeException('Specialist invoice not authorized or changed',409);
        $docs=[];
        foreach($view['documents'] as $doc){
            if(!is_array($doc)||($doc['UUID_FACTURA']??null)!==$uuid||($doc['TIPUS']??null)!=='PDF'
                ||!in_array($doc['ESTAT']??null,['READY','ARCHIVED'],true))continue;
            $id=filter_var($doc['ID']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>2147483647]]);
            if($id!==false)$docs[]=['ID'=>$id,'UUID_FACTURA'=>$uuid,'TIPUS'=>'PDF','ESTAT'=>$doc['ESTAT']];
        }
        $after=PendingRefundInbox::dispatch($actor,['FAC044_READ'],array_replace($cmd,['action'=>'specialist_invoice_scope']))['scope']??null;
        if($after!==$native)throw new RuntimeException('Specialist invoice scope changed',409);
        // Do not disclose other participants' line details. UC080 still gates the full PDF.
        return ['ok'=>true,'contextual'=>true,'specialist'=>true,'invoice'=>array_intersect_key($inv,array_flip(['uuid_factura','num_visible','tipus_factura','data_emissio','totals'])),
            'lines'=>[],'documents'=>$docs];
    }

    /** PDF only: resolve the same visible case/version/row again. The browser
     * supplies neither matrícula nor DNI, nor any new fiscal identity. */
    public static function pdfCommand(array $payload): array
    {
        $context=$payload['case_context']??null;
        if (count($payload)!==2 || !array_key_exists('document_id',$payload)
            || !is_array($context) || count($context)!==4
            || array_diff(array_keys($context),['case_id','version','invoice_index','invoice_uuid'])!==[]
            || !is_string($context['invoice_uuid']??null)
            || preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/Di',$context['invoice_uuid'])!==1)
            throw new RuntimeException('Context de PDF de l’expedient invàlid.',422);
        $command=['action'=>'case_invoice_read','case_id'=>$context['case_id'],
            'version'=>$context['version'],'invoice_index'=>$context['invoice_index']];
        self::assertCommand($command);
        return $command;
    }

    /** The selected document must still be the sole READY/ARCHIVED PDF of
     * the exact canonical invoice. Never authorize by document ID alone. */
    public static function assertPdfSelected(array $view,string $invoiceUuid,int $documentId): void
    {
        if (($view['ok']??null)!==true || ($view['contextual']??null)!==true
            || !is_string($view['invoice']['uuid_factura']??null)
            || strtolower($view['invoice']['uuid_factura'])!==strtolower($invoiceUuid)
            || !is_array($view['documents']??null) || !array_is_list($view['documents']))
            throw new RuntimeException('La factura de l’expedient ha canviat.',409);
        $documents=$view['documents'];
        if (count($documents)!==1 || !is_array($documents[0])
            || ($documents[0]['ID']??null)!==$documentId
            || ($documents[0]['UUID_FACTURA']??null)!==$view['invoice']['uuid_factura']
            || ($documents[0]['TIPUS']??null)!=='PDF'
            || !in_array($documents[0]['ESTAT']??null,['READY','ARCHIVED'],true))
            throw new RuntimeException('El PDF no pertany a la selecció actual de l’expedient.',403);
    }

    /** Same DEV access, FAC044 READ, Consulta alumne READ, Factures READ and
     * CSRF as case_invoice_read. Called before AND after the signed UC080
     * transport; no permission minted and no economic operations. */
    public static function authorizePdf(array $payload,int $documentId): array
    {
        if (getenv('SIF_ENV')!=='development' || getenv('INTRA_PENDING_REFUNDS_DEV')!=='1')
            throw new RuntimeException('Canal documental de l’expedient no disponible.',503);
        $command=self::pdfCommand($payload);
        require_once __DIR__.'/IntranetStudentConsultationAccess.php';
        require_once __DIR__.'/IntranetMutationCsrf.php';
        require_once __DIR__.'/PendingRefundInbox.php';
        require_once __DIR__.'/IntranetEnrollmentEconomicHistory.php';
        [$user]=IntranetStudentConsultationAccess::open(false);
        LegacyInvoiceReadAuthorization::assertCanView($user,PendingRefundRoute::FACTURACIO);
        IntranetMutationCsrf::assertValid('pending_refund_invoice_read',$_SERVER);
        $actor=SifAuthenticatedActor::fromUser($user);
        $visible=PendingRefundInbox::dispatch($actor[0],['FAC044_READ'],['action'=>'list','view'=>'detail'])['cases']??null;
        $scope=self::scope($visible,$command);
        $view=self::read($user,$actor[0],$scope,$command);
        self::assertPdfSelected($view,$payload['case_context']['invoice_uuid'],$documentId);
        return ['actor'=>$actor,'command'=>$command,'scope'=>$scope,
            'invoice_uuid'=>$view['invoice']['uuid_factura'],'document_id'=>$documentId];
    }
}
