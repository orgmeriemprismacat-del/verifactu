<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Aeat\FiscalSnapshotFactory;
use Prisma\Sif\Aeat\FiscalMapper;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\InvoiceBeforePaymentRedsysGuardRepository;

/**
 * Direct UC004 preview: report issuance prerequisites without reserving a
 * fiscal number, retaining mutation locks, creating a PDF or writing evidence.
 * The central issuer repeats the authoritative checks under its own locks.
 */
final class InvoiceBeforePaymentIssueReadiness
{
    public function __construct(private string $documentGeneratorVersion)
    {
    }

    public function check(\PDO $db, array $prepared, array $context, ?\PDO $web=null): ?array
    {
        $stage = 'PAYLOAD';
        $plan = null;
        try {
            $payload = $prepared['payload'];
            $payload['actor_type'] = 'HUMAN';
            $payload['actor_role'] = $context['actor_role'] ?? '';
            $payload['request_id'] = $context['request_id'] ?? '';
            $validated = (new InvoicePayloadValidator())->validate($payload);
            // The invoice, UC069 acceptance and grouped capacities must bind
            // the same hash, not a silently normalized version of the draft.
            (new PayloadIdempotencyValidator())->assertMatches($validated, $prepared['fingerprint']);
            (new FiscalMapper())->assertQualifiedInvoiceLines($validated['lines'], $validated['totals']);
            (new FiscalYearResolver())->resolveNewInvoiceYear($validated['year'] ?? null);
            $stage = 'MULTILINE_SETTLEMENT';
            if(($validated['uc004_context']['line_schema']??null)===Uc004MultilineModel::SCHEMA&&$web!==null){
                $plan=Uc004MultilineInitialIssue::inspect($db,$web,$validated);
                $stage='WEB_EDITION_ADMISSION';
                // Exercise the same edition admission/lock authority as confirm,
                // without issuing, reserving, projecting or writing a receipt.
                try {
                    TransitionalProjectionIngress::runOrdinaryScope($db,$web,$plan['lease_ids'],
                        static function(callable $checkpoint)use($db,$web,$validated,$plan):array {
                            if(Uc004MultilineInitialIssue::inspect($db,$web,$validated)!==$plan)
                                throw SifException::conflict('UC004 commercial scope changed before lease');
                            $checkpoint();
                            return [];
                        });
                } catch (\PDOException $error) {
                    throw new SifException('UC004_SQL_WEB_EDITION_ADMISSION',503,$error);
                }
            }else Uc004MultilineModel::assertIssueSupported($validated);

            $stage = 'ISSUER_IDENTITY';
            (new FiscalSnapshotFactory())->assertRuntimeReady();

            $stage = 'DOCUMENT_CONFIG';
            $version = trim($this->documentGeneratorVersion);
            if ($version === '' || strlen($version) > 80) {
                throw SifException::unavailable('Invalid invoice PDF generator version');
            }

            $stage = 'EXISTING_INVOICE';
            $guard = new InvoiceBeforePaymentRedsysGuardRepository();
            $relations = $validated['relations'];
            $guard->assertNoExistingSifInvoices($db, $relations);
            $stage = 'REDSYS_INTENT';
            $guard->assertNoBlockingCourseIntents($db, $relations);

            $stage = 'DISCOUNT_REVIEW';
            // The read-only fence check requires a transaction but does not
            // acquire the enrollment mutex or use SELECT FOR UPDATE.
            (new TransactionRunner($db))->run(static function (\PDO $db) use ($relations,$plan): void {
                ManualLinkedRuntime::assertCoherentFence();
                $ids=$plan['lease_ids']??array_map(static fn(array $relation):int=>(int)$relation['source_id'],$relations);
                foreach ($ids as $id) {
                    SensitiveDiscountPaymentFence::assertOpen($db, $id, false);
                }
            });
            return null;
        } catch (\Throwable $error) {
            $status = $error instanceof SifException ? $error->getCode() : 503;
            $code = 'UC004_ISSUE_' . $stage . ($status >= 500 ? '_UNAVAILABLE' : '_BLOCKED');
            if ($stage === 'MULTILINE_SETTLEMENT') {
                $detail = $error->getMessage();
                if (str_starts_with($detail, 'UC091 WEB transaction') || str_starts_with($detail, 'UC091 requires a WEB transaction'))
                    $code = 'UC004_ISSUE_GROUP_TRANSACTION_UNAVAILABLE';
                elseif (str_starts_with($detail, 'UC091 accepted quote is absent') || str_starts_with($detail, 'UC004 original group pricing unavailable'))
                    $code = 'UC004_ISSUE_GROUP_QUOTE_BLOCKED';
                elseif (str_starts_with($detail, 'UC091 ') || str_starts_with($detail, 'UC004 original group pricing differs'))
                    $code = 'UC004_ISSUE_GROUP_EVIDENCE_BLOCKED';
            }
            if ($status === 409 && self::conflictCode($error) === 'UC004_CONFLICT_COMMERCIAL_EVIDENCE'
                && str_starts_with($error->getMessage(), 'Group commercial ')) {
                $code = 'UC004_ISSUE_GROUP_EVIDENCE_BLOCKED';
            }
            // No fiscal ID, address, SQL, mail address or raw exception text.
            $ref = substr(hash('sha256', (string) ($context['request_id'] ?? '')), 0, 16);
            $diagnostic = self::databaseDiagnostic($error);
            if ($diagnostic['code'] !== null) $code = $diagnostic['code'];
            error_log('SIF_UC004_ISSUE_PREFLIGHT ref='.$ref.' code='.$code.' http='.$status
                .' kind='.get_class($error).' sqlstate='.$diagnostic['sqlstate']
                .' mysql_errno='.($diagnostic['mysql_errno'] ?? 'NONE')
                .' phase='.($diagnostic['phase'] ?? $stage)
                .' group_reason='.self::groupConflictReason($error));
            $result = ['code' => $code, 'reference' => $ref];
            if ($status===409) $result['conflict_code']=self::conflictCode($error);
            if ($diagnostic['phase'] !== null) $result['phase'] = $diagnostic['phase'];
            if ($diagnostic['mysql_errno'] !== null) $result['mysql_errno'] = $diagnostic['mysql_errno'];
            // Only allowlisted setting names, never the configured values.
            if ($stage === 'ISSUER_IDENTITY' && preg_match('/\b(SIF_(?:ISSUER|AEAT_SYSTEM|AEAT_INSTALLATION)_[A-Z_]+)\b/', $error->getMessage(), $match)) {
                $result['setting'] = $match[1];
            }
            return $result;
        }
    }
    /** Classify only known conflict families, never return the exception text. */
    public static function conflictCode(\Throwable $error): string
    {
        $message=$error->getMessage();
        if (str_starts_with($message,Uc004MultilineModel::ISSUE_BLOCK)
            || str_starts_with($message,'UC004 fiscal graph owner ')
            || str_starts_with($message,'UC004 initial owner needs authorized fiscal graph')
            || str_starts_with($message,'UC004 initial owner expired'))
            return 'UC004_CONFLICT_ISSUE_OWNER';
        if (preg_match('/^(?:Invoice-before-payment preview changed before confirmation|UC004 preview changed inside initial lease|UC004 commercial scope changed before lease|UC004 initial commercial evidence changed under FLOW)/D',$message))
            return 'UC004_CONFLICT_PREVIEW_CHANGED';
        if (preg_match('/^(?:Original invoice mail preview changed|No-mail decision preview changed|UC004 frozen mail preview changed|Original direct invoice template not found|Original UC004 delivery decision differs|Original UC004 delivery reservation missing|UC004 original delivery choice |Existing UC004 mail decision|Existing fiscal delivery reservation)/D',$message))
            return 'UC004_CONFLICT_MAIL_REVIEW';
        if (preg_match('/^(?:UC004 unresolved shared or individual TPV attempt|UC004 existing original card authorization|UC004 existing IDPAG receipt requires owner reconciliation|UC004 original IDPAG requires receipt reconciliation|Invoice-before-payment conflicts with an existing Redsys course intent)/D',$message))
            return 'UC004_CONFLICT_PAYMENT_IN_PROGRESS';
        if (preg_match('/^(?:CUR010 |Enrollment projection |UC004 initial FLOW transaction missing|UC004 cancelled enrollment|UC004 WEB projection needs recovery|UC004 specialist WEB projection needs recovery)/D',$message))
            return 'UC004_CONFLICT_ADMISSION';
        if (preg_match('/^(?:UC004 specialist coverage changed|UC004 commercial product already materialized|UC004 overlapping active fiscal roots|UC004 staged root not already materialized|UC004 existing family requires its verified fiscal recipient|One or more selected inscriptions are already claimed|One or more INSCRIPCIO origins are already claimed|Invoice-before-payment conflicts with an existing SIF invoice|UC004 existing invoice does not match the accepted command|UC004 original fiscal acceptance |UC004 original coverage differs|Idempotency key already exists with different payload)/D',$message))
            return 'UC004_CONFLICT_EXISTING_COVERAGE';
        if (preg_match('/^(?:Group commercial |Group responsible |Group participant |Frozen commercial participant document |UC004 original group pricing |UC004 initial WEB evidence changed|UC004 initial WEB baseline changed|UC004 complete WEB family changed|UC004 accepted GRUP quote changed|UC004 specialist price or family differs|UC004 new materialization requires complete price|UC004 historical receipt attribution changed|UC091 )/D',$message))
            return 'UC004_CONFLICT_COMMERCIAL_EVIDENCE';
        return 'UC004_CONFLICT_UNCLASSIFIED';
    }

    /** Fixed safe categories for DEV diagnosis, with no IDs or amounts. */
    public static function groupConflictReason(\Throwable $error): string
    {
        $message=$error->getMessage();
        foreach ([
            'Group commercial scoped owner '=>'SCOPED_OWNER',
            'Group commercial scoped operation identity '=>'SCOPED_OPERATION_IDENTITY',
            'Group commercial scoped price snapshot '=>'SCOPED_PRICE_SNAPSHOT',
            'Group commercial scoped member scope '=>'SCOPED_MEMBER_SCOPE',
            'Group commercial scoped participant '=>'SCOPED_PARTICIPANT',
            'Group commercial scoped line '=>'SCOPED_PRODUCT_LINE',
            'Group commercial scoped fiscal recipient '=>'SCOPED_FISCAL_RECIPIENT',
            'Group commercial operation identity '=>'OPERATION_IDENTITY',
            'Group commercial operation net '=>'NET_AMOUNT',
            'Group commercial operation price snapshot '=>'PRICE_SNAPSHOT',
            'Group commercial operation gross/discount '=>'GROSS_DISCOUNT',
            'Group commercial net-only family '=>'MEMBER_SCOPE',
            'Group commercial net-only payer '=>'PAYER',
            'Group commercial net-only participant '=>'PARTICIPANT',
            'Group commercial net-only line '=>'LINE_PROVENANCE',
            'Group commercial net-only product '=>'MISSING_PRODUCT',
            'Group commercial line '=>'PRODUCT_LINE',
            'Group responsible '=>'PAYER',
            'Group participant '=>'PARTICIPANT',
            'Frozen commercial participant document '=>'PARTICIPANT_DOCUMENT',
        ] as $prefix=>$reason) {
            if (str_starts_with($message,$prefix)) return $reason;
        }
        return 'NONE';
    }

    /** Classify JSON failures without reading exception messages/arguments or
     * exposing the input. Keep the precise throw site even under a wrapper. */
    public static function jsonDiagnostic(\Throwable $error): array
    {
        $source = static function (\Throwable $cause): string {
            $file = basename($cause->getFile());
            return preg_match('/^[A-Za-z0-9_-]+\.php$/D', $file) === 1
                ? $file . ':' . $cause->getLine() : 'UNKNOWN';
        };
        $result = ['source'=>$source($error), 'json_error'=>'NONE', 'json_op'=>'NONE'];
        for ($cause = $error; $cause !== null; $cause = $cause->getPrevious()) {
            if (!$cause instanceof \JsonException) continue;
            $result['source'] = $source($cause);
            $result['json_error'] = match ($cause->getCode()) {
                JSON_ERROR_DEPTH => 'DEPTH', JSON_ERROR_STATE_MISMATCH => 'STATE_MISMATCH',
                JSON_ERROR_CTRL_CHAR => 'CONTROL_CHARACTER', JSON_ERROR_SYNTAX => 'SYNTAX',
                JSON_ERROR_UTF8 => 'UTF8', JSON_ERROR_RECURSION => 'RECURSION',
                JSON_ERROR_INF_OR_NAN => 'NON_FINITE_NUMBER', JSON_ERROR_UNSUPPORTED_TYPE => 'UNSUPPORTED_TYPE',
                JSON_ERROR_INVALID_PROPERTY_NAME => 'INVALID_PROPERTY_NAME', JSON_ERROR_UTF16 => 'UTF16',
                default => 'UNKNOWN',
            };
            $result['json_op'] = 'UNKNOWN';
            foreach ($cause->getTrace() as $frame) {
                if (($frame['class'] ?? null) !== null) continue;
                $operation = $frame['function'] ?? null;
                if ($operation === 'json_encode' || $operation === 'json_decode') {
                    $result['json_op'] = $operation === 'json_encode' ? 'ENCODE' : 'DECODE';
                    break;
                }
            }
            break;
        }
        return $result;
    }

    /** Safe diagnostics only; never expose SQL, credentials, or raw exception messages. */
    public static function databaseDiagnostic(\Throwable $error): array
    {
        $result = ['code'=>null, 'sqlstate'=>'NONE', 'mysql_errno'=>null, 'phase'=>null,'denied_command'=>null,'denied_table'=>null];
        $phases = ['RUNTIME','SIF_TRANSACTION','WEB_SNAPSHOT','WEB_ENROLLMENT_ENGINE',
            'WEB_EDITION_ADMISSION','WEB_ENROLLMENT_SCOPE','WEB_USOC_QUOTE','SIF_REDSYS_ATTEMPTS','WEB_COMMERCIAL_FAMILY',
            'SIF_COMMERCIAL_HISTORY','SIF_GROUP_COMMERCIAL_ADMISSION','WEB_GROUP_SNAPSHOT','WEB_GROUP_QUOTE','WEB_GROUP_MEMBERS',
            'SIF_RECEIPT_HISTORY','WEB_IDPAG_SCOPE','SIF_EXISTING_COVERAGE','WEB_LIFECYCLE_ADMISSION'];
        for ($cause = $error; $cause !== null; $cause = $cause->getPrevious()) {
            if ($cause instanceof SifException && str_starts_with($cause->getMessage(), 'UC004_SQL_')) {
                $phase = substr($cause->getMessage(), strlen('UC004_SQL_'));
                if (in_array($phase, $phases, true)) $result['phase'] = $phase;
            }
            if (!$cause instanceof \PDOException) continue;
            $state = (string)($cause->errorInfo[0] ?? $cause->getCode());
            if (preg_match('/^[A-Z0-9]{5}$/D', $state)) $result['sqlstate'] = $state;
            $errno = (string)($cause->errorInfo[1] ?? '');
            if (preg_match('/^[1-9][0-9]{0,4}$/D', $errno)) {
                $result['mysql_errno'] = (int)$errno;
                $result['code'] = match (true) {
                    in_array((int)$errno, [1044,1045,1142,1143,1227,1370], true) => 'UC004_ISSUE_DATABASE_PERMISSION_UNAVAILABLE',
                    in_array((int)$errno, [1064,1149], true) => 'UC004_ISSUE_DATABASE_SQL_UNAVAILABLE',
                    in_array((int)$errno, [1054,1146], true) => 'UC004_ISSUE_DATABASE_SCHEMA_UNAVAILABLE',
                    default => null,
                };
            }
            if ($result['mysql_errno']===1142 && preg_match(
                "/\b(SELECT|INSERT|UPDATE|DELETE|REFERENCES|ALTER|LOCK TABLES) command denied .*? for table '([A-Za-z0-9_]{1,64})'/i",
                (string)($cause->errorInfo[2]??''),$denied)) {
                $result['denied_command']=strtoupper($denied[1]);
                $result['denied_table']=$denied[2];
            }
            break;
        }
        return $result;
    }

}
