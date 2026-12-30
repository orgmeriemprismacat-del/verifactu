'use strict';
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const read=name=>fs.readFileSync(path.join(__dirname,'../app',name),'utf8');
const scope=read('IntranetCourseChangeWebScope.php');
// Every exact native SQL mutation, including the notification CAS, is
// preflighted and guarded. No SQL originates from request/browser content.
const listed=[...scope.matchAll(/=> <<<'SQL'\n([\s\S]*?)\nSQL,/g)].map(x=>x[1]).sort();
const actual=[];
for(const [file,fn] of [['IntranetEqualPriceCourseChange.php','change'],['IntranetPaidCourseChangePreparation.php','write']]){
    const source=read(file);
    for(const m of source.matchAll(new RegExp(`self::${fn}\\(\\$db,\\s*"((?:INSERT INTO|UPDATE) [^"]+)"`,'g')))actual.push(m[1]);
    assert.match(source,/IntranetCourseChangeWebScope::mutation\(\$sql\);\s*if\s*\(\$db->execute_query\(\$sql,\s*\$args\)/);
}
const command=read('IntranetCourseChangeCommand.php');
const request=command.match(/execute_query\(IntranetCourseChangeWebScope::mutation\('INSERT INTO '\.self::TABLE\.'([\s\S]*?)'\),\[/);
assert(request);actual.push('INSERT INTO intra_course_change_request_2007'+request[1]);
for(const file of ['IntranetCourseChangeUnpaidCompletion.php','IntranetCourseChangeNotice.php']){
    const source=read(file);
    for(const m of source.matchAll(/prepare\(IntranetCourseChangeWebScope::mutation\((['"])((?:INSERT INTO|UPDATE) [\s\S]*?)\1\)\)/g))actual.push(m[2]);
    assert.doesNotMatch(source,/prepare\(['"](?:INSERT INTO|UPDATE)/);
}
assert.deepEqual(actual.sort(),listed);assert.equal(listed.length,15);assert.equal(new Set(listed).size,15);
assert.match(scope,/in_array\(\$sql,self::SQL,true\)/);
assert.match(scope,/getenv\('SIF_ENV'\)!=='development'/);
assert.match(scope,/CURRENT_USER\(\)/);assert.match(scope,/@@session.transaction_read_only/);
assert.match(scope,/execute_query\('EXPLAIN '\.\$sql,self::args\(\$sql\)\)/);
assert.match(scope,/prepare\('EXPLAIN '\.\$sql\)/);
assert.doesNotMatch(scope,/execute_query\(\$sql|prepare\(\$sql\)|->commit\(|->begin_transaction\(/);
const writer=read('TransitionalDedicatedWebWriter.php');
assert.match(writer,/if\(\$profile==='COURSE_CHANGE_INTRA'\)\{\s*\$configured=self::courseChangeIntraBase\(\);\s*if\(\$base!==\$configured\)self::deny\(\);\s*return \$configured;/);
assert.match(writer,/self::assertNoOtherCredentials\(\$base\['user'\],\$base\['password'\],'COURSE_CHANGE_INTRA',true\)/);
assert.match(writer,/if\(\$reuseWeb&&in_array\(\$prefix,\['WEB_DB','SIF_LEGACY_DB'\],true\)\)continue/);
assert.match(writer,/self::assertNoOtherCredentials\(\$user,\$password,\$profile,false\)/);
assert.match(writer,/SHOW GRANTS FOR CURRENT_USER\(\)/);
assert.match(writer,/self::qualify\(\$profile\)/);
assert.match(read('LegacyConnexioWeb.php'),/if \(\$profile !== 'COURSE_CHANGE_INTRA'\)\s*TransitionalLegacyWriterGuard::assertWebConfig/);
assert.match(read('IntranetCourseChangeUnpaidNoticeRuntime.php'),/assertIndependent\(\$legacy->nomUsuari,\$legacy->password,'COURSE_CHANGE_INTRA'\)/);
assert.match(command,/getenv\('INTRA_LEGACY_WEB_DB_USER'\)/);
assert.doesNotMatch(command,/getenv\('SIF_TRANSITIONAL_COURSE_CHANGE_INTRA_DEV_(USER|PASSWORD)'\)/);
const owner=read('IntranetCourseChangeNoticeOwner.php'), completion=read('IntranetCourseChangeUnpaidCompletion.php');
assert.match(scope,/foreach\(self::ownerStatements\(false\) as \$probe=>\$sql\)/);
assert.match(scope,/\},\$user,\$intra\?'intra_dev':'web_dev'\);/);
assert.match(scope,/foreach\(self::ownerStatements\(\$intra\) as \$probe=>\$sql\)/);
assert.deepEqual([...scope.matchAll(/'NOTICE_[12]'=> <<<'SQL'/g)].map(m=>m[0].slice(1,9)).sort(),['NOTICE_1','NOTICE_2']);
assert.match(owner,/getenv\('SIF_LEGACY_INTRANET_DB_USER'\)/);
assert.match(owner,/getenv\('SIF_LEGACY_INTRANET_DB_PASSWORD'\)/);
assert.match(owner,/getenv\('SIF_LEGACY_INTRANET_DB_DSN'\)/);
assert.match(owner,/IntranetCourseChangeWebScope::assertNoticePdo\(\$db,\$user\)/);
assert.match(owner,/dbname=intra_dev;charset=utf8mb4/);
assert.doesNotMatch(command,/FROM intra_dev\.intra_course_change_notice_2007/);
assert.match(command,/IntranetCourseChangeNoticeOwner::preflight\(\$db\)/);
assert.match(owner,/try\{self::assertWebCutover\(\$web\);\}[\s\S]*?try\{\$notice=self::open\(\);/);
assert.match(owner,/self::checkWebCutoverResult\(\$row\)/);
assert.match(owner,/if\(\$engines\[0\]!=='InnoDB'\)/);
assert.match(owner,/EXPLAIN '\.self::LOCK_SQL/);
assert.match(owner,/if\(!self::canUseLockReadFallback\(IntranetCourseChangeWebScope::mysqlErrno\(\$e\)\)\)/);
assert.match(owner,/\$db->beginTransaction\(\)[\s\S]*?\$db->prepare\(self::LOCK_SQL\)[\s\S]*?\$db->rollBack\(\)/);
assert.doesNotMatch(owner,/->commit\(|(?:INSERT INTO|UPDATE) intra_dev\.intra_course_change_notice_2007/);
assert.match(command,/\['availability_issues'=>\$issues\]/);
assert.match(command,/IntranetCourseChangeUnpaidCompletion::finish\(\$db,\$notice,\$request,/);
assert.match(completion,/IntranetCourseChangeNotice::deliver\(\$notice,\$event,/);
assert.match(completion,/\$notice->beginTransaction\(\)[\s\S]*?IntranetCourseChangeNoticeOwner::receipt\(\$notice,\$event,true\)[\s\S]*?\$db->commit\(\)[\s\S]*?\$notice->rollBack\(\)/);
assert.doesNotMatch(completion,/\$notice->commit\(\)|FROM intra_dev\.intra_course_change_notice_2007/);
console.log('PASS UC071 13 WEB + 2 INTRA native DML, existing owner separation and committed receipt locking (source-only; no MySQL or PHP)');
