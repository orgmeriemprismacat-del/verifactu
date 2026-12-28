<?php
declare(strict_types=1);

/** Bind contextual UC080 delivery to the same current WEB and SIF read scope. */
final class IntranetEnrollmentInvoicePdfContext
{
    public static function authorize(array $payload,int $documentId): array
    {
        $context=self::parse($payload);
        require_once __DIR__.'/IntranetStudentConsultationAccess.php';
        require_once __DIR__.'/IntranetMutationCsrf.php';
        require_once __DIR__.'/IntranetEnrollmentEconomicHistory.php';
        [$user]=IntranetStudentConsultationAccess::open(false);
        IntranetMutationCsrf::assertValid(IntranetStudentConsultationAccess::CSRF_SCOPE,$_SERVER);
        LegacyInvoiceReadAuthorization::assertCanView($user,'/alumnes/factura/');
        if ($context['channel']==='UC007') {
            require_once __DIR__.'/IntranetEnrollmentInvoiceQuery.php';
            $page=IntranetEnrollmentInvoiceQuery::read($user,$context['id'],$context['dni'],$context['offset']);
        } else {
            $page=IntranetEnrollmentEconomicHistory::read($user,$context['id'],$context['dni'],true);
        }
        self::assertSelected($page,$context,$documentId);
        $context['actor']=SifAuthenticatedActor::fromUser($user);
        return $context;
    }

    public static function parse(array $payload): array
    {
        $c=$payload['enrollment_context']??null;
        if (count($payload)!==2 || !array_key_exists('document_id',$payload)
            || !is_array($c) || count($c)!==4 || array_diff(array_keys($c),['id','dni','channel','offset'])!==[]
            || !is_string($c['id']??null) || !preg_match('/^[1-9][0-9]{0,9}$/D',$c['id']) || (int)$c['id']>2147483647
            || !is_string($c['dni']??null) || !preg_match('~^[a-z0-9./ -]{1,32}$~iD',$c['dni'])
            || trim($c['dni'])!==$c['dni']
            || !in_array($c['channel']??null,['UC007','UC042'],true)
            || !is_int($c['offset']??null) || $c['offset']<0 || $c['offset']>1000000
            || ($c['channel']==='UC042' && $c['offset']!==0))
            throw new RuntimeException('Context de factura invàlid.',422);
        return ['id'=>(int)$c['id'],'dni'=>$c['dni'],'channel'=>$c['channel'],'offset'=>$c['offset']];
    }

    public static function assertSelected(array $page,array $context,int $documentId): void
    {
        if (($page['ok']??null)!==true || ($page['id']??null)!==$context['id']
            || ($page['coverage']??null)!=='SELECTED_DOCUMENTS'
            || ($context['channel']==='UC007' && ($page['offset']??null)!==$context['offset'])
            || !is_array($page['documents']??null) || !array_is_list($page['documents']))
            throw new RuntimeException('Consulta documental no acreditada.',502);
        $matches=0;
        foreach ($page['documents'] as $row) {
            if (!is_array($row) || !is_array($row['pdf_ids']??null)) throw new RuntimeException('Consulta documental no acreditada.',502);
            if (in_array($documentId,$row['pdf_ids'],true)) ++$matches;
        }
        if ($matches!==1) throw new RuntimeException('El PDF no pertany a la selecció actual.',403);
    }
}
