'use strict';
// Static wiring regression: actual MySQL contention and transaction recovery
// still require the DEV suite. Neither owner may bypass the CUR010 fence.
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const service=path.join(__dirname,'../src/Service');
const paid=fs.readFileSync(path.join(service,'TransitionalCourseChangeOwner.php'),'utf8');
const unpaid=fs.readFileSync(path.join(service,'TransitionalCourseChangeUnpaidFiscalOwner.php'),'utf8');
const section=(source,start,end)=>{
  const a=source.indexOf(start),b=source.indexOf(end,a+start.length);
  assert.ok(a>=0&&b>a,`missing section ${start}`);
  return source.slice(a,b);
};
const ordered=(source,...tokens)=>{
  let last=-1;
  for(const token of tokens){
    const i=source.indexOf(token,last+1);
    assert.ok(i>last,`missing or out of order: ${token}`);
    last=i;
  }
};
const dispatcher=section(paid,'public function run(','private function runLocked(');
ordered(dispatcher,'CourseCancellationIngressFence::withStagedCourseChange','CourseCancellationIngressFence::assertStagedCourseChangeApproval',
  '$this->runLocked','$payConfig,$scope,$lease,$newApproval,$markAttempt');
const execution=section(paid,'private function runLocked(','public function recoverProjection(');
ordered(execution,'$borrowed[]=[$kind,$name]', '$sessionHeld=array_merge($held,$borrowed)',
  'EditionCancellationManifestRepository::editionLock($edition)',
  '$sessionHeld=array_merge($sessionHeld,$locks)', '$lease->acquire',
  'CourseCancellationIngressFence::assertStagedCourseChangeApproval',
  'SensitiveDiscountPaymentFence::lockAndAssertIds','self::assertSessions($db,$web,$sessions,$sessionHeld)');
ordered(execution,'$markAttempt()','SensitiveDiscountPaymentFence::lockAndAssertIds',
  'TransitionalCourseChangeEventBinding::record');
assert.ok(!execution.includes('assertSessions($db,$web,$sessions,$held)'));
const recovery=section(paid,'private function recoverPendingProjection(','public static function assertProjectionRecovery(');
ordered(recovery,'$lease->openWeb(true)','CourseCancellationIngressFence::withStagedCourseChange($pair[\'sif\'],$projectionWeb',
  'CourseCancellationIngressFence::assertStagedCourseChangeApproval','recoverCommittedProjection',
  '$before,$audit,$guardedRead,$channelProof,$lease','self::assertProjectionRecovery');
const zero=unpaid.slice(unpaid.indexOf('private function step('));
ordered(zero,'CourseCancellationIngressFence::withStagedCourseChange','$this->stepLocked',
  'private function stepLocked','TransitionalCourseChangeOwner::lockPlan',
  'EditionCancellationManifestRepository::editionLock($edition)',
  'TransitionalCourseChangeUnpaidFiscalPacket::bind','CourseCancellationIngressFence::assertStagedCourseChangeApproval',
  'TransitionalCourseChangeUnpaidFiscalEvent::register');
assert.ok(!/<<<<<<<|>>>>>>>/.test(paid+unpaid));
console.log('PASS paid NEW, paid projection recovery and unpaid fiscal CUR010 fence wiring (static, no DB)');
