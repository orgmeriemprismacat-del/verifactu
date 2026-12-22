<?php
declare(strict_types=1);

/**
 * Request-local consumer of the signed PAY academic-notice contract (#2198).
 * No token generation, payment arithmetic or fallback WEB balances. A fresh
 * instance belongs to one postcommit manager invocation. No public factory.
 */
final class Cur010ActivationPaymentAdapter
{
    private ?array $current = null;

    /** Owner receives exact identity and returns the signed endpoint result. */
    public function __construct(private Closure $readOwner) {}

    public function read(array $read): array
    {
        $this->current = null; // Never carry over a previous student's link.
        $i = $read['intent'] ?? [];
        $r = $read['recipient'] ?? [];
        $e = $read['edition'] ?? [];
        $id = (string)($r['ID'] ?? '');
        $idpag = (string)($r['IDPAG'] ?? '');
        $type = $r['TIPUS_INSC'] ?? null;
        $email = $r['CORREU'] ?? null;
        if (getenv('SIF_ENV') !== 'development'
            || ($i['type'] ?? null) !== 'STUDENT_ACTIVATED'
            || ($i['target_state'] ?? null) !== '1' || (string)($e['ESTAT'] ?? '') !== '1'
            || !is_string($i['event_id'] ?? null) || !preg_match('/^[a-f0-9]{32}$/D', $i['event_id'])
            || !preg_match('/^[1-9][0-9]{0,9}$/D', $id)
            || $id !== (string)($i['enrollment_id'] ?? '')
            || !preg_match('/^[1-9][0-9]{0,9}$/D', $idpag)
            || !in_array($type, ['', 'I', 'R', 'P', 'G'], true)
            || !is_string($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)
            || [(string)($e['ANY']??''),(string)($e['MES']??''),(string)($e['CURS']??'')]
                !== [(string)($i['year']??''),$i['month']??null,$i['course']??null]) {
            throw new DomainException('CUR010_PAY_SCOPE_REVIEW');
        }
        $hash = hash('sha256', strtolower(trim($email)));
        $request = ['operation_id'=>$i['event_id'], 'year'=>(string)$i['year'],
            'month'=>$i['month'], 'course_code'=>$i['course'], 'enrollment_id'=>$id,
            'idpag'=>$idpag, 'recipient_sha256'=>$hash];
        $response = ($this->readOwner)($request);
        if (!is_array($response) || ($response['_http_status'] ?? null) !== 200
            || ($response['ok'] ?? null) !== true || ($response['read_only'] ?? null) !== true
            || !is_array($response['result'] ?? null)) {
            throw new DomainException('CUR010_PAY_OWNER_REVIEW');
        }
        $result = $response['result'];
        $s = $result['snapshot'] ?? null;
        if (!is_array($s) || ($result['recipient_sha256']??null)!==$hash
            || ($s['operation_id']??null)!==$request['operation_id']
            || ($s['edition_id']??null)!==$request['year'].$request['course_code'].$request['month']
            || ($s['enrollment_id']??null)!==$id || ($s['idpag']??null)!==$idpag
            || ($s['enrollment_type']??null)!==$type) {
            throw new DomainException('CUR010_PAY_OWNER_REVIEW');
        }
        foreach (['paid_cents','total_cents','outstanding_cents'] as $k) {
            if (!is_int($s[$k]??null) || $s[$k]<0) throw new DomainException('CUR010_PAY_OWNER_REVIEW');
        }
        if ($s['outstanding_cents']!==max(0,$s['total_cents']-$s['paid_cents'])
            || !is_string($s['payment_method_label']??null)
            || ($s['paid_cents']>0 && trim($s['payment_method_label'])==='')) {
            throw new DomainException('CUR010_PAY_OWNER_REVIEW');
        }
        $url=$result['url']??null;
        if ($s['outstanding_cents']>0) {
            if (!is_string($url)||$url==='') throw new DomainException('CUR010_PAY_OWNER_REVIEW');
            $this->current=['scope'=>array_intersect_key($s,array_flip(['operation_id','edition_id',
                'enrollment_id','idpag','enrollment_type','paid_cents','total_cents','outstanding_cents']))
                +['student_email'=>$email], 'url'=>$url];
        } elseif ($url!==null) {
            throw new DomainException('CUR010_PAY_OWNER_REVIEW');
        }
        return $s;
    }

    /** Consume the exact link once for the planner's identical student/archive copies. */
    public function resolve(array $scope,string $environment): string
    {
        $current=$this->current;
        $this->current=null;
        if ($environment!=='development' || getenv('SIF_ENV')!=='development' || $current===null
            || count($scope)!==count($current['scope']) || array_diff_key($scope,$current['scope'])!==[]) {
            throw new DomainException('CUR010_PAY_SCOPE_REVIEW');
        }
        foreach ($current['scope'] as $key=>$value) {
            if (($scope[$key]??null)!==$value) throw new DomainException('CUR010_PAY_SCOPE_REVIEW');
        }
        return $current['url']; // The shared renderer validates exact PAY host/route/fragment.
    }
}
