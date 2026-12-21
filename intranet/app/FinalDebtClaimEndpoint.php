<?php
declare(strict_types=1);
require_once __DIR__.'/LegacyInvoiceReadContext.php';
require_once __DIR__.'/ClaimLegacyMutationGuard.php';
require_once __DIR__.'/EnrollmentCancellationRuntime.php';
require_once __DIR__.'/FinalDebtClaimReview.php';
require_once __DIR__.'/SifAuthenticatedActor.php';
require_once __DIR__.'/SifInternalApiClient.php';

final class FinalDebtClaimEndpoint
{
    public const PAGE='/facturacio/reclamacio-final/';

    public static function assertRuntime(): void
    {
        if(getenv('SIF_ENV')!=='development'||getenv('SIF_CLAIM_PAYMENT_UI_ENABLED')!=='1') throw new RuntimeException('Disponible només en DEV',503);
    }

    public static function run(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: private, no-store, max-age=0');
        header('X-Content-Type-Options: nosniff');
        $user=$intranet=null;
        try {
            self::assertRuntime();
            [$user,$intranet]=LegacyInvoiceReadContext::open(self::PAGE);
            $method=$_SERVER['REQUEST_METHOD']??'';
            if($method==='GET') {
                // Read-only, no client-supplied SQL or actor.
                if(array_diff(array_keys($_GET),['search','type','sort','direction','page','scope'])!==[]) throw new RuntimeException('Filtres no vàlids',422);
                $reader=new FinalDebtClaimReader(EnrollmentCancellationRuntime::webForCancellation());
                $result=$reader->list($_GET);
            } elseif($method==='POST') {
                ClaimLegacyMutationGuard::assertAllowed($user,$intranet,'FINAL');
                // No legacy mutation fallback, even if an old browser posts idInsc.
                if(count($_POST)!==3||($_POST['action']??null)!=='review'||!is_string($_POST['fingerprint']??null)
                    ||preg_match('/^[a-f0-9]{64}$/D',$_POST['fingerprint'])!==1) throw new RuntimeException('Acció no autoritzada',422);
                $id=ClaimLegacyMutationGuard::positiveInscriptionId($_POST['id_insc']??null);
                [$actor,$roles]=SifAuthenticatedActor::fromUser($user);
                $reader=new FinalDebtClaimReader(EnrollmentCancellationRuntime::webForCancellation());
                $row=$reader->source($id);
                // Browser may not use this route to enumerate unrelated records.
                $p=FinalDebtClaimReader::project($row);
                if(!FinalDebtClaimReader::reviewable($row)) throw new RuntimeException('La inscripció ja no pertany al llistat. Actualitza i concilia.',409);
                if(!hash_equals($p['fingerprint'],$_POST['fingerprint'])) throw new RuntimeException('La inscripció ha canviat. Actualitza el llistat.',409);
                $client=null;
                $getClient=static function()use(&$client): SifInternalApiClient { return $client??=new SifInternalApiClient(); };
                $result=FinalDebtClaimReview::inspect($row,$_POST['fingerprint'],
                    static fn(int $id)=>$getClient()->viewFinalDebtClaimHistory($actor,$roles,$id),
                    static fn(int $id)=>$getClient()->viewStudentEconomics($actor,$roles,$id));
                // A concurrent WEB change is not a valid preview, even if the SIF read succeeded.
                if(!hash_equals($p['fingerprint'],FinalDebtClaimReader::project($reader->source($id))['fingerprint'])) throw new RuntimeException('La inscripció ha canviat durant la consulta.',409);
                try { $result['responsible']=$reader->responsible($row); }
                catch(Throwable $ignored) { $result['responsible']=['status'=>'UNAVAILABLE']; }
                // No automatic UC006 command; that workflow requires its own access and
                // economic/fiscal decision. Offer navigation only for an individual X plan.
                $result['cancellation_review_url']=null;
                if($p['legacy_plan']['target']==='X'&&$p['state']==='1'&&$p['type']==='I'&&$row['ENTITAT']===null&&(int)$row['MEMBERS']===1) {
                    try {
                        LegacyInvoiceReadAuthorization::assertCanView($user,'/alumnes/mostrar-alumne/');
                        LegacyInvoiceMutationAuthorization::assertCanEdit($user,$intranet,'/alumnes/mostrar-alumne/');
                        $result['cancellation_review_url']='/alumnes/mostrar-alumne/';
                    } catch(Throwable $ignored) {}
                }
            } else { header('Allow: GET, POST'); throw new RuntimeException('Mètode no permès',405); }
            echo json_encode(['ok'=>true]+$result,JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE);
        } catch(Throwable $error) {
            $status=(int)$error->getCode(); if(!in_array($status,[401,403,405,409,422,503],true)) $status=503;
            http_response_code($status);
            // No SQL, credentials, recipient, internal API or exception text in JSON.
            error_log('INTRA_FAC027_READ_FAILURE class='.get_class($error).' status='.$status);
            echo json_encode(['ok'=>false,'status'=>$status===409?'REVIEW_REQUIRED':'UNAVAILABLE','message'=>match($status){
                401,403=>'Sessió o permís no vàlid.',409=>'Les dades han canviat o són ambigües. Actualitza i revisa la inscripció.',422=>'Petició no vàlida.',default=>'No es pot completar la consulta.'}]);
        } finally { LegacyInvoiceReadContext::persist($user,$intranet); }
    }
}
