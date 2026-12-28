<?php
declare(strict_types=1);

/** UC007 read-only bridge: exact WEB membership, independent invoice ACL and signed SIF page. */
final class IntranetEnrollmentInvoiceQuery
{
    public static function read(Usuari $user,int $id,string $dni,int $offset): array
    {
        require_once __DIR__.'/Uc007InvoiceEntryPageTag.php';
        require_once __DIR__.'/LegacyInvoiceReadAuthorization.php';
        require_once __DIR__.'/IntranetEnrollmentEconomicHistory.php';
        require_once __DIR__.'/SifAuthenticatedActor.php';
        require_once __DIR__.'/SifInternalApiClient.php';
        if (!Uc007InvoiceEntryPageTag::queryReady()) throw new RuntimeException('Consulta UC007 no habilitada.',503);
        LegacyInvoiceReadAuthorization::assertCanView($user,'/alumnes/factura/');
        IntranetEnrollmentEconomicHistory::assertEnrollment($id,$dni);
        [$actor,$roles]=SifAuthenticatedActor::fromUser($user);
        $client=SifInternalApiClient::forInvoiceQuery();
        $response=$client->searchInvoices($actor,$roles,[
            'source_type'=>'INSCRIPCIO','source_ids'=>[$id],
            'enrollment_offset'=>$offset,'enrollment_documents'=>true,
        ],20);
        $result=self::project($response,$id,$offset);
        if ($offset===0 && !$result['documents']) $result['legacy_reference']=IntranetEnrollmentEconomicHistory::legacyInvoiceReference($id,$dni);
        IntranetEnrollmentEconomicHistory::assertEnrollment($id,$dni);
        return $result;
    }

    public static function project(array $response,int $id,int $offset): array
    {
        $status=$response['_http_status']??null;
        if ($status!==200) throw new RuntimeException('Consulta SIF no disponible.',in_array($status,[403,404],true)?$status:503);
        $rows=$response['results']??null;
        $more=$response['has_more']??null;
        if (($response['ok']??null)!==true || !is_array($rows) || !array_is_list($rows)
            || count($rows)>20 || ($response['count']??null)!==count($rows)
            || !is_bool($more) || ($more && !$rows))
            throw new RuntimeException('Resposta UC007 invàlida.',502);
        $documents=[]; $seen=[];
        foreach ($rows as $row) {
            $uuid=$row['uuid_factura']??null;
            if (!is_array($row) || !is_string($uuid) || !preg_match('/^[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}$/iD',$uuid)
                || isset($seen[strtolower($uuid)]) || !is_array($row['enrollment_documents']??null) || !array_is_list($row['enrollment_documents']))
                throw new RuntimeException('Resposta UC007 invàlida.',502);
            $seen[strtolower($uuid)]=true;
            $pdfs=[]; $hasPdfMetadata=false;
            $full=is_bool($row['is_historical']??null);
            foreach ($full?$row['enrollment_documents']:[] as $doc) {
                if (!is_array($doc) || ($doc['UUID_FACTURA']??null)!==$uuid
                    || !is_string($doc['TIPUS']??null) || strtoupper($doc['TIPUS'])!=='PDF') continue;
                $hasPdfMetadata=true;
                if (!is_string($doc['ESTAT']??null) || !in_array(strtoupper($doc['ESTAT']),['READY','ARCHIVED'],true)) continue;
                $pdf=filter_var($doc['ID']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>2147483647]]);
                if ($pdf!==false) $pdfs[$pdf]=$pdf;
            }
            $type=is_string($row['tipus_factura']??null)?$row['tipus_factura']:'';
            $state=is_string($row['estat_factura']??null)?$row['estat_factura']:'';
            $total=$full?($row['totals']['total']??null):null;
            $documents[]=[
                'reference'=>is_string($row['num_visible']??null)?$row['num_visible']:'Factura SIF',
                'date'=>is_string($row['data_emissio']??null)?$row['data_emissio']:'',
                'state'=>$state,
                'payment_state'=>is_string($row['estat_cobrament']??null)?$row['estat_cobrament']:'',
                'historical'=>($row['is_historical']??null)===true || $state==='HISTORICAL',
                'rectificative'=>($row['is_rectificative']??null)===true || str_starts_with($type,'R'),
                'rectified_original'=>($row['is_rectified_original']??null)===true || $state==='RECTIFIED',
                'pdf_ids'=>array_values($pdfs),
                'invoice_total'=>is_string($total)&&preg_match('/^-?[0-9]{1,12}(?:\\.[0-9]{1,2})?$/D',$total)?$total:null,
                'pdf_diagnostic'=>!$full?'LIMITED':($pdfs?'READY':($hasPdfMetadata?'NOT_READY':'NO_RECORD')),
            ];
        }
        return ['ok'=>true,'id'=>$id,'coverage'=>'SELECTED_DOCUMENTS','documents'=>$documents,
            'movements'=>[],'payments'=>[],'actions'=>[],'offset'=>$offset,'has_more'=>$more,
            'next_offset'=>$offset+count($documents)];
    }
}
