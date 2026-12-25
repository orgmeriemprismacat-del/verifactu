<?php
declare(strict_types=1);

/** FAC044 visual QA only. No DB, API, fiscal identifiers or side effects. */
final class PendingRefundDevExamples
{
    /** No new feature switch: explicit GET opt-in after the existing DEV gate and ACL. */
    public static function requested(): bool
    {
        return ($_GET['mostra'] ?? null) === '1';
    }

    public static function cases(): array
    {
        if (getenv('SIF_ENV') !== 'development'
            || !in_array($_SERVER['HTTP_HOST'] ?? '', ['intranet-dev.prisma.cat', 'intranet-dev.prisma.cat:443'], true)
            || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET'
            || getenv('INTRA_PENDING_REFUNDS_DEV') !== '1' || !self::requested()) {
            throw new RuntimeException('DEV_EXAMPLES_NOT_AVAILABLE', 403);
        }
        $today = new DateTimeImmutable('today', new DateTimeZone('Europe/Madrid'));
        $date = static fn(int $age): string => $today->modify('-'.$age.' days')->format('Y-m-d');
        // Amounts in cents. These are presentation projections, never persisted ledgers.
        $scenarios = [
            ['AUTHORIZED','Anul·lació de curs',6000,6000,0,6000,12,'Retorn total autoritzat',9000,'REFUND_AUTHORIZED'],
            ['IN_PROGRESS','Baixa',8500,8500,0,8500,8,'Retorn per transferència en tramitació',8500,'REFUND_AUTHORIZED'],
            ['PARTIAL','Pagament duplicat',12000,12000,4000,8000,5,'Primer retorn parcial acreditat',12000,'REFUND_AUTHORIZED'],
            ['DECISION_REQUIRED','Anul·lació de curs',9500,0,0,9500,16,'Reserva íntegra pendent de decidir',9500,''],
            ['REVIEW','Excés',3500,3500,0,3500,23,'Incidència de titularitat del beneficiari',10000,'REFUND_AUTHORIZED'],
            ['COMPLETED','Baixa',7500,7500,7500,0,4,'Retorn total completat i conciliat',7500,'REFUND_AUTHORIZED'],
            ['CANCELLED','Anul·lació de curs',6500,0,0,0,31,'Conservació dels diners acordada',6500,'RETAINED'],
            ['REQUESTED','Reducció de preu',2500,0,0,0,2,'Petició pendent d’autorització',10000,''],
            ['FISCAL_REVIEW','Consulta alumne',0,0,0,0,19,'Revisió fiscal sense retorn autoritzat',8000,''],
            ['ENTITLEMENT_REVIEW','Anul·lació de curs',0,0,0,0,11,'Dret REGAL consumit pendent de decisió',9000,''],
            ['DECISION_REQUIRED','Anul·lació de curs',11000,0,0,11000,7,'Canvi de curs amb oferta exclusiva pendent',11000,'CHANGE_PENDING'],
            ['DECISION_REQUIRED','Baixa',14000,5000,5000,9000,13,'Primer tram retornat i romanent reservat',14000,'PARTIAL_REFUND_AUTHORIZED'],
            ['COMPLETED','Pagament duplicat',4500,4500,4500,0,1,'Retorn acreditat; projecció WEB pendent',4500,'REFUND_AUTHORIZED'],
            ['AUTHORIZED','Excés',10000,3000,0,10000,6,'Retorn parcial autoritzat i resta per decidir',12000,'PARTIAL_REFUND_AUTHORIZED'],
            ['REVIEW','Canvi de curs',12000,0,0,2000,3,'Traspàs acreditat pendent de tancar; conserva romanent',12000,'TRANSFER_PROJECTION_PENDING'],
            ['CANCELLED','Canvi de curs',10000,0,0,0,20,'Traspàs complet conciliat',10000,'TRANSFERRED'],
            ['PARTIAL','Baixa',9000,9000,2500,6500,9,'Retorn parcial amb projecció WEB pendent de revisió',9000,'REFUND_AUTHORIZED'],
        ];
        $courses = ['Educació emocional (prova)','Atenció a la diversitat (prova)','Recursos d’aula (prova)','Convivència a l’aula (prova)'];
        $cases = [];
        foreach ($scenarios as $index => [$state,$origin,$r,$a,$f,$b,$age,$reason,$paid,$resolution]) {
            $n = $index+1;
            $code = sprintf('%03d',$n);
            $reference = 'DEV-FAC044-'.$code;
            $original = 'FICTICI-F-'.$code;
            $history = [
                ['date'=>$date($age),'actor'=>'Operador de prova','event'=>'Expedient fictici incorporat per a revisió visual','action'=>'decision','version'=>1],
            ];
            $invoices = [['number'=>$original,'type'=>'F1 · Exemple','related'=>'','cents'=>$paid]];
            if ($a>0) {
                $invoices[] = ['number'=>'FICTICI-R-'.$code,'type'=>'Rectificativa · Exemple','related'=>$original,'cents'=>-$a];
                $history[] = ['date'=>$date(max(0,$age-1)),'actor'=>'Operador de prova','event'=>'Autorització fictícia del retorn','action'=>'authorize','version'=>2];
            }
            if ($f>0) {
                $history[] = ['date'=>$date(max(0,$age-2)),'actor'=>'Operador de prova',
                    'event'=>'Retorn fictici; cap moviment bancari','action'=>$state==='COMPLETED'?'COMPLETED':'PARTIAL','version'=>3,
                    'projection_status'=>$n===13?'PENDING':($n===17?'REVIEW':'ACKNOWLEDGED')];
            }
            $history[] = ['date'=>$date(max(0,$age-3)),'actor'=>'Operador de prova','event'=>$reason,'action'=>'note','version'=>4];
            $case = [
                // Deliberately not valid UUIDs, DNI/NIE, invoice numbers or DS_ORDER.
                'case_id'=>$reference,'reference'=>$reference,'student'=>'Alumne de prova '.$code,'dni'=>'DNI-FICTICI-'.$code,
                'course'=>$courses[$index%count($courses)],'course_code'=>'2026DEV-QA'.$code.'12','origin'=>$origin,
                'state'=>$state,'age_days'=>$age,'version'=>4,'reason'=>$reason,'notes'=>'Dades sintètiques de DEV, sense efectes econòmics.',
                'requested_cents'=>$r,'authorized_cents'=>$a,'confirmed_cents'=>$f,'reserved_cents'=>$b,
                'resolution'=>$resolution,'manage'=>true,'decide'=>true,'can_resolve'=>true,
                'retention_preview_only'=>true,'protected_split_available'=>false,'enrollment_ids'=>[],
                'decision_lots'=>$b>0?[['enrollment'=>'FICTICI-'.$code,'short'=>'PROVA-'.$code,'cents'=>$b]]:[],
                'fiscal_status'=>$state==='FISCAL_REVIEW'?'PENDING_REVIEW':($state==='ENTITLEMENT_REVIEW'?'ENTITLEMENT_PENDING':'NOT_REQUIRED'),
                'net_coverage_cents'=>$paid-$a,'payer'=>'Titular de prova '.$code,'beneficiary'=>'Beneficiari de prova '.$code,
                'requester'=>'Secretaria de prova','invoices'=>$invoices,'history'=>$history,
                'charges'=>[['reference'=>'COBRAMENT-FICTICI-'.$code,'method'=>$n%2===0?'Transferència':'Redsys','owner'=>'Titular de prova','cents'=>$paid,'date'=>$date($age+5)]],
            ];
            if ($origin==='Anul·lació de curs') $case['cancelled_edition']='2026:12:DEV-QA'.$code;
            if ($origin==='Baixa') $case['cancellation_date']=$date($age);
            if ($state==='ENTITLEMENT_REVIEW') $case['specialist_role']='REGAL · titularitat fictícia';
            if ($f>0) $case['projection_status']=$n===13?'PENDING':($n===17?'REVIEW':'ACKNOWLEDGED');
            if ($resolution==='CHANGE_PENDING') $case['change_discount_percent']=25;
            if ($resolution==='RETAINED') $case['kept_at_origin_cents']=$r;
            if (in_array($resolution,['TRANSFER_PROJECTION_PENDING','TRANSFERRED'],true)) {
                $case['transferred_cents']=$r-$b;
                $case['transfer_projection_status']='ACKNOWLEDGED';
            }
            $cases[]=$case;
        }
        return $cases;
    }
}
