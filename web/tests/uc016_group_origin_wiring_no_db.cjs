'use strict';
const {sourcePath} = require('./support/source-tree.cjs');

// UC-016 canonical PAY GROUP startup must fail before any SIF intent on an
// unavailable WEB origin or mismatched Redsys configuration. Static only.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const source = fs.readFileSync(
  sourcePath(path.join(__dirname, '..', 'pagina_efectuar_pagament_grup_automatic.php')), 'utf8'
);
const returnContext = fs.readFileSync(
  sourcePath(path.join(__dirname, '..', 'inc', 'PayGroupReturnContext.php')), 'utf8'
);
const releaseBuilder = fs.readFileSync(
  sourcePath(path.join(__dirname, '..', '..', 'sif', 'scripts', 'build-pay-dev-overlay.cjs')), 'utf8'
);
const webDependencies = require('../../sif/config/pay-web-dependencies.json');
const payUrls = fs.readFileSync(sourcePath(path.join(__dirname, '..', 'inc', 'PrismaPayUrls.php')), 'utf8');
const pos = (text) => source.indexOf(text);
const origin = pos('$webAssetBase = PrismaPayUrls::webBase();');
const gateway = pos('$packPaymentUrl = CourseRedsysGatewayGuard::fromEnvironment();');
const callback = pos('PrismaPayUrls::assertSignedRedsysCallbackUrl($configuredCallback);');
const firstCatch = source.indexOf('} catch (Throwable $error) {', gateway);
const groupIntent = pos('new SifRedsysGroupIntentClient()');
const packIntent = pos('new SifPaymentIntentClient()');
const statement = '$webAssetBase = PrismaPayUrls::webBase();';
let pass = 0;
function check(ok, label) { assert.ok(ok, label); ++pass; }

check(source.includes("if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST')"),
  'POST-only route guard missing');
check(callback > 0 && callback < origin, 'callback PAY host must be checked before asset lookup');
check(payUrls.includes('public static function assertSignedRedsysCallbackUrl(string $url): string')
  && payUrls.includes("self::url('/api/redsys/callback.php')")
  && payUrls.includes("hash_equals(self::url('/api/redsys/callback.php'), $url)"),
  'only the exact signed callback endpoint, never a same-host legacy route, is allowed');
check(source.includes("if ($configuredCallback === '')")
  && source.includes("throw new RuntimeException('SIF_REDSYS_CALLBACK_URL_NOT_CONFIGURED');"),
  'a missing callback must reject the checkout before creating any SIF intent');
check(origin > 0 && origin < gateway, 'WEB base must be resolved before Redsys config');
check(gateway < firstCatch && firstCatch > 0,
  'Redsys gateway configuration must be inside the guarded startup catch');
check(gateway > 0 && gateway < packIntent && gateway < groupIntent,
  'preflight of gateway must finish before any SIF intent');
check(pos('PayGroupReturnContext::assertSameOriginPost()') > 0
  && pos('PayGroupReturnContext::assertSameOriginPost()') < groupIntent,
  'GRUP Origin/Host must be verified before any new SIF group intent');
check(webDependencies.includes('inc/PayGroupReturnContext.php')
  && releaseBuilder.includes("'inc/PayGroupReturnContext.php'")
  && releaseBuilder.includes('const groupReturnFiles = ['),
  'PAY release builder must package GRUP return-context class privately');
check(releaseBuilder.includes("copy('web/' + file, payPrefix + file)"),
  'GRUP return-context runtime must be delivered under private PAY checkout root');
check(returnContext.includes('public static function assertSameOriginPost(): void')
  && returnContext.includes('self::assertSameOriginPost();'),
  'remember() must recheck the same Origin/Host invariant at session write');
check(source.includes("error_log('PAY grouped checkout runtime origin unavailable: '")
  && source.includes("exit('El pagament no està disponible temporalment. Escriu a suport.informatic@prisma.cat si el problema continua.');"),
  'runtime configuration failure must return a generic public denial');
check(source.indexOf(statement, origin + statement.length) === -1,
  'WEB base must be resolved once, not during HTML rendering');
check(source.includes('<?= $webAssetBase ?>'),
  'HTML must use a cached, prevalidated WEB origin');
check(!source.includes('<?= PrismaPayUrls::webBase() ?>'),
  'late WEB origin computation could strand an intent');
console.log('UC-016 grouped PAY startup wiring: PASS ' + pass + ' / FAIL 0 (static; no HTTP)');
