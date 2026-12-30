<?php
declare(strict_types=1);
require_once __DIR__.'/FiscalProvinceProposal.php';

require_once __DIR__ . '/Uc023BillingEntityReadModel.php';
require_once __DIR__ . '/ManualInvoiceEntitySnapshot.php';

/**
 * SELECT-only fiscal proposal from intra_dev with optional complementary
 * province/country data. Does not claim authority over a SIF fiscal snapshot.
 */
final class ManualInvoiceEntityReadModel
{
    public function search(ConnexioIntranet $db, mixed $term): array
    {
        return (new Uc023BillingEntityReadModel())->search($db, $term);
    }

    public function detail(ConnexioIntranet $db, mixed $rawId): array
    {
        $proposal=(new Uc023BillingEntityReadModel())->lookup($db,$rawId);
        $id=(int)$proposal['entity_id'];
        $stmt=$db->prepare(
            'SELECT e.ID_RESP,r.ID,r.NOM,r.COGNOMS,r.CORREU,r.DATAI '
            . 'FROM entitats e LEFT JOIN entitats_resp r '
            . 'ON r.ID_RESP=e.ID_RESP AND r.DATAI<=CURRENT_TIMESTAMP '
            . 'AND (r.DATAF IS NULL OR r.DATAF>=CURRENT_TIMESTAMP) '
            . 'WHERE e.ID=? LIMIT 2'
        );
        if (!$stmt || !$stmt->bind_param('i',$id) || !$stmt->execute()
            || !$stmt->store_result() || $stmt->num_rows!==1
            || !$stmt->bind_result($group,$contactId,$first,$surname,$email,$from)
            || !$stmt->fetch()) {
            throw new RuntimeException('Contacte fiscal de l’entitat ambigu o no disponible',409);
        }
        $group=(int)$group;
        if($group<1)throw new RuntimeException('Grup del responsable invàlid',409);
        $db->closeStmt();
        $contact=null;$activeId=null;$activeFrom=null;
        if($contactId!==null){
            $activeId=(int)$contactId;
            $activeFrom=(string)$from;
            $contact=[
                'name'=>self::clean($first,150),
                'surname'=>self::clean($surname,150),
                'email'=>strtolower(self::clean($email,150)),
            ];
            if(filter_var($contact['email'],FILTER_VALIDATE_EMAIL)===false)
                throw new RuntimeException('Correu del responsable invàlid',409);
        }
        // DB migration is intentionally required; never silently invent a
        // persisted province when it was not stored in entitats.
        $extension=$db->prepare(
            'SELECT PROVINCIA,PAIS,IDENT_TIPUS,IDENT_PAIS '
            . 'FROM intra_manual_invoice_entity_fiscal '
            . 'WHERE ID_ENTITAT=? LIMIT 2'
        );
        if(!$extension || !$extension->bind_param('i',$id)
            || !$extension->execute() || !$extension->store_result()
            || $extension->num_rows>1
            || !$extension->bind_result($province,$country,$idType,$idCountry)) {
            throw new RuntimeException('Extensió fiscal de l’entitat no preparada',503);
        }
        $fiscal=[];
        if($extension->num_rows===1){
            if(!$extension->fetch())throw new RuntimeException('Dades fiscals incompletes',503);
            $fiscal=['PROVINCIA'=>$province,'PAIS'=>$country,
                'IDENT_TIPUS'=>$idType,'IDENT_PAIS'=>$idCountry];
        }
        $db->closeStmt();
        $old=$proposal['billing'];
        $billing=ManualInvoiceEntitySnapshot::canonicalBilling([
            'RAO'=>$old['name'],'CIF'=>$old['nif'],
            'ADRECA'=>$old['address'],'CP'=>$old['cp'],'POBLACIO'=>$old['city']
        ],$fiscal);
        $proposal['billing']=$billing;
        // Keep the revision and persisted billing byte-for-byte unchanged.
        $proposal['province_suggestion']=FiscalProvinceProposal::missing($billing);
        $proposal['contact']=$contact;
        $proposal['contacts']=$contact===null?[]:[$contact+['primary'=>true]];
        $proposal['additional_contacts_available']=false;
        // A missing migration or SELECT grant must not block reading the established principal.
        try {
            $q=$db->prepare('SELECT NOM,COGNOMS,CORREU FROM intra_manual_invoice_entity_contact '
                .'WHERE ID_ENTITAT=? ORDER BY NOM,COGNOMS,CORREU LIMIT 51');
            if(!$q->bind_param('i',$id)||!$q->execute()||!$q->store_result()||$q->num_rows>50
                ||!$q->bind_result($extraName,$extraSurname,$extraEmail))
                throw new RuntimeException('Responsables complementaris no disponibles',503);
            $extras=[];
            while(($fetched=$q->fetch())===true) {
                $extra=ManualInvoiceEntitySnapshot::contact([
                    'name'=>$extraName,'surname'=>$extraSurname,'email'=>$extraEmail
                ]);
                if(($contact['email']??null)===$extra['email'])continue;
                $extras[]=$extra+['primary'=>false];
            }
            if($fetched!==null)throw new RuntimeException('Consulta de responsables incompleta',503);
            $proposal['contacts']=array_merge($proposal['contacts'],$extras);
            $proposal['additional_contacts_available']=true;
        } catch (Throwable $error) {
            // Do not infer that missing results mean there are no other responsible contacts.
            error_log('INTRA_MANUAL_ADDITIONAL_CONTACT_READ_UNAVAILABLE '.get_class($error));
        } finally {
            $db->closeStmt();
        }
        $proposal['revision']=ManualInvoiceEntitySnapshot::revision(
            $id,$group,$activeId,$activeFrom,$billing,$contact
        );
        $proposal['contact_is_fiscal_recipient']=false;
        $proposal['fiscal_confirmation_required']=true;
        $proposal['can_issue_invoice']=false;
        return $proposal;
    }

    private static function clean(mixed $raw,int $limit): string
    {
        if(!is_string($raw) || trim($raw)==='' || strlen($raw)>$limit
            || preg_match('//u',$raw)!==1
            || preg_match('/[\x00-\x1f\x7f<>]/',$raw)===1) {
            throw new RuntimeException('Dada del contacte invàlida',409);
        }
        return (string)$raw;
    }
}
