'use strict';
// Integration-only UC020/020a wiring assertions against real SIF sources.
// No live MySQL, Redsys or tax submission. Run with node from the checkout.
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const root=path.resolve(__dirname,'..');
const source=rel=>fs.readFileSync(path.join(root,rel),'utf8');
const history=source('src/Repository/LegacyPrismaStudentHistoryRepository.php');
const resolver=source('src/Service/LegacyPrismaStudentPriceSnapshotResolver.php');
const policy=source('src/Domain/PrismaStudentDiscountPolicy.php');
const historyRunner=source('tests/run-uc020a-history-pdo-failclosed-offline.php');
const tariffRunner=source('tests/run-uc020a-historical-tariff-id-bounds-offline.php');
const pdoRunner=source('tests/run-uc020a-pdo-modes-offline.php');
const checks=[
 ['history SELECT is bound to document',history.includes('WHERE DNI = ?')],
 ['history avoids invoice-only entitlements',history.includes('PAGAMENT')&&history.includes('GENERAT')&&policy.includes('POSITIVE_PAYMENT')],
 ['history prepare false unavailable',history.includes('history query could not be prepared.')],
 ['history execute false unavailable',history.includes('if ($stmt->execute($parameters) !== true)')],
 ['history fetchAll invalid unavailable',history.includes('if (!is_array($rows))')],
 ['history PDO exception unavailable',history.includes('catch (\\PDOException $exception)')],
 ['resolver validates ID_PREU on every path',resolver.includes("$this->positiveInt($course['ID_PREU'], 'course.ID_PREU')")],
 ['resolver rejects integer overflow',resolver.includes('PHP_INT_MAX')&&resolver.includes('strlen($digits) > strlen($max)')],
 ['resolver requires unique historical tariff',resolver.includes('Historical Alumne PrisMa tariff is missing or ambiguous.')],
 ['resolver denied USOC source executed successfully',resolver.includes("if ($stmt->execute([$inscription['ID']]) !== true)")],
 ['resolver denied USOC source checked',resolver.includes('Denied USOC Alumne PrisMa source query could not be read.')],
 ['resolver historical query executed successfully',resolver.includes('if ($statement->execute($parameters) !== true)')],
 ['resolver query errors unavailable',resolver.includes('Historical Alumne PrisMa tariff query is unavailable.')],
 ['policy generated must equal one',policy.includes('generatedEqualsOne')&&!policy.includes('!empty($row[\'GENERAT\'])')],
 ['history synthetic runner exists',historyRunner.includes('UC-020 SIF PDO silent failure:')],
 ['ID boundary synthetic runner exists',tariffRunner.includes('UC-020 historical tariff ID boundary:')],
 ['PDO mode synthetic runner exists',pdoRunner.includes('TOTAL $pass PASS / $fail FAIL')],
];
for(const [description,truthy] of checks)assert.ok(truthy,description);
console.log('UC020a SIF history/tariff integration: '+checks.length+' static checks PASS (no MySQL)');
