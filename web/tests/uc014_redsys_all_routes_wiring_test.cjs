'use strict';
const {sourcePath} = require('./support/source-tree.cjs');
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const root = path.join(__dirname, '..');
const files = [
  'pagina_efectuar_pagament_automatic.php',
  'pagina_efectuar_pagament_grup_automatic.php',
  'pagina_efectuar_pagament_regal_automatic.php',
  'pagina_efectuar_pagament_regal_sif.php',
  'pagina_efectuar_pagament_taller_automatic.php',
];
let checks = 0;
const check = (pass, why) => { assert.ok(pass, why); checks++; };
const policy = fs.readFileSync(sourcePath(path.join(root, 'inc/CourseRedsysGatewayGuard.php')),'utf8');
check(policy.includes('self::TEST_URL') && policy.includes('self::LIVE_URL'), 'environment constants defined');
check(policy.includes("hash_equals($allowed, $url)"), 'environment exact URL');
check(policy.includes("['REDSYS_GATEWAY_URL', 'SIF_REDSYS_PAYMENT_URL']"), 'both env aliases verified');
for (const file of files) {
  const source=fs.readFileSync(sourcePath(path.join(root,file)),'utf8');
  check(source.includes('CourseRedsysGatewayGuard::fromEnvironment()'), file+' shared source');
  check(source.includes("require_once __DIR__ . '/inc/CourseRedsysGatewayGuard.php';"), file+' loads source');
}
const group=fs.readFileSync(sourcePath(path.join(root,files[1])),'utf8');
check(!group.includes(": 'https://sis.redsys.es/sis/realizarPago'"), 'no silent live fallback in group');
const gift=fs.readFileSync(sourcePath(path.join(root,files[3])),'utf8');
check(gift.includes('SifRedsysGiftIntentClient'), 'gift SIF intent still source of truth');
const course=fs.readFileSync(sourcePath(path.join(root,files[0])),'utf8');
check(course.includes('SifRedsysCourseIntentClient'), 'course SIF intent still source of truth');
const sif=fs.readFileSync(sourcePath(path.join(root,'../sif/scripts/process-course-notification-outbox.php')),'utf8');
check(sif.includes('SIF_DEV_SMTP_TEST_RECIPIENT'), 'SIF notification redirect to test inbox');
check(sif.indexOf("SIF_DEV_SMTP_TEST_RECIPIENT") < sif.indexOf("$delivery->claim("), 'recipient validated before outbox claim');
check(sif.includes("$mail->addAddress($devRecipient"), 'SIF deliver to QA inbox');
const webPreflight=fs.readFileSync(sourcePath(path.join(root,'ajax/dev-course-preflight.php')),'utf8');
const sifPreflight=fs.readFileSync(sourcePath(path.join(root,'../sif/public/api/dev-course-preflight.php')),'utf8');
for(const [name,code] of [['WEB',webPreflight],['SIF',sifPreflight]]) {
  check(code.includes("hash_equals($expected, $provided)"), name+' token constant-time validation');
  check(code.includes("REQUEST_METHOD") && code.includes("method=\"post\""), name+' browser form without Bash');
  check(code.includes("PRISMA_DEV_PREFLIGHT_HTTP_VALIDATED"), name+' protected CLI preflight');
  check(code.includes("development"), name+' DEV-only');
}
console.log('UC-014 Redsys/SIF/browser-mail audit: '+checks+' PASS (structural only)');
