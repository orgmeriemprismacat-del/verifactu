'use strict';
// Static wiring only: real lock ownership and transaction outcome require DEV.
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const read=p=>fs.readFileSync(path.join(__dirname,'../..',p),'utf8');
const web=read('intranet/app/IntranetEqualPriceCourseChange.php');
const paid=read('intranet/app/IntranetPaidCourseChangePreparation.php');
const invite=read('sif/src/Service/TransitionalCourseChangeUnpaidInvitation.php');
const lease=read('sif/src/Service/CrossChannelEnrollmentLease.php');
const ordered=(source,...tokens)=>{
    let index=-1;
    for(const token of tokens){
        const next=source.indexOf(token,index+1);
        assert.ok(next>index,'Missing or out of order: '+token);
        index=next;
    }
};
assert.match(web,/if \(!\$db->begin_transaction\(\)\)/);
assert.equal([...web.matchAll(/\$db->commit\(\)/g)].length,3);
assert.equal([...web.matchAll(/if \(!\$db->commit\(\)\)/g)].length,3);
ordered(web,'$new = $web->reserveIdPag()','$new<1||$new>2147483647||$new===$old',
    'SELECT ID FROM inscripcions WHERE IDPAG=? LIMIT 1 FOR UPDATE',
    "VALUES (?,?,?,?,?,?,'PAY_PENDING',?,?)",'if (!$db->commit())');
// The legacy authenticated wrapper still invokes both original readers;
    // the shared owner must repeat its injected verified read after blocking.
ordered(web,'self::verifyCollections($user,$actor,$id,$dni)','self::verifySif($client->previewCourseChange',
    '$client->blockOriginalCoursePaymentLink');
ordered(web,'$blocked = $blockLink($old)','$verifyEvidence($input)',
    'if ($guard($db,$context,$actor,$kind)!==true)','INSERT INTO inscripcions',
    "SET phase='MOODLE_PENDING',target_id=?",'if (!$db->commit())');
assert.match(paid,/if \(!\$db->begin_transaction\(\)\)/);
ordered(invite,'try {\n            self::check($sif->beginTransaction()&&$web->beginTransaction())',
    'TransitionalCourseChangeDestinationLink::issueUnpaidLocked',
    'self::check($web->commit())','self::check($sif->commit())','return $url;',
    'finally {','if ($web->inTransaction()) $web->rollBack()','if ($sif->inTransaction()) $sif->rollBack()');
assert.match(lease,/SELECT source_id,target_id,phase FROM intra_course_change_2007/);
assert.match(lease,/source_id IN \(\$marks\) OR target_id IN \(\$marks\)\) AND phase IN \('MOODLE_PENDING','UNPAID_MOODLE_ACKNOWLEDGED'\)/);
assert.match(lease,/execute\(array_merge\(\$this->ids,\$this->ids,\$this->ids\)\)/);
ordered(lease,'public static function assertStagedAdmission',
    "if(in_array($row['phase']??null,['MOODLE_PENDING','UNPAID_MOODLE_ACKNOWLEDGED'],true))",
    "throw SifException::conflict('Unpaid course change awaits verified completion')",
    '$pair!==[$source,$target]');
console.log('PASS UC071 reservation, post-RPC guard, pending no-money admission and transaction checkpoints (static, no DB)');
