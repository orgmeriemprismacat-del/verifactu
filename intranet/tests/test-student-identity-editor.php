<?php
declare(strict_types=1);
// Prepared, not executed. Synthetic values; no DB, HTTP, or PAY.
require dirname(__DIR__) . '/app/IntranetStudentIdentityEditor.php';
function expectIdentity(bool $ok): void {
    if (!$ok) throw new RuntimeException('Identity preview assertion failed');
}
function expectIdentityError(callable $fn, int $code): void {
    try { $fn(); } catch (RuntimeException $error) {
        expectIdentity($error->getCode() === $code);
        return;
    }
    throw new RuntimeException('Expected validation failure');
}
$class = IntranetStudentIdentityEditor::class;
expectIdentity($class::document('12345678-z','DNI','ES',10)==='12345678Z');
expectIdentity($class::document('x1234567l','NIE','ES',10)==='X1234567L');
expectIdentityError(fn()=>$class::document('12345678A','DNI','ES',10),422);
expectIdentityError(fn()=>$class::document('12345678Z','DNI','FR',10),422);
expectIdentity($class::document('ab/123','PASSAPORT','FR',10)==='AB/123');
expectIdentityError(fn()=>$class::document('AB/123','PASSAPORT','FR',5),422);
expectIdentityError(fn()=>$class::document('AB/123',null,null,30),422);
expectIdentity($class::email(' Alice@example.test ',80)==='Alice@example.test');
expectIdentityError(fn()=>$class::email('not an email',80),422);
expectIdentityError(fn()=>$class::email('a@example.test',5),422);
$row=['DNI'=>'12345678Z','CORREU'=>'old@example.test','TIPUS_DOCUMENT'=>'DNI','PAIS_EMISSOR_DOCUMENT'=>'ES'];
$expected=['dni'=>'12345678Z','correu'=>'old@example.test'];
$caps=['DNI'=>10,'CORREU'=>80];
expectIdentity($class::validate($row,$expected,['dni'=>'12345678Z','correu'=>'new@example.test'],$caps)['correu']==='new@example.test');
expectIdentityError(fn()=>$class::validate($row,['dni'=>'12345678Z','correu'=>'stale@example.test'],$expected,$caps),409);
expectIdentityError(fn()=>$class::validate($row,$expected,$expected,$caps),422);
expectIdentityError(fn()=>$class::validate($row,$expected,['dni'=>'12345678Z','correu'=>null],$caps),422);
expectIdentityError(fn()=>$class::validate($row,$expected,['dni'=>'12345678Z','correu'=>'new@example.test','payer'=>'unexpected'],$caps),422);
expectIdentity(str_contains($class::snapshotSql('general'),'newer.ID IS NULL'));
expectIdentity(!str_contains($class::snapshotSql('enrollment'),'newer.ID'));
expectIdentityError(fn()=>$class::snapshotSql('all'),422);
echo "18 pure assertions passed\n";
