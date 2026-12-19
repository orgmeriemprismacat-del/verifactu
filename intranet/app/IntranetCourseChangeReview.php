<?php
declare(strict_types=1);

/** Only the existing #2007 review pipeline. No writes or authorization. */
final class IntranetCourseChangeReview
{
    public static function read(Usuari $user,string $actor,int $id,string $dni,?array $target=null,?array $draft=null):array
    {
        $preview=$draft!==null;
        require_once __DIR__ . '/IntranetTransitionalCourseChangeReader.php';
        $result = IntranetTransitionalCourseChangeReader::read($id, $dni, $target);
        require_once __DIR__ . '/IntranetCourseChangeEconomicEvidence.php';
        $result['source']['economic_evidence'] = IntranetCourseChangeEconomicEvidence::read($user, $id, $dni);
        require_once __DIR__ . '/IntranetCourseChangeRefunds.php';
        $webPaid=$result['source']['legacy_projection']['pagament'];
        if (is_string($webPaid) && preg_match('/^0+(?:[.]0+)?$/D',$webPaid)) {
            $result['source']['charge_check']=IntranetCourseChangeEconomicEvidence::direct($user,$id);
        }
        require_once __DIR__ . '/IntranetCourseChangeTerms.php';
        IntranetCourseChangeTerms::attach($user,$result['source'],$dni);
        $cases = IntranetCourseChangeRefunds::read($user,$actor,$dni,$id);
        $result['source']['refunds'] = $cases;
        $result['source']['refund_review'] = IntranetCourseChangeRefunds::needsReview($cases);
        // X is never an ordinary change source. Allow only an indicative tariff
        // comparison; #2181 must attest origin, authorization and exact lots.
        if ($result['source']['state']==='X') {
            $result['source']['withdrawn_quote']=IntranetCourseChangeRefunds::withdrawnQuote($result['source'],$cases);
            if ($preview) throw new RuntimeException('Cal autoritzar el traspàs de la baixa des de Gestió de devolucions',409);
            if (isset($result['commercial_preview'])) {
                $p=$result['commercial_preview'];
                $result['commercial_preview']=$result['source']['withdrawn_quote']!==null && ($p['status']??null)==='ESTIMATE_ONLY'
                    ? ['status'=>'WITHDRAWN_QUOTE_ONLY']+array_intersect_key($p,array_flip(['rule','standard_cents','target_price_cents','origin_price_cents','price_difference_cents']))
                    : ['status'=>'REVIEW'];
            }
        }
        if ($target !== null) {
            $result['review_version'] = IntranetCourseChangeRefunds::revision($result);
        }
        if ($preview) {
            if (in_array($result['source']['charge_check']??null,['DIRECT_CHARGE','ATTRIBUTED_PAYMENT'],true)
                || ($result['source']['payment_attribution']??null)==='REVIEW') {
                throw new RuntimeException('Cal conciliar el cobrament del SIF amb la inscripció',409);
            }
            $version = $draft['version'] ?? null;
            if (!is_string($version) || !hash_equals($result['review_version'],$version)
                || $result['source']['refund_review']) {
                throw new RuntimeException('Cal actualitzar la matrícula i revisar les devolucions',409);
            }
            unset($draft['version']);
            require_once __DIR__ . '/IntranetCourseChangePreview.php';
            $result['review'] = IntranetCourseChangePreview::make($result, $draft, $dni);
        }
        if ($target !== null) {
            require_once __DIR__ . '/IntranetEqualPriceCourseChange.php';
            $result['equal_price_review'] = IntranetEqualPriceCourseChange::inspect($user, $result, $dni);
        }
        return $result;
    }
}
