<?php
declare(strict_types=1);

// Private server composition only. No fallback to a permissive provider.
$path=dirname(__DIR__).'/private/course-terms-providers.php';
if (getenv('SIF_ENV')!=='development' || getenv('SIF_COURSE_TERMS_DEV')!=='1' || !is_file($path)) {
    throw new LogicException('Course terms unavailable');
}
$providers=require $path;
if (!is_array($providers) || !($providers['funds']??null) instanceof Closure
    || !($providers['pay']??null) instanceof Closure) throw new LogicException('Missing evidence');
if (array_key_exists('protection',$providers)||array_key_exists('ownership',$providers)
    || array_key_exists('ownership_receipt',$providers)||array_key_exists('ownership_receipt_approval',$providers)
    || array_key_exists('destination_consent',$providers)) {
    $providers['funds']=\Prisma\Sif\Service\CourseTermsFundEvidence::decorate($providers);
}
$providers['write_roles']=array_values(array_filter(array_map('trim',
    explode(',',(string)getenv('SIF_COURSE_TERMS_WRITE_ROLES')))));
return $providers;
