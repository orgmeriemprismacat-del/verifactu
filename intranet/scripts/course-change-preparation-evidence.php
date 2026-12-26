<?php
declare(strict_types=1);

// Private CLI intake. STDIN contains an externally signed envelope, not a
// commercial approval generated from an operator form. No private key here.
if (PHP_SAPI!=='cli'||getenv('SIF_ENV')!=='development') {http_response_code(404);exit(1);}
require_once dirname(__DIR__).'/app/IntranetCourseChangePreparationEvidence.php';
try {
    if ($argc===2&&$argv[1]==='publish') {
        $raw=stream_get_contents(STDIN,134001);
        if (!is_string($raw)||strlen($raw)>134000) throw new DomainException('Invalid intake');
        $packet=json_decode($raw,true,16,JSON_THROW_ON_ERROR);
        $r=$packet['request']??null;$signed=$packet['record']??null;
        if (!is_array($packet)||count($packet)!==2||!is_array($r)||count($r)!==5||!is_array($signed)
            ||!is_int($r['source_id']??null)||$r['source_id']<=0
            ||!is_int($r['source_idpag']??null)||$r['source_idpag']<=0
            ||!is_string($r['actor']??null)||trim($r['actor'])===''||strlen($r['actor'])>120
            ||!is_string($r['operation_key']??null)||!is_string($r['input_hash']??null)
            ||preg_match('/^[a-f0-9]{64}$/D',$r['input_hash'])!==1) throw new DomainException('Invalid scope');
        $digest=IntranetCourseChangePreparationEvidence::publish($r,$signed);
        fwrite(STDOUT,"PUBLISHED ".$digest.PHP_EOL);
    } elseif ($argc===5&&in_array($argv[1],['notice-context','unpaid-context','generate-unpaid'],true)) {
        require_once dirname(__DIR__).'/app/IntranetCourseChangePreparationWorker.php';
        if (!preg_match('/^[1-9][0-9]{0,9}$/D',$argv[2])
            ||!IntranetCourseChangePreparationWorker::identity((int)$argv[2],$argv[3],$argv[4]))
            throw new DomainException('Invalid scope');
        if ($argv[1]==='generate-unpaid') {
            $digest=IntranetCourseChangePreparationWorker::generate(IntranetCourseChangePreparationWorker::producer(),
                (int)$argv[2],$argv[3],$argv[4]);
            fwrite(STDOUT,"PUBLISHED ".$digest.PHP_EOL);
        } else {
            $data=IntranetCourseChangePreparationWorker::capture((int)$argv[2],$argv[3],$argv[4],$argv[1]==='unpaid-context');
            fwrite(STDOUT,json_encode($data,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES).PHP_EOL);
        }
    } elseif (in_array($argc,[3,4],true)&&$argv[1]==='generate-unpaid-pending') {
        require_once dirname(__DIR__).'/app/IntranetCourseChangePreparationWorker.php';
        if (!preg_match('/^[1-9][0-9]{0,2}$/D',$argv[2])||(int)$argv[2]>100
            ||($argc===4&&!preg_match('/^(0|[1-9][0-9]{0,9})$/D',$argv[3]))
            ||(int)($argv[3]??0)>2147483647) throw new DomainException('Invalid page');
        $produce=IntranetCourseChangePreparationWorker::producer();
        $page=IntranetCourseChangePreparationWorker::pending((int)($argv[3]??0),(int)$argv[2]);
        $published=0;$review=0;
        foreach ($page['work'] as $work) {
            try {
                IntranetCourseChangePreparationWorker::generate($produce,$work['id'],$work['key'],$work['actor']);
                ++$published;
            } catch (Throwable $e) {++$review;}
        }
        fwrite(STDOUT,json_encode(['selected'=>count($page['work']),'published'=>$published,'review'=>$review,
            'next_after'=>$page['next_after'],'full_page'=>$page['full_page']],JSON_THROW_ON_ERROR).PHP_EOL);
        if ($review>0) exit(2);
    } elseif ($argc===3&&$argv[1]==='withdraw') {
        IntranetCourseChangePreparationEvidence::withdraw($argv[2]);
        fwrite(STDOUT,"WITHDRAWN".PHP_EOL);
    } else throw new DomainException('Invalid command');
} catch (Throwable $e) {fwrite(STDERR,"REVIEW: publication refused".PHP_EOL);exit(1);}
