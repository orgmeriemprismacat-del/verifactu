<?php
declare(strict_types=1);

/** Safe correlation for CUR-010. Never log exception messages, SQL or contact data. */
final class Cur010CommandDiagnostics
{
    private static string $stage='REQUEST';
    private static bool $developer=false;
    public static function actor(string $actor):void {self::$developer=$actor==='meriem_developer';}
    public static function developerDiagnostic(Throwable $e,string $reference):array
    {
        if (!self::$developer) return [];
        $d=['reference'=>$reference,'stage'=>self::$stage,'reason'=>self::classify($e)];
        $source=self::source($e);
        if ($source!==null) $d['source']=$source;
        return ['developer_diagnostic'=>$d];
    }
    public static function stage(string $stage):void
    {
        if (preg_match('/^[A-Z_]{1,48}$/D',$stage)) self::$stage=$stage;
    }
    public static function beforeEffects():bool
    { return in_array(self::$stage,['AUTHORIZATION','RUNTIME_COMPOSITION','LEASE','WEB_SCHEMA','CANCELLATION_COMPOSITION','ORDINARY_ADMISSION','ROOT_INGRESS'],true); }
    /** Exact allowlist of pre-root child failures; never expose raw SQL or personal data. */
    public static function childOwnerReason(Throwable $error):?string
    {
        $code=$error->getMessage();
        return $error instanceof DomainException&&$error->getCode()===409
            &&in_array($code,['CUR010_OWNER_AMBIGUOUS',
                'CUR010_OWNER_SHARED_RECEIPT',
                'CUR010_OWNER_CERTIFICATE',
                'CUR010_OWNER_UNVERIFIED',
                'CUR010_OWNER_UC006_DISABLED',
                'CUR010_OWNER_UC006_PAID_DISABLED',
                'CUR010_OWNER_INTRA_FAC044_DISABLED',
                'CUR010_OWNER_INTRA_FAC044_ACL',
                'CUR010_OWNER_PAY_FAC044_ACL',
                'CUR010_OWNER_PAY_FAC044_DISABLED',
                'CUR010_OWNER_PAY_SPECIALIST_SCHEMA',
                'CUR010_OWNER_WEB_CHILD_SCHEMA'],true)?$code:null;
    }
    /** The shared UC006 ensure helper captures its actual caller, with
     * DEBUG_BACKTRACE_IGNORE_ARGS. Never disclose paths or raw exceptions. */
    public static function source(Throwable $error):?string
    {
        if (($error instanceof Cur010Uc006PayFailure||$error instanceof Cur010RootPayFailure) && $error->paySource!==null) return $error->paySource;
        $source=$error instanceof IntranetCancellationValidation&&$error->validationSource!==null
            ?$error->validationSource:basename($error->getFile()).':'.$error->getLine();
        $frame=$error->getTrace()[0]??[];
        if (($frame['class']??null)==='Cur010IntranetBatchOwner'&&($frame['function']??null)==='need'
            &&($frame['file']??null)===$error->getFile()&&is_int($frame['line']??null))
            $source=basename($error->getFile()).':'.$frame['line'];
        return preg_match('/^[A-Za-z0-9_.-]{1,100}:[0-9]+$/D',$source)?$source:null;
    }
    public static function classify(Throwable $error):string
    {
        if (($reason=self::childOwnerReason($error))!==null) return $reason;
        if ($error instanceof Cur010Uc006PayFailure||$error instanceof Cur010RootPayFailure) return $error->getMessage();
        if ($error instanceof IntranetCancellationValidation) {
            if ($error->getMessage()==='Pagament no verificat.') return 'CUR010_UC006_PAYMENT_UNVERIFIED';
            $reasons=['CUR010_UC006_MAIL_EDITION_UNVERIFIED','CUR010_UC006_OPERATOR_PROFILE_UNVERIFIED',
                'CUR010_UC006_NOTICE_SCOPE_UNVERIFIED','CUR010_UC006_NOTICE_IDENTITY_UNVERIFIED',
                'CUR010_UC006_PREVIOUS_WITHDRAWAL_DATE','CUR010_UC006_PREVIEW_BINDING_UNVERIFIED',
                'CUR010_UC006_CHILD_FENCE_UNVERIFIED','CUR010_UC006_WEB_LOCK_BUSY',
                'CUR010_UC006_COMMERCIAL_OWNER_UNVERIFIED','CUR010_UC006_SOURCE_SCOPE_UNVERIFIED'];
            return in_array($error->validationReason,$reasons,true)?$error->validationReason:'CUR010_UC006_VALIDATION_FAILED';
        }

        $safe=['CUR010_ZERO_PAYMENT_METHOD_UNAVAILABLE','CUR010_ZERO_PAYMENT_EVIDENCE_CONFLICT','CUR010_CHILD_BINDING_UNVERIFIED','CUR010_ADMISSION_UNQUALIFIED','CUR010_ADMISSION_SCHEMA_REQUIRED','CUR010_ADMISSION_BUSY','CUR010_EDITION_IDENTITY_UNVERIFIED','CUR010_ROOT_IDENTITY_UNVERIFIED','CUR010_ROOT_PREVIOUS_STATE_MISMATCH','CUR010_ECONOMIC_SCOPE','CUR010_ORIGINAL_ROOT_MISSING','CUR010_WEB_SCHEMA_UNAVAILABLE','CUR010_ADMISSION_TABLE_REQUIRED',
            'CUR010_PAY_GATE','CUR010_PAY_ACL','CUR010_PAY_CONNECTION','CUR010_PAY_SCHEMA_UNAVAILABLE','CUR010_ECONOMIC_API_UNAVAILABLE','CUR010_EDITION_BUSY',
            'CUR010_EDITION_PREPARE_REVIEW','CUR010_NOTICE_DATE_REVIEW','CUR010_ALTERNATIVE_DATE_REVIEW','CUR010_NEXT_EDITION_CONFIG_REVIEW','CUR010_NEXT_EDITION_AMBIGUOUS','CUR010_NOTICE_EDITION_REVIEW','CUR010_NOTICE_ENROLLMENT_REVIEW','CUR010_PENDING_ENVELOPE_REVIEW','CUR010_NOTICE_FENCE_REVIEW','CUR010_NOTICE_TRANSPORT_UNAVAILABLE','CUR010_NOTICE_DELIVERY_UNCERTAIN','CUR010_NOTICE_PLAN_REVIEW','CUR010_SEALED_ENVELOPE_CHANGED','CUR010_FAC044_EVIDENCE_REVIEW','CUR010_FAC044_READ_UNAVAILABLE','CUR010_HISTORICAL_RECEIPT_REVIEW','CUR010_HISTORICAL_INVOICE_MISSING','CUR010_HISTORICAL_INVOICE_ATTRIBUTION_REQUIRED','CUR010_UC006_ECONOMIC_REVIEW','CUR010_UC006_REVIEW_SNAPSHOT_UNVERIFIED','CUR010_UC006_REVIEW_LINK_BLOCKED','CUR010_UC006_REVIEW_PAY_PERMISSION','CUR010_UC006_REVIEW_PAY_UNAVAILABLE','CUR010_UC006_REVIEW_PAY_PENDING','CUR010_UC006_REVIEW_PAY_IDENTITY','CUR010_UC006_PAY_LINK','CUR010_UC006_REVIEW_FISCAL_SCOPE','CUR010_UC006_REVIEW_EXCESS','CUR010_UC006_REVIEW_INSTALMENT_EVIDENCE','CUR010_UC006_ECONOMIC_API_UNAVAILABLE','CUR010_EDITION_CHILD_SNAPSHOT_REVIEW','CUR010_EDITION_SNAPSHOT_REVIEW','CUR010_MANIFEST_FINALIZATION_REVIEW','CUR010_STALE_OR_ALREADY_TARGET','CUR010_CLASSROOM_REVIEW','CUR010_SHARED_CLASSROOM_REVIEW','CUR010_LEGACY_CLASSROOM_REVIEW','CUR010_PENDING_ENROLLMENTS','CUR010_INNODB_REQUIRED','CUR010_LEASE_LOST','CUR010_ADMISSION_LOST','CUR010_ROSTER_CHANGED','CUR010_INTRA_SCOPE','CUR010_ORIGINAL_RECOVERY_REQUIRED','CUR010_RECOVERY_DEVELOPER_ONLY'];
        if (in_array($error->getMessage(),$safe,true)) return $error->getMessage();
        if ($error instanceof PDOException) {
            $errno=(int)($error->errorInfo[1]??0);
            return match($errno) {
                1054,1146,1305=>'CUR010_WEB_SCHEMA_UNAVAILABLE',
                1044,1045,1142,1143,1227,1370=>'CUR010_DB_PERMISSION_DENIED',
                1205,1213=>'CUR010_DB_LOCKED',
                default=>'CUR010_DATABASE_ERROR'
            };
        }
        return $error instanceof Error?'CUR010_RUNTIME_ERROR':'PREVIEW_UNAVAILABLE_OR_EXECUTION_BLOCKED';
    }
    public static function log(Throwable $error,?string $requestId=null,?string $stage=null,int $http=503,?int $child=null,?string $action=null):string
    {
        $reference=bin2hex(random_bytes(8));
        $original=$error;
        while ($error->getPrevious()!==null && !$error instanceof PDOException) $error=$error->getPrevious();
        $sqlstate=$error instanceof PDOException?(string)($error->errorInfo[0]??$error->getCode()):'';
        $sqlstate=preg_match('/^[0-9A-Z]{5}$/D',$sqlstate)?$sqlstate:'-';
        $errno=$error instanceof PDOException?(int)($error->errorInfo[1]??0):0;
        $safeStage=is_string($stage)&&preg_match('/^[A-Z_]{1,48}$/D',$stage)?$stage:self::$stage;
        $request=is_string($requestId)&&preg_match('/^[a-f0-9]{32}$/D',$requestId)?$requestId:'-';
        // Only a syntactically valid missing PHP symbol, never the message itself.
        $symbol='-';
        if ($error instanceof Error && preg_match('/^(?:Class|Interface|Trait) "([A-Za-z_][A-Za-z0-9_\\\\]*)" not found$/D',$error->getMessage(),$m)) $symbol=$m[1];
        elseif ($error instanceof Error && preg_match('/^Call to undefined (?:method|function) ([A-Za-z_][A-Za-z0-9_\\\\:]*)\(\)$/D',$error->getMessage(),$m)) $symbol=$m[1];
        error_log('CUR010_COMMAND_FAILED code='.$http.' class='.get_class($original).' reference='.$reference
            .' request='.$request.' stage='.$safeStage.' reason='.self::classify($original)
            .' symbol='.$symbol.' source='.(self::source($original instanceof IntranetCancellationValidation?$original:$error)??'-')
            .' child='.(is_int($child)&&$child>0?$child:'-')
            .' action='.(is_string($action)&&preg_match('/^[A-Z_]{1,64}$/D',$action)?$action:'-')
            .' sqlstate='.$sqlstate.' mysql_errno='.$errno);
        return $reference;
    }
}
