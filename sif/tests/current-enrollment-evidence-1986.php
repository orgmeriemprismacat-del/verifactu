<?php
declare(strict_types=1);

// Standalone only. The executor double records entry, without making a decision.
namespace Prisma\Sif\Service {
    final class EnrollmentCancellationExecutionService
    {
        public int $calls = 0;
        public function applyTransitional(...$args): array
        {
            return [++$this->calls];
        }
    }
}

namespace {
    use Prisma\Sif\Service\EnrollmentCancellationExecutionService;
    use Prisma\Sif\Service\TransitionalEnrollmentSignedEvidence as Evidence;

    if (!in_array(PHP_SAPI, ['cli','wasm'], true)) { exit(1); }
    $tmp = sys_get_temp_dir().'/current-'.bin2hex(random_bytes(12));
    $dir = $tmp.'/private/cancellation-evidence';
    $path = $dir.'/'.hash('sha256','test');
    $src = '/src/Service/TransitionalEnrollmentSignedEvidence.php';
    $test = '/tests/signed-enrollment-1986.php';
    try {
        foreach ([$dir,$tmp.'/src/Service',$tmp.'/tests'] as $folder) {
            if (!mkdir($folder,0700,true)) throw new RuntimeException('Fixture unavailable');
        }
        // Exercise the fixed private path without touching the actual private tree.
        foreach ([$src,$test] as $file) {
            if (!copy(dirname(__DIR__).$file,$tmp.$file)) throw new RuntimeException('Fixture unavailable');
        }
        require $tmp.$test;
        putenv('SIF_CANCELLATION_2008_PAID=1');
        $executor = new EnrollmentCancellationExecutionService();
        $args = [$executor,'test','qa','QA',new PDO('sqlite::memory:'),5,static fn()=>[]];
        $cached = Evidence::forCancellation(...$q1986,...$o1986);
        $read = fn()=>Evidence::applyCurrentCancellation(...$args);
        $retry = fn()=>$cached->applyCancellation(...$args);
        $reject = static function (Closure $call): void {
            try { $call(); } catch (DomainException) { return; }
            throw new RuntimeException('Inactive evidence accepted');
        };
        $publish = static function (array $q,array $o) use ($path): void {
            file_put_contents($path.'.json',json_encode(['quote'=>$q[0],'quote_signature'=>$q[1],
                'owners'=>$o[0],'owners_signature'=>$o[1]], JSON_THROW_ON_ERROR));
        };
        $publish($q1986,$o1986);
        $reject($read);
        touch($path.'.lock');
        if ($read() !== [1] || $retry() !== [2]) throw new RuntimeException('Current evidence refused');
        unlink($path.'.json');
        $reject($retry);
        file_put_contents($path.'.json','{');
        $reject($read);
        $publish([$q1986[0].' ',$q1986[1]],$o1986);
        $reject($read);
        $publish(sign1986('OBLIGATION',$commercial1986,$context1986,['approved'=>true,'evidence_ref'=>'new']),$o1986);
        $reject($retry);
        if ($read() !== [3]) throw new RuntimeException('Replacement not read');
        putenv('SIF_CANCELLATION_2008_PAID=0');
        $reject($read);
        if ($executor->calls !== 3) throw new RuntimeException('Unexpected execution');
        echo "OK current pair, withdrawal, replacement, retry and paid gate\n";
    } finally {
        foreach ([$path.'.json',$path.'.lock',$tmp.$src,$tmp.$test] as $file) {
            if (is_file($file)) unlink($file);
        }
        foreach ([$dir,$tmp.'/private',$tmp.'/src/Service',$tmp.'/src',$tmp.'/tests',$tmp] as $folder) {
            if (is_dir($folder)) rmdir($folder);
        }
    }
}
