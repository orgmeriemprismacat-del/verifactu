<?php
declare(strict_types=1);

namespace Prisma\Sif\Database;

/**
 * Closed SELECT-only qualification of original sources57–87.
 * Reuses the existing fund-scope guard, native CREATE comparator and approved
 * CHECK adapter. No business services, grants, fiscal effects or second ledger.
 */
final class StructureRemainingPrefixGuard
{
    public function __construct(private ?StructureDevTransitionAuthority $devTransitionAuthority = null) {}

    private const MANIFEST_SHA='1f97daad6892bd6605058dd924fad28770e56a5f1b08ae0fa084f0449aed5c56';
    private const SOURCES=[
        '2026_10_26_000001_scope_usoc_course_change_fund_transfers.sql'=>'2c9399f1c5ef8d39164e82acd2c1ef202bebb429b1bdd8f4b4a44a1cff9f31d2',
        '2026_10_26_000002_uc087_academic_participant_capacity.sql'=>'0bbef2863017391511dc7678de00438e29fddfc117ec487164c8b34ee1370899',
        '2026_10_26_000090_uc090_postpay_commercial_approval.sql'=>'57c97158f33a12519d16ee7c576bbcc41b954ff6e77f5c46cf8eaea6522a160d',
        '2026_10_26_000091_uc090_postpay_coverage.sql'=>'28f0e3e5430fa5cdd6ef714a83153166bd878e4e290e0f9166d8c8f464904172',
        '2026_10_26_000092_uc090_canonical_outcome.sql'=>'a2429fa96394ceca66ecc3de5292b085e2c3eba7b57c846e8ee767780015c64f',
        '2026_10_27_000001_add_legacy_reconciliation_commands.sql'=>'1737b49d3bf787cfe917b8bc6d807f52872210663acc304d93634694a881f872',
        '2026_10_27_000001_add_recipient_scoped_checkout.sql'=>'ed7bbb926a95c03c380c0cc1e710679907e89f844a6119115113ab96f6b5e91c',
        '2026_10_27_000080_external_fiscal_document_grants.sql'=>'a84f8416bac40f4c5686dc09f6a9bc982d3792e4c008e2822082ed64ef06c167',
        '2026_10_27_000093_uc090_postpayment_request.sql'=>'6f8f9995ce4983f1a02120a4691cc450370fddebd3a2d25addadefc9944e66c5',
        '2026_10_27_000094_uc090_grant_intake_link.sql'=>'e48770d707aa0142281f39309f9c16212e769dc93035fe2840ab3866c7091d53',
        '2026_10_27_000095_uc090_commercial_authorities.sql'=>'cff14eed7fd3ce8bd202b4e51e5ae727fb1b7f73bd5dc8859ae63462bf4c2054',
        '2026_10_27_000096_uc090_approved_price.sql'=>'4fc5c6d348834160da4ea855a8cfe67f66220e7b06e3970ce76444340e8ecfad',
        '2026_10_27_000097_uc090_private_review.sql'=>'7d4418d7cd6097e5a179c9d6b77e0c958fd93b757686aa8f94ad45ed3cef28ee',
        '2026_10_27_000098_uc090_price_authority.sql'=>'f08e76f4cdb173568facd7c2947f523a15362dd8b0e24e0ca533af30dca1faac',
        '2026_10_27_000099_uc090_postpayment_private_proof.sql'=>'61685059ae45842f6bd1d8d8a2fff6e56c28e716bb483404ddad1a5d57a6fb93',
        '2026_10_27_000100_uc090_notification_outbox.sql'=>'56af960b319fac1fd7ab0b178e9574d92cf5c216c7ca90e1c3d761a0da23a6b2',
        '2026_10_27_000101_uc090_delivery_ack.sql'=>'8a59aef0a94e09c2dd47b1148577108718498ab0d6505dbf98590149e25ff291',
        '2026_10_27_000102_uc090_payer_consent.sql'=>'a338644d9b2ca37587621149af7dcde3d3c73f5741f1b92070ada7e27efa9a63',
        '2026_10_27_000103_uc090_independent_refund.sql'=>'6c9f1d773255518713d41f3b392089a5e6baf3b84e1d2b3094c3d14019daa8b4',
        '2026_10_27_000104_uc090_refund_review_grant.sql'=>'728f6427c02e909ea232ed52f7fc658f43b3fe3c1b9a8c430617f9abd143fe0f',
        '2026_10_28_000035_add_fiscal_audit_grants.sql'=>'d99d7a4057331a555a8471dcbcc6c0254c343ad7d2ac223572934c68c8ea91de',
        '2026_10_28_000105_uc090_notification_recovery_grant.sql'=>'60cd8b7c41562a66c9e05ef4c962cbebd7c8fbf89aabb33ce7c8c10b6b0ec9ef',
        '2026_10_28_000106_uc090_family_contract_scope.sql'=>'c885df232e01ce9d4f7c5f309cc1a8979dc00b8c150dfd159610cac144d479eb',
        '2026_10_28_000107_uc090_family_fiscal_allocation.sql'=>'03a448e704be0401eb2a4f0c143d18cf6925ff64f3aaf030754cc367689fded2',
        '2026_10_28_000108_uc090_family_payer_allocation.sql'=>'2ba27d0ab1fbb64b230dbadc38500d9e74a52f903e67b91f9904834ad27dfe77',
        '2026_10_28_000109_uc090_family_payer_lot_reservation.sql'=>'d8739df17b9ffd568f5af3829f2a753ad59d7b126bb57981e0e19164f8cfea81',
        '2026_10_28_000110_uc090_family_payer_consent.sql'=>'3d4821fc353efa96df8960b9e94fda9fceee8962da7cddf026919a9070f236e9',
        '2026_10_28_000111_uc090_family_credit_settlement.sql'=>'8635c5a7b0ad18db08a712ac215c88adfbf5f96c957841eda81f64cf94df5dd9',
        '2026_10_28_000112_uc090_family_refund_attestation.sql'=>'ee865d2b80883137a27e40de109d75b64531484ea115ff71b0d76f1acc40da3e',
        '2026_10_28_000113_uc090_family_notification_contact.sql'=>'827c96d10c3ddca98346ed0ee3525eeb7879a1470b74301b1630d6618c4e71ff',
        '2026_10_28_000114_uc090_family_notification_reconciliation.sql'=>'6f4a53debc3b918d5ceffa26b1fb36b376efd0c69a41051e407b39ab52785943',
    ];

    public static function supports(string $name): bool { return isset(self::SOURCES[$name]); }

    public function executionSql(\PDO $db,string $file,array $selected=[]): string
    {
        $actions=$this->actions($db,$file,$selected,false,false);
        return $actions===[]?'DO 0':implode("\n\n",$actions);
    }

    /** Literal CREATE/add-only ALTER or the separately approved atomic CHECK. */
    public function executionStatements(\PDO $db,string $file,array $selected=[]): array
    { return $this->actions($db,$file,$selected,false,true); }

    public function assertAfter(\PDO $db,string $file,array $selected=[]): void
    {
        $this->need($this->actions($db,$file,$selected,true,false)===[],
            'complete physical effects are absent; canonical ledger must not advance');
    }

    /** Source-bound forecast only; this method never grants DDL authority. */
    public function forecastContracts(array $selected,string $beforeName): array
    {
        Uc010GovernancePrefixRecoveryGuard::assertOriginalSelectedPrefix($selected);
        $position=array_search($beforeName,$selected,true);
        $this->need(is_int($position),'forecast consumer is outside selected original prefix');
        return $this->forecasts($selected,$position+1,$this->manifest());
    }

    private function actions(\PDO $db,string $file,array $selected,bool $post,bool $execute): array
    {
        $name=basename($file);
        $this->need(self::supports($name),'unsupported remaining source');
        Uc010GovernancePrefixRecoveryGuard::assertOriginalSelectedPrefix($selected);
        $position=array_search($name,$selected,true);
        $this->need(is_int($position)&&$position>=56&&$position<=86,'source outside original selected prefix');
        $step=$position+1;$source=$this->source($file,self::SOURCES[$name]);
        $manifest=$this->manifest();$record=$manifest['files'][$name];
        $this->need($record['step']===$step&&hash_equals($record['sha256'],self::SOURCES[$name]),'source/manifest identity differs');
        if ($step===57) {
            $guard=new UsocFundScopeMigrationGuard();
            if ($post) {$guard->assertAfter($db);$this->fundScopeData($db);return [];}
            $sql=$guard->executionSql($db,$file);
            if ($sql==='DO 0') {$this->fundScopeData($db);return [];}
            return [$sql];
        }
        if ($step===58) return $this->participantCapacity($db,$post);
        $contracts=new StructureCanonicalCreateContract();
        $forecasts=$this->forecasts($selected,$step,$manifest);
        if ($post||$execute) {
            // Retain closed profiles for actual earlier parents, but never use
            // an absent earlier file as execution authority. Earlier CREATEs
            // in this same file are appended as the source order is qualified.
            $forecasts=array_filter($forecasts,
                static fn(array $spec):bool=>$contracts->table($db,$spec['table'])!==[]);
        }
        $checks=new StructureCheckTransitionGuard($this->devTransitionAuthority);
        $actions=[];
        // Preserve the source ordering: source80 CREATE precedes its CHECK;
        // sources84–87 CHECK precedes CREATE;86 adds nullable delivery fields last.
        $parts=[];
        foreach ($record['creates'] as $create) {
            $offset=strpos($source,$create['sql']);
            $this->need(is_int($offset),'native CREATE fragment no longer belongs to immutable source');
            $parts[]=['offset'=>$offset,'kind'=>'create','create'=>$create];
        }
        if (StructureCheckTransitionGuard::supports($name)) {
            $offset=strpos($source,'ALTER TABLE uc090_postpayment_reviewer_grant');
            $this->need(is_int($offset),'closed CHECK fragment absent');
            $parts[]=['offset'=>$offset,'kind'=>'check'];
        }
        if (in_array($step,[73,86],true)) {
            $extension=$manifest['extensions'][(string)$step];
            $offset=strpos($source,$extension['sql']);
            $this->need(is_int($offset),'closed nullable extension fragment absent');
            $parts[]=['offset'=>$offset,'kind'=>'extension'];
        }
        usort($parts,static fn(array $a,array $b):int=>$a['offset']<=>$b['offset']);
        foreach ($parts as $part) {
            if ($part['kind']==='check') {
                if ($post) {$checks->assertAfter($db,$file,$selected);continue;}
                if ($execute) $actions=[...$actions,...$checks->executionStatements($db,$file,$selected)];
                else {$sql=$checks->executionSql($db,$file,$selected);if($sql!=='DO 0')$actions[]=$sql;}
                continue;
            }
            if ($part['kind']==='extension') {
                $actions=[...$actions,...$this->nullableExtension($db,$selected,$step,$manifest,$forecasts,$post,$execute)];
                continue;
            }
            $create=$part['create'];$table=$create['table'];
            if ($table==='uc090_postpayment_reviewer_grant') {
                // One shared full-table policy qualifies later CHECK producers
                // and capacity89. Do not freeze the source67 seven-action/30-byte
                // predecessor as a parallel policy in this generic comparator.
                $state=$checks->assertUc090ReviewerTable($db,$selected);
                $present=$state['present'];
            } else {
                $spec=$manifest['tables'][$table];
                if (in_array($table,['uc090_notification_outbox','uc090_family_notification_outbox'],true)) {
                    $next=$table==='uc090_notification_outbox'?73:86;
                    $new=$manifest['extensions'][(string)$next]['spec'];
                    $actual=$contracts->columns($db,$table);
                    $added=array_diff(array_keys($new['columns']),array_keys($spec['columns']));
                    if (array_intersect(array_keys($actual),$added)!==[]) {
                        $this->need($this->extensionRecognized($db,$selected,$next),
                            'nullable extension has no registered or first-pending producer');
                        $spec=$new;
                    }
                }
                $present=$contracts->inspect($db,$spec,$forecasts);
            }
            $this->need(!$post||$present,'postflight requires real CREATE table: '.$table);
            if (!$present) $actions[]=$create['sql'];
            // Earlier CREATEs in this same immutable file are valid previews
            // for later children (notably the source64 identity/access pair).
            $forecasts[$table]=$manifest['tables'][$table];
        }
        $this->need($parts!==[],'source has no qualified physical effects');
        return $actions;
    }

    private function nullableExtension(\PDO $db,array $selected,int $step,array $manifest,array $forecasts,
        bool $post,bool $execute): array
    {
        $ext=$manifest['extensions'][(string)$step];$table=$ext['table'];
        $base=$manifest['tables'][$table];$full=$ext['spec'];
        $contracts=new StructureCanonicalCreateContract();$columns=$contracts->columns($db,$table);
        $added=array_diff(array_keys($full['columns']),array_keys($base['columns']));
        if (array_intersect(array_keys($columns),$added)!==[]) {
            $this->need($this->extensionRecognized($db,$selected,$step),'unaccredited future nullable extension');
            $this->need($contracts->inspect($db,$full,$forecasts),'extension table absent');return [];
        }
        $present=$contracts->inspect($db,$base,$forecasts);
        $this->need(!$post&&!$this->registered($db,$selected[$step-1]),'registered/postflight extension is absent');
        $this->need(!$execute||$present,'execution requires physical nullable extension predecessor');
        if ($step===73&&$present) {
            // The source73 ALTER creates NULLs, not fabricated delivery proof.
            // SENDING/SENT rows cannot satisfy its new CHECK with those NULLs.
            $this->zero($db,"SELECT COUNT(*) FROM `uc090_notification_outbox` WHERE `STATUS` NOT IN ('PENDING','REVIEW_REQUIRED')",
                'historical delivery state needs independent evidence before nullable extension');
        }
        return [$ext['sql']];
    }

    private function participantCapacity(\PDO $db,bool $post): array
    {
        $contracts=new StructureCanonicalCreateContract();$table='commercial_operation_party';
        $this->need($contracts->table($db,$table)===[['table_type'=>'BASE TABLE','engine'=>'InnoDB',
            'collation'=>'utf8mb4_unicode_ci','create_options'=>'','comment'=>'']], 'unknown academic party table defaults');
        (new DirectTriggerMetadataVisibility())->assertForTables($db,[$table],true);
        $this->need($this->rows($db,'SELECT TRIGGER_NAME FROM information_schema.TRIGGERS
            WHERE TRIGGER_SCHEMA=DATABASE() AND EVENT_OBJECT_TABLE=?',[$table])===[], 'academic party trigger requires separate qualification');
        $column=$contracts->columns($db,$table)['NIF_CIF']??null;
        $this->need(is_array($column)&&preg_match('/^varchar\(([1-9][0-9]*)\)$/D',$column['COLUMN_TYPE'],$match)===1
            && $column['IS_NULLABLE']==='YES'&&$column['EXTRA']===''&&$column['GENERATION_EXPRESSION']===''
            && $column['CHARACTER_SET_NAME']==='utf8mb4'&&$column['COLLATION_NAME']==='utf8mb4_unicode_ci',
            'academic party NIF_CIF layout differs');
        $width=(int)$match[1];
        $this->need($width>=1&&$width<=16383,'unknown academic party capacity');
        if ($width>=30) return [];
        $this->need(!$post,'academic participant width30 postcondition absent');
        $this->need($this->rows($db,"SELECT FIND_IN_SET('NO_BACKSLASH_ESCAPES',@@SESSION.sql_mode) AS forbidden")[0]['forbidden']===0,
            'NO_BACKSLASH_ESCAPES requires separate capacity review');
        $default=$column['COLUMN_DEFAULT'];$comment=$column['COLUMN_COMMENT'];
        $quotedDefault=$default===null?'NULL':$db->quote($default);$quotedComment=$db->quote($comment);
        $this->need(is_string($quotedDefault)&&is_string($quotedComment),'native capacity quoting failed');
        return ['ALTER TABLE `commercial_operation_party` MODIFY COLUMN `NIF_CIF` VARCHAR(30)'
            .' CHARACTER SET `utf8mb4` COLLATE `utf8mb4_unicode_ci` NULL DEFAULT '.$quotedDefault.' COMMENT '.$quotedComment.';'];
    }

    private function fundScopeData(\PDO $db): void
    {
        $this->zero($db,"SELECT COUNT(*) FROM enrollment_fund_movement WHERE NOT (
            (SOURCE_UUID_FACTURA IS NULL AND DESTINATION_UUID_FACTURA IS NULL)
            OR (MOVEMENT_TYPE='INTERNAL_TRANSFER' AND SOURCE_UUID_FACTURA IS NOT NULL AND DESTINATION_UUID_FACTURA IS NOT NULL))",
            'pre-existing invoice scope CHECK violation');
        foreach (['SOURCE_UUID_FACTURA','DESTINATION_UUID_FACTURA'] as $column) {
            $this->zero($db,"SELECT COUNT(*) FROM enrollment_fund_movement c WHERE c.`$column` IS NOT NULL
                AND NOT EXISTS (SELECT 1 FROM factura p WHERE p.UUID_FACTURA=c.`$column`)",
                'pre-existing invoice scope FK orphan');
        }
    }

    private function forecasts(array $selected,int $step,array $manifest): array
    {
        $result=(new StructureIntermediatePrefixGuard())->forecastContracts($selected,$selected[$step-1]);
        foreach ($manifest['files'] as $name=>$record) {
            if ($record['step']>=$step) continue;
            $this->need(in_array($name,$selected,true),'earlier native CREATE not selected');
            $this->source(dirname(__DIR__,2).'/database/migrations/'.$name,self::SOURCES[$name]);
            foreach ($record['creates'] as $create) $result[$create['table']]=$manifest['tables'][$create['table']];
        }
        return $result;
    }

    private function extensionRecognized(\PDO $db,array $selected,int $step): bool
    {
        if (count($selected)<$step)return false;
        if($this->registered($db,$selected[$step-1]))return true;
        foreach(array_slice($selected,0,$step-1) as $name)if(!$this->registered($db,$name))return false;
        return true;
    }

    private function registered(\PDO $db,string $name): bool
    {
        $rows=$this->rows($db,'SELECT SHA256 FROM sif_schema_migration WHERE MIGRATION_FILE=?',[$name]);
        if($rows===[])return false;
        $hash=hash_file('sha256',dirname(__DIR__,2).'/database/migrations/'.$name);
        $this->need(count($rows)===1&&is_string($hash)&&hash_equals($hash,$rows[0]['SHA256']),'canonical predecessor ledger SHA differs');
        return true;
    }

    private function manifest(): array
    {
        $path=__DIR__.'/structure-remaining-prefix-contracts.json';
        $this->need(is_file($path)&&hash_equals(self::MANIFEST_SHA,(string)hash_file('sha256',$path)), 'closed native manifest SHA drift');
        $result=json_decode((string)file_get_contents($path),true,512,JSON_THROW_ON_ERROR);
        $this->need(($result['format']??null)==='PRISMA_CLOSED_NATIVE_CREATE_CONTRACTS_V1'
            &&($result['mysql_version']??null)==='8.0.40'&&array_keys($result['files'])===array_keys(self::SOURCES),
            'closed native manifest format/order differs');
        return $result;
    }

    private function source(string $file,string $expected): string
    {
        $this->need(is_file($file)&&hash_equals($expected,(string)hash_file('sha256',$file)), 'immutable canonical source SHA drift');
        $value=file_get_contents($file);$this->need(is_string($value),'canonical source unreadable');return $value;
    }

    private function zero(\PDO $db,string $sql,string $reason): void
    {
        $rows=$this->rows($db,$sql);$this->need(count($rows)===1&&count($rows[0])===1
            &&in_array(array_values($rows[0])[0],[0,'0'],true),$reason);
    }

    private function rows(\PDO $db,string $sql,array $params=[]): array
    {
        $statement=$db->prepare($sql);$this->need($statement instanceof \PDOStatement&&$statement->execute($params)===true,'metadata query failed');
        $rows=$statement->fetchAll(\PDO::FETCH_ASSOC);$this->need(is_array($rows)&&array_is_list($rows),'metadata response not qualified');return $rows;
    }

    private function need(bool $ok,string $reason): void
    { if(!$ok)throw new \RuntimeException('SIF remaining prefix REVIEW: '.$reason); }
}
