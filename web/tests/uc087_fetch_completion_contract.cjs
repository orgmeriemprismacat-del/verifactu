'use strict';
const {sourcePath} = require('./support/source-tree.cjs');
// PHP source contract and a labeled model of the mysqli true/null/false API.
// No PHP execution or live driver/database is represented by the model.
module.exports = function runFetchCompletionContract(read) {
  let checks = 0;
  const check = (ok,label) => { if (!ok) throw new Error(label); checks++; };
  const files = [
    ['collision','web/inc/Uc107MysqliEnrollmentMutexStore.php',
      'private function hasMatchingTypedEnrollment(', 'public static function assertDocumentCompatible(',
      'UC087_COLLISION_LOOKUP_RESULT_FAILED'],
    ['schema','web/inc/Uc087EnrollmentSchemaGuard.php',
      'public static function assertReady(', 'public static function assertColumns(',
      'UC087_WEB_SCHEMA_PREFLIGHT_UNAVAILABLE'],
  ];
  function inspect(source,start,end,message) {
    const first = source.indexOf(start), last = source.indexOf(end, first + start.length);
    if (first < 0 || last < 0) throw new Error('Missing inspected PHP method');
    const body = source.slice(first,last).replace(/\/\*[\s\S]*?\*\//g,'').replace(/\/\/[^\n]*/g,'');
    const loop = body.match(/while\s*\(\(\$(\w+)\s*=\s*\$stmt->fetch\(\)\)\s*===\s*true\)/);
    if (!loop) throw new Error('Only a fetched row may enter the loop');
    const variable = loop[1];
    if (!body.includes('if ($'+variable+' !== null || $stmt->errno !== 0) {')
        || !body.includes("throw new RuntimeException('"+message+"');")
        || !/finally\s*\{\s*\$stmt->close\(\);/.test(body)) {
      throw new Error('A successful complete EOF and statement cleanup are required');
    }
    return body;
  }
  for (const [label,file,start,end,message] of files) {
    const source = read(file), body = inspect(source,start,end,message);
    check(body.includes('$stmt->bind_result('),label+' binds its read result');
    check(!/\b(?:INSERT|UPDATE|DELETE|ALTER|CREATE|DROP)\s+(?:INTO|TABLE)\b/.test(body),label+' introduces no write');
    const complete = body.indexOf('if ($fetched !== null || $stmt->errno !== 0) {');
    const acceptance = body.indexOf(label==='collision'?'return $found;':'self::assertColumns($columns);');
    check(complete >= 0 && acceptance > complete,label+' validates terminal status before acceptance');
    for (const mutation of [
      source.replace('($fetched = $stmt->fetch()) === true','$stmt->fetch()'),
      source.replace('$fetched !== null || $stmt->errno !== 0','$stmt->errno !== 0'),
      source.replace('$fetched !== null || $stmt->errno !== 0','$fetched === null || $stmt->errno !== 0'),
      source.replace('$fetched !== null || $stmt->errno !== 0','$fetched !== null'),
    ]) {
      let rejected=false; try { inspect(mutation,start,end,message); } catch (_) { rejected=true; }
      check(rejected,label+' rejects loss of strict row/EOF/error handling');
    }
  }
  // Model only: the actual production implementation is PHP and remains unrun.
  const completion = (steps,errno,strict) => {
    let rows=0,terminal=null;
    for (const value of steps) {
      if (strict ? value===true : Boolean(value)) rows++;
      else { terminal=value; break; }
    }
    if (errno!==0 || (strict && terminal!==null)) return {error:true,rows};
    return {error:false,rows};
  };
  const models=[];
  for (const [name,steps,errno,expectedError] of [
    ['empty clean EOF',[null],0,false],
    ['complete one row',[true,null],0,false],
    ['complete metadata',[true,true,true,null],0,false],
    ['false before first row',[false],0,true],
    ['false after one row',[true,false],0,true],
    ['false after all metadata',[true,true,true,false],0,true],
    ['driver error at EOF',[true,null],1064,true],
  ]) {
    const before=completion(steps,errno,false),after=completion(steps,errno,true);
    check(after.error===expectedError,name+' modeled terminal contract');
    if(name.startsWith('false'))check(!before.error && after.error,name+' reproduces the old acceptance');
    models.push({name,before,after});
  }
  check(read('web/inc/Uc087EnrollmentSchemaGuard.php').includes('TABLE_SCHEMA=DATABASE()'),
    'schema still inspects the selected WEB database');
  check(read('web/inc/Uc107MysqliEnrollmentMutexStore.php').includes('LIMIT 2 FOR UPDATE'),
    'academic lookup retains the same locking read');
  return {checks,passed:true,execution:'PHP source contract plus modeled fetch API; no PHP/driver execution',models};
};
if (typeof require !== 'undefined' && require.main === module) {
  const fs=require('node:fs'),path=require('node:path');
  const root=path.resolve(__dirname,'..','..');
  console.log(JSON.stringify(module.exports(file=>fs.readFileSync(sourcePath(path.join(root,file)),'utf8'))));
}
