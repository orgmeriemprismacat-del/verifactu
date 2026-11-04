<?php

declare(strict_types=1);

// Offline end-to-end: CSV + frozen SHA manifest -> PHP CLI -> immutable private JSONL.
if(PHP_SAPI!=='cli')exit(2);
$root=sys_get_temp_dir().'/uc011_economic_'.bin2hex(random_bytes(7));
if(!mkdir($root,0700,true))exit(2);
$src=$root.'/source';mkdir($src,0700);
$passed=0;$failed=0;
$assert=static function(bool $cond):void{if(!$cond)throw new RuntimeException('ASSERT_FAILED');};
$test=static function(string $name,callable $fn)use(&$passed,&$failed):void{
    try{$fn();$passed++;echo "PASS {$name}\n";}
    catch(\Throwable $e){$failed++;echo "FAIL {$name}: {$e->getMessage()}\n";}
};
$csv=static function(string $path,array $header,array $rows):void{
    $f=fopen($path,'x');if(!$f)throw new RuntimeException('FIXTURE_FAILED');
    fputcsv($f,$header,',','"','');
    foreach($rows as $row)fputcsv($f,$row,',','"','');
    fclose($f);chmod($path,0600);
};
$data=[
    'inscriptions'=>[['ID','DNI','DATA_INSC','CURS','ANY','MES','TIPUS_INSC',
        'A_PAGAR','PAGAMENT','DATA_PAG','FRACCIONAT','FRACCIO','IDPAG','FACTURA_RELACIONADA','DATA_BAIXA'],[
        '11','00000000X','2024-01-03 10:00:00','EDU01','2024','10','I','80.00','80.00','2024-01-05 10:00:00','1','2 quotes','700','901','0000-00-00 00:00:00'],[
        '12','11111111X','0000-00-00 00:00:00','EDU02','2024','11','I','90.00','50.00','2024-01-06 10:00:00','0','','700','901','2024-02-01 10:00:00']],
    'invoices'=>[['UUID_FACTURA','NUM_VISIBLE','TOTAL','ESTAT_FACTURA','ESTAT_AEAT','SOURCE_CHANNEL','DATA_EMISSIO'],
        ['invoice-1','A2024/1','80.00','HISTORICAL','NO_VERIFACTU','MIGRACIO','2024-01-05']],
    'relations'=>[['UUID_FACTURA','SOURCE_TYPE','SOURCE_ID','RELATION_TYPE','FACTURA_RELACIONADA'],
        ['invoice-1','INSCRIPCIO','11','ORIGIN','901'],['invoice-1','HISTORIC_WEB_FACTURES','100','HISTORIC_LINK','901']],
    'payments'=>[['UUID_PAYMENT','TIPUS_MOVIMENT','ESTAT','SOURCE_CHANNEL','IMPORT','DATA_MOVIMENT','IDPAG'],
        ['payment-1','CHARGE','CONFIRMED','MIGRACIO','80.00','2024-01-05 10:00:00','700']],
    'allocations'=>[['ID','UUID_PAYMENT','UUID_FACTURA','IMPORT_ASSIGNAT','TIPUS_ASSIGNACIO'],
        ['1','payment-1','invoice-1','80.00','INVOICE_PAYMENT']],
];
$sha=[];
foreach($data as $name=>$rows){$path=$src.'/'.$name.'.csv';$csv($path,$rows[0],array_slice($rows,1));$sha[$name]=hash_file('sha256',$path);}
$manifest=['contract'=>'UC011-HISTORY-EXPORTS-V1','sha256'=>$sha,
    'gestio_source_sha256'=>str_repeat('a',64),'sif_source_sha256'=>str_repeat('b',64)];
file_put_contents($src.'/manifest.json',json_encode($manifest,JSON_THROW_ON_ERROR));
$runner=dirname(__DIR__).'/scripts/rebuild-uc011-student-economic-history.php';
$invoke=static function(array $override=[],bool|string $secret=true,int $batchSize=1)use($src,$root,$runner):array{
    $args=['--inscriptions='.$src.'/inscriptions.csv','--invoices='.$src.'/invoices.csv',
        '--relations='.$src.'/relations.csv','--payments='.$src.'/payments.csv',
        '--allocations='.$src.'/allocations.csv','--manifest='.$src.'/manifest.json',
        '--batch-size='.$batchSize];
    $args=array_merge($args,$override);
    $cmd=array_merge([PHP_BINARY,'-d','memory_limit=512M',$runner],$args);
    $env=array_merge($_ENV,['UC011_HISTORY_HMAC_KEY'=>is_string($secret)
        ? $secret : ($secret ? str_repeat('Z',48) : '')]);
    $proc=proc_open($cmd,[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,null,$env);
    if(!is_resource($proc))throw new RuntimeException('CLI_START_FAILED');
    fclose($pipes[0]);$out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);
    fclose($pipes[1]);fclose($pipes[2]);$exit=proc_close($proc);
    return [$exit,json_decode($out,true),$err];
};
try{
    $test('dry-run-has-no-private-files',static function()use($invoke,$root,$assert):void{
        [$code,$res]=$invoke();$assert($code===0&&$res['mode']==='DRY_RUN');
        $assert($res['counts']['students']===2&&$res['counts']['exact_sif_allocations']===1);
        $assert(!file_exists($root.'/output'));
    });
    $test('write-private-two-batches-with-review-status',static function()use($invoke,$root,$assert):void{
        [$code,$res]=$invoke(['--write-private='.$root.'/output']);
        $assert($code===0&&$res['counts']['batches_written']===2);
        $f=$root.'/output/batch-000001.jsonl';
        $assert(is_file($f)&&((fileperms($f)&0077)===0));
        $contents=file_get_contents($f);
        $assert(!str_contains($contents,'00000000X')&&!str_contains($contents,'11111111X'));
        $obj=json_decode($contents,true,512,JSON_THROW_ON_ERROR);
        $assert($obj['fully_reconciled']===false && $obj['authoritative_pending_balance_cents']===null);
    });
    $test('replay-immutable-same-sha',static function()use($invoke,$root,$assert):void{
        [$code,$res]=$invoke(['--write-private='.$root.'/output']);
        $assert($code===0&&$res['counts']['batches_written']===0&&$res['counts']['batches_reused']===2);
    });
    $test('forged-output-detected',static function()use($invoke,$root,$assert):void{
        $path=$root.'/output/batch-000002.jsonl';$raw=file_get_contents($path);
        file_put_contents($path,$raw.'tampered');
        [$code,$res]=$invoke(['--write-private='.$root.'/output']);
        $assert($code===2&&$res['error_code']==='IMMUTABLE_BATCH_CONFLICT');
        file_put_contents($path,$raw);
    });
    $test('invalid-hmac-fails-closed',static function()use($invoke,$assert):void{
        [$code,$res]=$invoke([],false);
        $assert($code===2&&$res['error_code']==='HMAC_SECRET_REQUIRED');
    });
    $test('source-hash-drift-fails-before-processing',static function()use($invoke,$src,$assert):void{
        file_put_contents($src.'/payments.csv',"\n",FILE_APPEND);
        [$code,$res]=$invoke();$assert($code===2&&$res['error_code']==='SOURCE_SHA256_MISMATCH');
        $bytes=file_get_contents($src.'/payments.csv');file_put_contents($src.'/payments.csv',substr($bytes,0,-1));
    });
    $test('invalid-batch-number-fails',static function()use($invoke,$assert):void{
        [$code,$res]=$invoke(['--start-batch=0']);
        $assert($code===2&&$res['error_code']==='INVALID_BATCH_NUMBER');
    });
    $test('duplicate-flag-fails',static function()use($invoke,$assert):void{
        [$code,$res]=$invoke(['--batch-size=2']);
        $assert($code===2&&$res['error_code']==='INVALID_UC011_CLI_ARGUMENT');
    });
    $test('private-output-inside-code-rejected-before-mkdir',static function()use($invoke,$assert):void{
        $forbidden=dirname(__DIR__).'/uc011-private-forbidden-'.bin2hex(random_bytes(6));
        try {
            $assert(!file_exists($forbidden));
            [$code,$res]=$invoke(['--write-private='.$forbidden]);
            $assert($code===2&&$res['no_db_write']===true&&!file_exists($forbidden));
        } finally {
            // Only our unique test directory, never another developer's files.
            if (is_dir($forbidden)) @rmdir($forbidden);
        }
    });
    $test('direct-source-file-symlink-rejected-before-read',
        static function()use($invoke,$root,$src,$assert):void {
            $alias=$root.'/source-alias.csv';
            if(!symlink($src.'/inscriptions.csv',$alias))throw new RuntimeException('FIXTURE_SYMLINK_FAILED');
            try {
                [$code,$result]=$invoke(['--inscriptions='.$alias]);
                $assert($code===2&&$result['no_db_write']===true);
            } finally { unlink($alias); }
        });
    $test('ancestor-source-directory-symlink-rejected',
        static function()use($invoke,$root,$src,$assert):void {
            $alias=$root.'/source-dir-alias';
            if(!symlink($src,$alias))throw new RuntimeException('FIXTURE_SYMLINK_FAILED');
            try {
                [$code,$result]=$invoke(['--inscriptions='.$alias.'/inscriptions.csv']);
                $assert($code===2&&$result['no_db_write']===true);
            } finally { unlink($alias); }
        });
    $test('symlink-output-ancestor-does-not-create-directory',
        static function()use($invoke,$root,$assert):void {
            $safe=$root.'/output-real';
            mkdir($safe,0700);
            $alias=$root.'/output-directory-alias';
            if(!symlink($safe,$alias))throw new RuntimeException('FIXTURE_SYMLINK_FAILED');
            try {
                [$code,$result]=$invoke(['--write-private='.$alias.'/new-folder']);
                $assert($code===2&&$result['no_db_write']===true);
                $assert(!file_exists($safe.'/new-folder'));
            } finally { unlink($alias); rmdir($safe); }
        });
    $test('dotdot-output-path-rejected-before-mkdir',
        static function()use($invoke,$root,$assert):void {
            $target=$root.'/should-not-exist';
            [$code,$result]=$invoke(['--write-private='.$root.'/source/../should-not-exist']);
            $assert($code===2&&$result['no_db_write']===true&&!file_exists($target));
        });
    $test('batch-window-select-only-one-batch',static function()use($invoke,$root,$assert):void{
        [$code,$res]=$invoke(['--start-batch=2','--max-batches=1','--write-private='.$root.'/output']);
        $assert($code===0&&$res['counts']['batches_reused']===1);
    });
    $test('partial-global-sif-payment-keeps-attribution-but-requires-review',
        static function()use($invoke,$root,$src,$assert):void{
            $file=$src.'/payments.csv';$manifestFile=$src.'/manifest.json';
            $original=file_get_contents($file);
            $originalManifest=file_get_contents($manifestFile);
            try {
                $modified=str_replace('MIGRACIO,80.00,','MIGRACIO,100.00,',$original,$changed);
                $assert($changed===1);
                file_put_contents($file,$modified);
                $manifest=json_decode($originalManifest,true,512,JSON_THROW_ON_ERROR);
                $manifest['sha256']['payments']=hash_file('sha256',$file);
                file_put_contents($manifestFile,json_encode($manifest,JSON_THROW_ON_ERROR));
                [$code,$summary]=$invoke(['--write-private='.$root.'/partial-global']);
                $assert($code===0 && $summary['counts']['unallocated_sif_payments']===1);
                $projection=json_decode(file_get_contents(
                    $root.'/partial-global/batch-000001.jsonl'),true,512,JSON_THROW_ON_ERROR);
                $assert($projection['enrollments'][0]['sif_charge_cents']===8000);
                $assert($projection['enrollments'][0]['reconciliation_status']==='REVIEW_REQUIRED');
                $assert(in_array('SIF_PAYMENT_ALLOCATION_INCOMPLETE',
                    array_column($projection['issues'],'code'),true));
            } finally {
                file_put_contents($file,$original);
                file_put_contents($manifestFile,$originalManifest);
            }
        });
    $test('global-multi-invoice-conservation-valid-for-single-student-slice',
        static function()use($invoke,$root,$src,$assert):void{
            $names=['invoices','relations','payments','allocations'];
            $original=[];$manifestFile=$src.'/manifest.json';
            $originalManifest=file_get_contents($manifestFile);
            foreach($names as $name)$original[$name]=file_get_contents($src.'/'.$name.'.csv');
            try {
                file_put_contents($src.'/invoices.csv',$original['invoices'].
                    "invoice-2,A2024/2,20.00,HISTORICAL,NO_VERIFACTU,MIGRACIO,2024-01-05\n");
                file_put_contents($src.'/relations.csv',$original['relations'].
                    "invoice-2,INSCRIPCIO,12,ORIGIN,901\n");
                $paymentModified=str_replace('MIGRACIO,80.00,','MIGRACIO,100.00,',
                    $original['payments'],$changed);
                $assert($changed===1);
                file_put_contents($src.'/payments.csv',$paymentModified);
                file_put_contents($src.'/allocations.csv',$original['allocations'].
                    "2,payment-1,invoice-2,20.00,INVOICE_PAYMENT\n");
                $manifest=json_decode($originalManifest,true,512,JSON_THROW_ON_ERROR);
                foreach($names as $name){
                    $manifest['sha256'][$name]=hash_file('sha256',$src.'/'.$name.'.csv');
                }
                file_put_contents($manifestFile,json_encode($manifest,JSON_THROW_ON_ERROR));
                [$code,$summary]=$invoke(['--write-private='.$root.'/global-split']);
                $assert($code===0 && $summary['counts']['unallocated_sif_payments']===0);
                $projection=json_decode(file_get_contents(
                    $root.'/global-split/batch-000001.jsonl'),true,512,JSON_THROW_ON_ERROR);
                $assert($projection['enrollments'][0]['sif_charge_cents']===8000);
                $assert($projection['enrollments'][0]['reconciliation_status']==='TECHNICAL_MATCH_REVIEW_REQUIRED');
            } finally {
                foreach($names as $name)file_put_contents($src.'/'.$name.'.csv',$original[$name]);
                file_put_contents($manifestFile,$originalManifest);
            }
        });
    $sourceMutation=static function (string $label,callable $modify,string $expectedError)
        use ($src,$root,$invoke,$assert):void {
        $csvPath=$src.'/inscriptions.csv';
        $manifestPath=$src.'/manifest.json';
        $original=file_get_contents($csvPath);
        $originalManifest=file_get_contents($manifestPath);
        $out=$root.'/preflight-'.$label;
        try {
            $mutated=$modify($original);
            $assert(is_string($mutated)&&$mutated!==$original);
            file_put_contents($csvPath,$mutated);
            $manifest=json_decode($originalManifest,true,512,JSON_THROW_ON_ERROR);
            $manifest['sha256']['inscriptions']=hash_file('sha256',$csvPath);
            file_put_contents($manifestPath,json_encode($manifest,JSON_THROW_ON_ERROR));
            [$code,$result]=$invoke(['--write-private='.$out]);
            $assert($code===2 && ($result['error_code']??null)===$expectedError);
            $assert(!file_exists($out)); // Preflight failed before mkdir.
        } finally {
            file_put_contents($csvPath,$original);
            file_put_contents($manifestPath,$originalManifest);
        }
    };
    $test('cross-dni-source-id-duplicate-aborts-before-output',
        static function ()use($sourceMutation,$assert):void {
            $sourceMutation('cross-dni',static function(string $csv)use($assert):string{
                $mutated=preg_replace('/^12,11111111X,/m','11,11111111X,',$csv,1,$count);
                $assert($count===1&&is_string($mutated));return $mutated;
            },'DUPLICATE_SOURCE_ENROLLMENT_ID');
        });
    $test('zero-prefixed-id-alias-aborts-before-output',
        static function ()use($sourceMutation,$assert):void {
            $sourceMutation('id-alias',static function(string $csv)use($assert):string{
                $mutated=preg_replace('/^12,11111111X,/m','00011,11111111X,',$csv,1,$count);
                $assert($count===1&&is_string($mutated));return $mutated;
            },'DUPLICATE_SOURCE_ENROLLMENT_ID');
        });
    $test('reappearing-student-group-aborts-before-output',
        static function ()use($sourceMutation,$assert):void {
            $sourceMutation('student-reentry',static function(string $csv)use($assert):string{
                $records=explode("\n",trim($csv));
                $assert(count($records)===3);
                $records[]=preg_replace('/^11,00000000X,/','13,00000000X,',$records[1],1,$count);
                $assert($count===1);
                return implode("\n",$records)."\n";
            },'INPUT_NOT_GROUPED_BY_STUDENT');
        });
    $test('nonincreasing-ids-in-a-student-group-abort-before-output',
        static function ()use($sourceMutation,$assert):void {
            $sourceMutation('misordered-ids',static function(string $csv)use($assert):string{
                $mutated=preg_replace('/^12,11111111X,/m','10,00000000X,',$csv,1,$count);
                $assert($count===1&&is_string($mutated));return $mutated;
            },'SOURCE_ENROLLMENT_IDS_NOT_ORDERED');
        });
    $test('overlarge-student-history-rejected-before-output',
        static function ()use($sourceMutation,$assert):void {
            $sourceMutation('overlarge',static function(string $csv)use($assert):string{
                $records=explode("\n",trim($csv));
                $assert(count($records)===3);
                $lines=[$records[0]];
                for($id=1;$id<=20001;$id++){
                    $lines[]=preg_replace('/^11,00000000X,/',(string)$id.',00000000X,',$records[1],1,$changed);
                    $assert($changed===1);
                }
                return implode("\n",$lines)."\n";
            },'UNBOUNDED_STUDENT_INSCRIPTIONS');
        });
    $runAliasFixture=static function(string $label,string $type,callable $transform,callable $check)
        use($src,$root,$invoke,$assert):void {
        $csv=$src.'/'.$type.'.csv';
        $mf=$src.'/manifest.json';
        $original=file_get_contents($csv);
        $manifestOriginal=file_get_contents($mf);
        $out=$root.'/normalized-'.$label;
        try {
            $modified=$transform($original);
            $assert(is_string($modified)&&$modified!==$original);
            file_put_contents($csv,$modified);
            $manifest=json_decode($manifestOriginal,true,512,JSON_THROW_ON_ERROR);
            $manifest['sha256'][$type]=hash_file('sha256',$csv);
            file_put_contents($mf,json_encode($manifest,JSON_THROW_ON_ERROR));
            [$code,$response]=$invoke(['--write-private='.$out]);
            $check($code,$response,$out);
        }finally{
            file_put_contents($csv,$original);
            file_put_contents($mf,$manifestOriginal);
        }
    };
    $checkLinkedInvoice=static function(int $code,array $response,string $out)
        use($assert):void {
        $assert($code===0&&($response['counts']['exact_sif_allocations']??0)===1);
        $path=$out.'/batch-000001.jsonl';
        $assert(is_file($path));
        $student=json_decode(file_get_contents($path),true,512,JSON_THROW_ON_ERROR);
        $assert($student['enrollments'][0]['sif_charge_cents']===8000);
        $assert(in_array('invoice-1',$student['enrollments'][0]['sif_invoice_uuids'],true));
    };
    $test('zero-prefix-single-sif-allocation-id-preserves-attribution',
        static function()use($runAliasFixture,$checkLinkedInvoice,$assert):void {
            $runAliasFixture('allocation-one-padded','allocations',
                static function(string $csv)use($assert):string {
                    $updated=str_replace('1,payment-1,invoice-1,80.00,INVOICE_PAYMENT',
                        '0001,payment-1,invoice-1,80.00,INVOICE_PAYMENT',$csv,$count);
                    $assert($count===1);return $updated;
                },$checkLinkedInvoice);
        });
    $test('duplicate-sif-allocation-ids-with-zero-prefix-abort-globally',
        static function()use($runAliasFixture,$assert):void {
            $runAliasFixture('allocation-global-alias-collision','allocations',
                static function(string $csv)use($assert):string {
                    // Both aliases account for a valid total of 80.00, so the
                    // conservation check alone cannot detect their shared PK.
                    $updated=str_replace('1,payment-1,invoice-1,80.00,INVOICE_PAYMENT',
                        "1,payment-1,invoice-1,40.00,INVOICE_PAYMENT\n".
                        "0001,payment-1,invoice-1,40.00,INVOICE_PAYMENT",$csv,$count);
                    $assert($count===1);return $updated;
                },static function(int $code,array $result,string $out)use($assert):void {
                    $assert($code===2 && ($result['error_code']??null)==='DUPLICATE_SIF_ALLOCATION');
                    $assert(!file_exists($out));
                });
        });
    $test('zero-prefix-source-id-does-not-lose-confirmed-sif-allocation',
        static function()use($runAliasFixture,$checkLinkedInvoice,$assert):void {
            $runAliasFixture('legacy-id-alias','inscriptions',
                static function(string $csv)use($assert):string{
                    $updated=str_replace('11,00000000X,','00011,00000000X,',$csv,$count);
                    $assert($count===1);return $updated;
                },$checkLinkedInvoice);
        });
    $test('zero-prefix-sif-origin-does-not-lose-confirmed-allocation',
        static function()use($runAliasFixture,$checkLinkedInvoice,$assert):void {
            $runAliasFixture('sif-origin-alias','relations',
                static function(string $csv)use($assert):string{
                    $updated=str_replace('invoice-1,INSCRIPCIO,11,ORIGIN,',
                        'invoice-1,INSCRIPCIO,00011,ORIGIN,',$csv,$count);
                    $assert($count===1);return $updated;
                },$checkLinkedInvoice);
        });
    $test('orphan-sif-origin-aborts-before-any-output-directory',
        static function()use($runAliasFixture,$assert):void {
            $runAliasFixture('orphan-sif-origin','relations',
                static function(string $csv)use($assert):string{
                    $updated=str_replace('invoice-1,INSCRIPCIO,11,ORIGIN,',
                        'invoice-1,INSCRIPCIO,999,ORIGIN,',$csv,$count);
                    $assert($count===1);return $updated;
                },static function(int $code,array $res,string $out)use($assert):void{
                    $assert($code===2&&($res['error_code']??null)==='ORPHAN_SOURCE_ENROLLMENT_LINK');
                    $assert(!file_exists($out));
                });
        });
    $test('orphan-lifecycle-source-aborts-before-output-directory',
        static function()use($src,$root,$invoke,$assert):void {
            $life=$src.'/lifecycle.csv';$mf=$src.'/manifest.json';
            $original=file_get_contents($mf);
            $fp=fopen($life,'x');$assert(is_resource($fp));
            try{
                fputcsv($fp,['kind','source_enrollment_id','target_enrollment_id',
                    'amount','date','evidence_sha256','evidence_ref'],',','"','');
                fputcsv($fp,['COURSE_CHANGE','999','','','2024-01-05',
                    str_repeat('a',64),'synthetic-evidence'],',','"','');
                fclose($fp);chmod($life,0600);
                $manifest=json_decode($original,true,512,JSON_THROW_ON_ERROR);
                $manifest['sha256']['lifecycle']=hash_file('sha256',$life);
                file_put_contents($mf,json_encode($manifest,JSON_THROW_ON_ERROR));
                $out=$root.'/orphan-lifecycle';
                [$code,$res]=$invoke(['--lifecycle='.$life,'--write-private='.$out]);
                $assert($code===2&&($res['error_code']??null)==='ORPHAN_SOURCE_ENROLLMENT_LINK');
                $assert(!file_exists($out));
            }finally{
                if(is_resource($fp))fclose($fp);
                file_put_contents($mf,$original);
                @unlink($life);
            }
        });
    $test('crash-between-jsonl-and-manifest-resumes-same-snapshot',
        static function()use($invoke,$root,$assert):void{
            $out=$root.'/recovery-intent';
            [$code,$first]=$invoke(['--write-private='.$out]);
            $assert($code===0&&$first['counts']['batches_written']===2);
            $data=$out.'/batch-000001.jsonl';
            $meta=$out.'/batch-000001.manifest.json';
            $intent=$out.'/.batch-000001.intent.json';
            $before=hash_file('sha256',$data);
            $assert(is_file($intent)&&is_file($meta));
            unlink($meta); // Same on-disk state as a process killed after JSONL.
            [$code,$result]=$invoke(['--write-private='.$out]);
            $assert($code===0&&$result['counts']['batches_recovered']===1
                &&$result['counts']['batches_reused']===1);
            $assert(hash_file('sha256',$data)===$before&&is_file($meta));
        });
    $test('old-unpinned-orphan-requires-explicit-review',
        static function()use($invoke,$root,$assert):void{
            $out=$root.'/legacy-orphan';
            [$code,$first]=$invoke(['--write-private='.$out]);
            $assert($code===0&&$first['counts']['batches_written']===2);
            unlink($out.'/batch-000001.manifest.json');
            unlink($out.'/.batch-000001.intent.json');
            [$code,$result]=$invoke(['--write-private='.$out]);
            $assert($code===2&&$result['error_code']==='IMMUTABLE_BATCH_CONFLICT');
            $assert(is_file($out.'/batch-000001.jsonl')
                &&!is_file($out.'/batch-000001.manifest.json'));
        });
    $test('changed-source-fingerprint-cannot-relabel-existing-snapshot',
        static function()use($invoke,$root,$src,$assert):void{
            $out=$root.'/fingerprint-conflict';
            [$code,$first]=$invoke(['--write-private='.$out]);
            $assert($code===0&&$first['counts']['batches_written']===2);
            $manifestPath=$src.'/manifest.json';
            $original=file_get_contents($manifestPath);
            try {
                $manifest=json_decode($original,true,512,JSON_THROW_ON_ERROR);
                $manifest['gestio_source_sha256']=str_repeat('c',64);
                file_put_contents($manifestPath,json_encode($manifest,JSON_THROW_ON_ERROR));
                [$code,$result]=$invoke(['--write-private='.$out]);
                $assert($code===2&&$result['error_code']==='IMMUTABLE_BATCH_CONFLICT');
            }finally{
                file_put_contents($manifestPath,$original);
            }
        });
    $test('different-hmac-key-cannot-mix-disjoint-batch-windows',
        static function()use($invoke,$root,$assert):void {
            $out=$root.'/hmac-window-boundary';
            [$firstCode,$first]=$invoke([
                '--write-private='.$out,'--start-batch=1','--max-batches=1']);
            $assert($firstCode===0 && ($first['counts']['batches_written']??0)===1);
            $firstHash=hash_file('sha256',$out.'/batch-000001.jsonl');
            [$nextCode,$next]=$invoke([
                '--write-private='.$out,'--start-batch=2','--max-batches=1'],
                str_repeat('Y',48));
            $assert($nextCode===2 && ($next['error_code']??null)==='IMMUTABLE_BATCH_CONFLICT');
            $assert(!file_exists($out.'/batch-000002.jsonl'));
            $assert(hash_file('sha256',$out.'/batch-000001.jsonl')===$firstHash);
        });
    $test('different-batch-size-cannot-mix-disjoint-batch-windows',
        static function()use($invoke,$root,$assert):void {
            $out=$root.'/batch-geometry-boundary';
            // Size two puts both students in batch 1; size one has batch 2.
            // Both use identical CSV exports and pseudonymization key.
            [$firstCode,$first]=$invoke([
                '--write-private='.$out,'--start-batch=1','--max-batches=1'],true,2);
            $assert($firstCode===0 && ($first['counts']['batches_written']??0)===1);
            $firstHash=hash_file('sha256',$out.'/batch-000001.jsonl');
            [$code,$result]=$invoke([
                '--write-private='.$out,'--start-batch=2','--max-batches=1'],true,1);
            $assert($code===2 && ($result['error_code']??null)==='IMMUTABLE_BATCH_CONFLICT');
            $assert(!file_exists($out.'/batch-000002.jsonl'));
            $assert(hash_file('sha256',$out.'/batch-000001.jsonl')===$firstHash);
        });
    $test('different-source-manifest-cannot-mix-disjoint-batch-windows',
        static function()use($invoke,$root,$src,$assert):void {
            $out=$root.'/source-window-boundary';
            [$firstCode,$first]=$invoke([
                '--write-private='.$out,'--start-batch=1','--max-batches=1']);
            $assert($firstCode===0 && ($first['counts']['batches_written']??0)===1);
            $manifestPath=$src.'/manifest.json';
            $original=file_get_contents($manifestPath);
            try {
                $changed=json_decode($original,true,512,JSON_THROW_ON_ERROR);
                $changed['sif_source_sha256']=str_repeat('c',64);
                file_put_contents($manifestPath,json_encode($changed,JSON_THROW_ON_ERROR));
                [$code,$result]=$invoke([
                    '--write-private='.$out,'--start-batch=2','--max-batches=1']);
                $assert($code===2 && ($result['error_code']??null)==='IMMUTABLE_BATCH_CONFLICT');
                $assert(!file_exists($out.'/batch-000002.manifest.json'));
            } finally {
                file_put_contents($manifestPath,$original);
            }
        });
    $test('student-reconstruction-review-marker-has-valid-jsonl-schema',
        static function()use($invoke,$root,$src,$assert):void{
            $csv=$src.'/inscriptions.csv';
            $manifestPath=$src.'/manifest.json';
            $original=file_get_contents($csv);
            $originalManifest=file_get_contents($manifestPath);
            try {
                $modified=str_replace(',EDU01,',',EDU/01,',$original,$changed);
                $assert($changed===1);
                file_put_contents($csv,$modified);
                $manifest=json_decode($originalManifest,true,512,JSON_THROW_ON_ERROR);
                $manifest['sha256']['inscriptions']=hash_file('sha256',$csv);
                file_put_contents($manifestPath,json_encode($manifest,JSON_THROW_ON_ERROR));
                $out=$root.'/review-marker';
                [$code,$result]=$invoke(['--write-private='.$out]);
                $assert($code===0&&($result['counts']['student_reconstruction_errors']??0)===1);
                $path=$out.'/batch-000001.jsonl';
                $assert(is_file($path)&&is_file($out.'/batch-000001.manifest.json'));
                $marker=json_decode(file_get_contents($path),true,512,JSON_THROW_ON_ERROR);
                $assert(($marker['error_code']??null)==='STUDENT_RECONSTRUCTION_REVIEW_REQUIRED');
                $assert(($marker['ready_for_import']??null)===false);
                $assert(($marker['record_count']??0)===1);
                $assert(!str_contains(file_get_contents($path),'00000000X'));
                $assert(($result['counts']['batches_written']??0)===2);
            }finally{
                file_put_contents($csv,$original);
                file_put_contents($manifestPath,$originalManifest);
            }
        });
}finally{
    $clear=static function(string $p)use(&$clear):void{
        if(is_dir($p)){
            foreach(scandir($p)?:[] as $entry)if($entry!=='.'&&$entry!=='..')$clear($p.'/'.$entry);
            rmdir($p);
        }elseif(file_exists($p))unlink($p);
    };
    $clear($root);
    // Tests never write application tables or use a DB. Cleanup only own temp data.
}
echo json_encode(['suite'=>'UC011_STUDENT_ECONOMIC_BATCH','passed'=>$passed,'failed'=>$failed,
    'mysql'=>'NOT_EXECUTED','real_data'=>'NOT_EXECUTED'],JSON_THROW_ON_ERROR),"\n";
exit($failed===0&&$passed>0?0:1);
