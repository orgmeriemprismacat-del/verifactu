<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') exit(2);
require_once dirname(__DIR__).'/app/IntranetCourseChangeMoodle.php';
use IntranetCourseChangeMoodle as Moodle;
$m=['membership'=>42,'assignment'=>8,'student'=>3,'course'=>7,'enrol'=>'manual','shortname'=>'student','component'=>'','deleted'=>0];
$wire=array_map('strval',$m);
if (!Moodle::sameMembership($m,$wire)||!Moodle::sameMembership($wire,$m)) throw new RuntimeException('Same native identities not recognized');
foreach (['membership'=>'042','assignment'=>'9','student'=>'4','course'=>'8','enrol'=>'self','shortname'=>'teacher','component'=>'enrol_manual','deleted'=>true] as $field=>$bad)
    if (Moodle::sameMembership($m,array_replace($wire,[$field=>$bad]))) throw new RuntimeException('Changed Moodle identity accepted');
if (Moodle::sameMembership($m,$wire+['unexpected'=>1])) throw new RuntimeException('Unknown fields accepted');
echo "MOODLE_MEMBERSHIP: exact IDs independent of driver representation and strict role/method PASS\n";
