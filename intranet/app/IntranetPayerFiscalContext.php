<?php
declare(strict_types=1);

require_once __DIR__.'/IntranetEnrollmentEconomicHistory.php';
require_once __DIR__.'/Uc007InvoiceEntryPageTag.php';
require_once __DIR__.'/LegacyInvoiceReadAuthorization.php';
require_once __DIR__.'/IntranetEnrollmentInvoiceQuery.php';

/** Read-only, selected-enrollment fiscal context. The SIF writer owns coverage.
 * No document amount is used as the debt and no rectification is issued here. */
final class IntranetPayerFiscalContext
{
    public static function read(Usuari $user,int $id,string $dni,int $offset=0):array
    {
        $result=['state'=>'UNAVAILABLE','items'=>[],'invoice_entry'=>false];
        try {
            LegacyInvoiceReadAuthorization::assertCanView($user);
            $result['invoice_entry']=Uc007InvoiceEntryPageTag::pageReady();
        } catch (Throwable $e) {
            return $result;
        }
        // The authorized UC007 owner is independent of UC042 and of the
        // full invoice page. An enabled but denied/unavailable UC007 is
        // never retried through another authorization path.
        if (getenv('SIF_UC007_QUERY_ENABLED')==='1') {
            try {
                $page=IntranetEnrollmentInvoiceQuery::read($user,$id,$dni,$offset);
                return self::projectUc007($page,$id,$offset)+['invoice_entry'=>$result['invoice_entry']];
            } catch (Throwable $e) {
                error_log('INTRA_PAYER_UC007_CONTEXT_UNAVAILABLE '.get_class($e));
                return $result;
            }
        }
        if ($offset!==0||getenv('SIF_UC042_ECONOMIC_UI_ENABLED')!=='1'||getenv('SIF_STUDENT_ECONOMIC_READ_ENABLED')!=='1')
            return $result;
        try {
            IntranetEnrollmentEconomicHistory::assertEnrollment($id,$dni);
            [$actor,$roles]=SifAuthenticatedActor::fromUser($user);
            $client=SifInternalApiClient::forStudentConsultation();
            $response=$client->viewSelectedEnrollmentDocuments($actor,$roles,$id);
            if (($response['_http_status']??null)!==200) return $result;
            $result['items']=self::project($response,$id,$dni);
            IntranetEnrollmentEconomicHistory::assertEnrollment($id,$dni);
            $result['state']='VISIBLE_RELATIONS';
        } catch (Throwable $e) {
            $result['items']=[];
            error_log('INTRA_PAYER_DOCUMENT_CONTEXT_UNAVAILABLE '.get_class($e));
        }
        return $result;
    }

    /** Only the canonical UC007 reader can provide this projected page.
     * Its MINIMAL representation may omit explicit fiscal flags; positive
     * canonical classifications are visible, but all-negative is NOT proof
     * of an ordinary invoice. Never expose PDF IDs or infer a debt here. */
    public static function projectUc007(array $page,int $id,int $offset):array
    {
        $docs=$page['documents']??null;
        $more=$page['has_more']??null;
        if ($id<=0||$offset<0||$offset>1000000||$offset%20!==0
            ||($page['ok']??null)!==true||($page['id']??null)!==$id
            ||($page['coverage']??null)!=='SELECTED_DOCUMENTS'||($page['offset']??null)!==$offset
            ||!is_array($docs)||!array_is_list($docs)||count($docs)>20||!is_bool($more)
            ||($more&&count($docs)!==20)||($page['next_offset']??null)!==$offset+count($docs))
            throw new RuntimeException('Pàgina documental UC007 no acreditada.',409);
        $items=[];
        foreach ($docs as $doc) {
            if (!is_array($doc)||!is_string($doc['reference']??null)||trim($doc['reference'])==='')
                throw new RuntimeException('Document UC007 no acreditat.',409);
            foreach (['rectificative','rectified_original','historical'] as $flag) {
                if (!is_bool($doc[$flag]??null)) throw new RuntimeException('Tipus documental UC007 no acreditat.',409);
            }
            $items[]=[
                'reference'=>$doc['reference'],'date'=>is_string($doc['date']??null)?$doc['date']:null,
                'state'=>is_string($doc['state']??null)?$doc['state']:null,
                'payment_state'=>is_string($doc['payment_state']??null)?$doc['payment_state']:null,
                'rectificative'=>$doc['rectificative'],'rectified_original'=>$doc['rectified_original'],
                'historical'=>$doc['historical'],'classification_known'=>false,'before_payment'=>null,'pending'=>null,
            ];
        }
        return ['state'=>'VISIBLE_RELATIONS','source'=>'UC007','offset'=>$offset,'has_more'=>$more,
            'next_offset'=>$offset+count($items),'items'=>$items];
    }

    /** Reuse the selected-documents authorization and exact source projection,
     * and retain only the canonical fiscal classification for each visible row. */
    public static function project(array $response,int $id,string $dni):array
    {
        if (($response['coverage']??null)!=='SELECTED_DOCUMENTS')
            throw new RuntimeException('Àmbit documental no acreditat.',409);
        // The shared projection intentionally normalizes missing flags to false.
        // For this fiscal UI, reject incomplete classification before projection.
        foreach ($response['invoices']??[] as $view) {
            foreach (['is_rectificative','is_rectified_original','is_historical'] as $flag) {
                if (!is_bool($view['invoice'][$flag]??null))
                    throw new RuntimeException('Tipus documental SIF no acreditat.',409);
            }
        }
        $full=IntranetEnrollmentEconomicHistory::project($response,$id,$dni,true);
        $items=[];
        foreach ($full['documents'] as $doc) {
            if (!is_bool($doc['rectificative']??null)||!is_bool($doc['rectified_original']??null)
                ||!is_bool($doc['historical']??null))
                throw new RuntimeException('Projecció documental SIF no actualitzada.',409);
            unset($doc['pdf_ids']); // download remains in the canonical document route
            $items[]=$doc+['before_payment'=>null,'classification_known'=>true]; // selected documents do not certify this flag
        }
        return $items;
    }
}
