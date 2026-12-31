<?php
declare(strict_types=1);

use Prisma\Sif\Service\TransitionalCourseChangeNativeAdapters as Native;
use Prisma\Sif\Service\TransitionalCourseChangePreparationPacket as Preparation;
use Prisma\Sif\Service\TransitionalCourseChangeEventBinding as Binding;

// Private, co-located PAY -> INTRA transport for the existing signed intake.
// No key generation, subprocess, HTTP endpoint or independent authority bypass.
// A split deployment still requires its owner's authenticated transport.
if (PHP_SAPI!=='cli'||getenv('SIF_ENV')!=='development') {
    throw new LogicException('Private DEV preparation publication required');
}
return static function(array $intake):string {
    $request=$intake['request']??null;$record=$intake['record']??null;
    $pem=getenv('SIF_DEV_COURSE_CHANGE_PREPARATION_PUBLIC_KEY');
    if (count($intake)!==2||!is_array($request)||!is_array($record)||!is_string($pem))
        throw new DomainException('REVIEW: invalid preparation publication');
    $approval=Preparation::verify($request,$record,$pem,time());
    $expected=Binding::digest($approval);
    // The existing INTRA verifier requires its own configured public key and
    // writes to its own private, canonical 0700 evidence store. The PAY key
    // cannot replace that verification and no credentials are copied.
    Native::load('PREPARATION_PUBLISHER');
    $ack=\IntranetCourseChangePreparationEvidence::publishIntake($intake);
    if (!hash_equals($expected,$ack))
        throw new DomainException('REVIEW: INTRA publication not acknowledged');
    return $ack;
};
