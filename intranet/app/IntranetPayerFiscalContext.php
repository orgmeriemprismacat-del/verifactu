<?php
declare(strict_types=1);

require_once __DIR__.'/IntranetEnrollmentEconomicHistory.php';
require_once __DIR__.'/Uc007InvoiceEntryPageTag.php';
require_once __DIR__.'/LegacyInvoiceReadAuthorization.php';

/** Read-only, selected-enrollment fiscal context. The SIF writer owns coverage.
 * No document amount is used as the debt and no rectification is issued here. */
final class IntranetPayerFiscalContext
{
    public static function read(Usuari $user,int $id,string $dni):array
    {
        $result=['state'=>'UNAVAILABLE','items'=>[],'invoice_entry'=>false];
        try {
            LegacyInvoiceReadAuthorization::assertCanView($user);
            $result['invoice_entry']=Uc007InvoiceEntryPageTag::pageReady();
        } catch (Throwable $e) {
            return $result;
        }
        if (getenv('SIF_UC042_ECONOMIC_UI_ENABLED')!=='1'||getenv('SIF_STUDENT_ECONOMIC_READ_ENABLED')!=='1')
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
            $items[]=$doc+['before_payment'=>null]; // selected documents do not certify this flag
        }
        return $items;
    }
}
