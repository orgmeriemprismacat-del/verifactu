'use strict';
const {sourcePath} = require('./support/source-tree.cjs');
// Source inspection plus an explicit replay cursor model. Neither runs PHP,
// mysqli, SQL, HTTP, SMTP or enrollment effects. Native fixtures stay deferred.
module.exports = function productReplayCompletion(read) {
  let checks=0;
  const check=(ok,label)=>{if(!ok)throw new Error('UC087 product replay: '+label);checks++;};
  const packFile='web/ajax/enviarInscripcioPack.php',groupFile='web/DescompteGrup.php';
  const pack=read(packFile),group=read(groupFile);
  function inspectPack(text) {
    const start=text.indexOf("$existingPattern = '%RID|' . $requestId . '%';");
    const end=text.indexOf('if ($existingId !== null) {',start);
    const body=text.slice(start,end);
    if(start<0||end<=start
      || !body.includes('$uc087PackReplayPending = true;')
      || !body.includes('!$stmtExisting->bind_param("s", $existingPattern)')
      || !body.includes('!$stmtExisting->execute() || !$stmtExisting->store_result()')
      || !body.includes('if (!$stmtExisting->bind_result(')
      || !body.includes('$existingRowsExpected = $stmtExisting->num_rows;')
      || !body.includes('while (($existingFetched = $stmtExisting->fetch()) === true)')
      || !body.includes('$existingFetched !== null || $stmtExisting->errno !== 0')
      || !body.includes('$existingRowsSeen !== $existingRowsExpected')
      || body.indexOf('$uc087PackReplayPending = false;')<body.indexOf('$existingFetched !== null')) {
      throw new Error('PACK accepts only a fully bound and completed replay cursor');
    }
    const failed=text.match(/else if \(\$uc087PackReplayPending\) \{([\s\S]*?)\n\t\}\n\telse if/);
    const catchBody=failed?failed[1].replace(/^\s*\/\/.*$/gm,''):'';
    if(!catchBody.includes('http_response_code(503);')
      || !catchBody.includes('$connexio->releaseNamedLock($packRequestLockName);')
      || !catchBody.includes('$packRequestLockReserved = false;')
      || !catchBody.includes('$connexio->desconectarBD();')
      || /missatgeError\s*\(|new\s+Mail|sendMessage\s*\(|reserveIdPag\s*\(|getMessage\s*\(/.test(catchBody)) {
      throw new Error('PACK replay read errors stop without legacy SMTP or new effects');
    }
    return body;
  }
  function inspectGroup(text) {
    const start=text.indexOf('private function groupEnrollmentCommittedToken(');
    const end=text.indexOf('private function groupEnrollmentNotificationStatus(',start);
    const body=text.slice(start,end);
    if(start<0||end<=start
      || !body.includes('WHERE REQUEST_KEY = ? LIMIT 2')
      || !body.includes("!$stmt->bind_param('s', $requestKey) || !$stmt->execute() || !$stmt->store_result()")
      || !body.includes('if (!$stmt->bind_result(')
      || !body.includes('$fetched === null && $stmt->num_rows === 0 && $stmt->errno === 0')
      || !body.includes('$fetched !== true || $stmt->num_rows !== 1 || $stmt->errno !== 0')
      || !body.includes("!is_string($previousHash) || !is_string($previousToken) || $previousToken === ''")
      || !body.includes('hash_equals($previousHash, (string) $payloadHash)')
      || !body.includes('$stmt->fetch() !== null || $stmt->errno !== 0')
      || !body.includes('return $completedToken;')
      || body.indexOf('return $completedToken;')<body.indexOf('$stmt->fetch() !== null')
      || !/finally\s*\{\s*\$stmt->close\(\);/.test(body)) {
      throw new Error('GRUP absence requires proven EOF; a unique token requires full completion');
    }
    return body;
  }
  const packRead=inspectPack(pack),groupRead=inspectGroup(group);checks+=2;
  check(pack.indexOf('$uc087PackReplayPending = false;')<pack.indexOf("$requestHash = uc015PackRequestHash($request);"),
    'PACK pending state starts inactive before entry');
  check(pack.indexOf('$connexio->reserveNamedLock($packRequestLockName);')<pack.indexOf('$uc087PackReplayPending = true;'),
    'PACK replay retains original same-connection request lock');
  for(const [name,source,proof] of [['PACK',pack,'$uc087PackReplayPending = false;',],['GRUP',group,'$completedGroupToken = $this->groupEnrollmentCommittedToken(']]) {
    const first=name==='PACK'?source.indexOf(proof,source.indexOf('$existingPattern =')):source.indexOf(proof);
    for(const effect of ['$connexio->reserveIdPag();','new MailSMTPComvive(','->startReceipts(']) {
      check(source.indexOf(effect)>first,name+' reads original product replay before '+effect);
    }
  }
  check(groupRead.includes('return null;')&&groupRead.indexOf('return null;')>groupRead.indexOf('$fetched === null'),
    'GRUP missing replay is returned only from explicit empty EOF branch');
  check(packRead.includes("$existingId = (int) $existingRowId;")
    && pack.includes('hash_equals($existingHash, $requestHash)')
    && pack.includes('echo uc015PackConfirmationHash($existingId, $keyEncr);'),
    'original PACK RH1 and token producer preserved');
  check(groupRead.includes('$completedToken = $previousToken;')
    && !groupRead.includes('trim($previousToken)')&&!groupRead.includes('strtolower($previousToken)'),
    'stored GRUP token bytes remain opaque and unchanged');

  let mutations=0;
  for(const [file,old,replacement]of [
    [packFile,'($existingFetched = $stmtExisting->fetch()) === true','$stmtExisting->fetch()'],
    [packFile,'$existingFetched !== null || $stmtExisting->errno !== 0','$stmtExisting->errno !== 0'],
    [packFile,'$existingRowsSeen !== $existingRowsExpected','false'],
    [packFile,'|| !$stmtExisting->store_result()',''],
    [packFile,'$uc087PackReplayPending = true;','$uc087PackReplayPending = false;'],
    [groupFile,'$fetched === null && $stmt->num_rows === 0 && $stmt->errno === 0','!$fetched'],
    [groupFile,'$fetched !== true || $stmt->num_rows !== 1 || $stmt->errno !== 0','$stmt->num_rows !== 1'],
    [groupFile,'!is_string($previousToken) || $previousToken === \'\'','false'],
    [groupFile,'$stmt->fetch() !== null || $stmt->errno !== 0','false'],
  ]) {
    const original=file===packFile?pack:group,changed=original.replace(old,replacement);
    if(changed===original)throw new Error('Mutation target absent: '+old);
    let rejected=false;try{(file===packFile?inspectPack:inspectGroup)(changed);}catch{rejected=true;}
    check(rejected,'source gate rejects loss of replay proof: '+old);mutations++;
  }
  // Explicit model of the cursor contract, not production PHP execution.
  function cursor(steps,expected,errno,strict) {
    const rows=[];let terminal=null;
    for(const step of steps) {
      if(Array.isArray(step))rows.push(step);
      else{terminal=step;break;}
    }
    return {error:strict&&(terminal!==null||errno!==0||rows.length!==expected),rows:rows.length};
  }
  const models=[];
  for(const[name,steps,count,errno,error]of [
    ['empty EOF',[null],0,0,false],
    ['full PACK',[['row1'],['row2'],null],2,0,false],
    ['false before first row',[false],0,0,true],
    ['false after valid PACK prefix',[['row1'],['row2'],false],3,0,true],
    ['premature EOF after valid PACK prefix',[['row1'],['row2'],null],3,0,true],
    ['error at EOF',[['row1'],null],1,1064,true],
  ]) {
    const before=cursor(steps,count,errno,false),after=cursor(steps,count,errno,true);
    check(after.error===error,name+' modeled cursor result');
    if(error)check(!before.error,name+' reproduces missing old completion proof');
    models.push({name,before,after});
  }
  return {checks,mutations_rejected:mutations,passed:true,
    execution:'PHP source checks and explicit cursor model only; no PHP/SQL/SMTP execution',models};
};
if(typeof require!=='undefined'&&require.main===module) {
  const fs=require('node:fs'),path=require('node:path'),root=sourcePath(path.resolve(__dirname,'..','..'));
  console.log(JSON.stringify(module.exports(file=>fs.readFileSync(sourcePath(path.join(root,file)),'utf8'))));
}
