<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {http_response_code(404); exit(2);}
require_once dirname(__DIR__).'/app/IntranetStudentProvince.php';
$checks=0;
$check=static function(bool $ok) use (&$checks):void {if (!$ok) throw new RuntimeException('Province contract'); ++$checks;};
$check(IntranetStudentProvince::eligible('ES','08912','Badalona'));
$check(IntranetStudentProvince::eligible(null,'08912','Badalona'));
$check(!IntranetStudentProvince::eligible('FR','08912','Badalona'));
$check(!IntranetStudentProvince::eligible('ES','8912','Badalona'));
$check(!IntranetStudentProvince::eligible('ES','08912',' '));
$check(IntranetStudentProvince::label(['Barcelona'])==='Barcelona (catàleg WEB)');
$check(IntranetStudentProvince::label([])==='No acreditada');
$check(IntranetStudentProvince::label(['Barcelona','Girona'])==='No acreditada');
$check(str_contains(IntranetStudentProvince::SQL,'JOIN provincies p ON p.id=a.id_provincia'));
$check(str_contains(IntranetStudentProvince::SQL,'a.codi_postal=? AND a.poblacio=?'));
$check(str_contains(IntranetStudentProvince::SQL,'b.CP=? AND b.POBLE=?'));
$check(str_contains(IntranetStudentProvince::POSTAL_SQL,'a.codi_postal=?'));
$check(str_contains(IntranetStudentProvince::POSTAL_SQL,'b.CP=? AND b.POBLE=?'));
$check(str_contains(IntranetStudentProvince::POSTAL_SQL,'SELECT DISTINCT p.provincia'));
echo "STUDENT_PROVINCE: $checks PASS (no database)\n";
