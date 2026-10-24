'use strict';
// Integration safety contract for selected UC-020 SIF commercial runtime from #1162.
// This only checks exact code wiring; native PHP, database and E2E are separate.
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const root=path.resolve(__dirname,'..');
const file=(p)=>fs.readFileSync(path.join(root,p),'utf8');
const op=file('src/Repository/CommercialOperationRepository.php');
const party=file('src/Repository/CommercialOperationPartyRepository.php');
const line=file('src/Repository/CommercialOperationLineRepository.php');
const event=file('src/Repository/OperationalEventRepository.php');
const discount=file('src/Repository/DiscountValidationRepository.php');
const lock=file('src/Repository/EnrollmentPaymentFlowLockRepository.php');
const block=file('src/Service/PaymentLinkSourceBlockGuard.php');
const school=file('src/Service/GroupSchoolPayerTakeoverGuard.php');
const balance=file('src/Service/RedsysCourseSifBalanceGuard.php');
const history=file('src/Repository/LegacyPrismaStudentHistoryRepository.php');
const price=file('src/Service/LegacyPrismaStudentPriceSnapshotResolver.php');
const policy=file('src/Domain/PrismaStudentDiscountPolicy.php');
const tests=[
 ['commercial shared guard co-located',op.includes('final class CommercialPdoBoundary')],
 ['commercial PDO run verifies prepare and execute',op.includes('$statement === false || $statement->execute($parameters) !== true')],
 ['commercial PDO one checks SQLSTATE on absent row',op.includes('self::assertNoSqlError($statement)')],
 ['commercial PDO all cannot fake an empty ledger',op.includes('if (!is_array($rows))')],
 ['commercial affected rows verified',op.includes('function affected(')&&op.includes('rowCount()')],
 ['operation keeps idempotency lookup',op.includes('function findByIdempotencyKey(')],
 ['operation source locked',op.includes('function findBySource(')&&op.includes('FOR UPDATE')],
 ['operation invoice link remains idempotent',op.includes('function linkOrVerifyFiscalInvoice(')],
 ['commercial party uses the shared guard',party.includes("require_once __DIR__ . '/CommercialOperationRepository.php'")&&party.includes('CommercialPdoBoundary::run(')],
 ['commercial lines use the shared guard',line.includes('CommercialPdoBoundary::run(')&&line.includes('CommercialPdoBoundary::all(')],
 ['operation events use guarded mutation',event.includes('CommercialPdoBoundary::run(')],
 ['discount insert rejects PDO false',discount.includes("Discount validation insert unavailable")],
 ['discount read SQLSTATE distinguishes missing row',discount.includes("'02000'")&&discount.includes("Discount validation lookup unavailable")],
 ['enrollment payment lock cannot alias source ID',lock.includes('PHP_INT_MAX')&&lock.includes('Enrollment payment flow lock unavailable')],
 ['enrollment payment lock validates execute',lock.includes("$insert->execute(['INSCRIPCIO', $sourceId]) !== true")],
 ['source-block guard checks SQLSTATE',block.includes("in_array($stmt->errorCode(), ['00000', '02000'], true)")],
 ['school payer guard validates source',school.includes('School payer database identity unavailable')],
 ['school payer ledger reads checked',school.includes('School payer replay receipt lookup unavailable')],
 ['SIF balance read fails closed',balance.includes('Course SIF balance query unavailable')],
 ['balance lock checks IDPAG and contract',balance.includes("($locked['IDPAG'] ?? '')")&&balance.includes('CONTRACT_TOTAL')],
 ['AP history SQL checked',history.includes('if ($stmt->execute($parameters) !== true)')],
 ['AP historical tariff cannot overflow',price.includes('PHP_INT_MAX')],
 ['AP generation is equality not truthiness',policy.includes('generatedEqualsOne')&&!policy.includes('!empty($row[\'GENERAT\'])')],
];
for(const [name,condition] of tests)assert.ok(condition,name);
console.log('UC-020 SIF commercial PDO integrated source: '+tests.length+' PASS (static; not PHP/MySQL)');
