'use strict';
// UC-020a: static security contract for the existing token-protected DEV-only
// preflight, with no provider access, no test identities and no credentials.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '..');
const {sourcePath} = require('./support/source-tree.cjs');
const preflight = fs.readFileSync(sourcePath(path.join(root, 'app/scripts/preflight-course-dev.php')), 'utf8');
const entrypoint = fs.readFileSync(sourcePath(path.join(root, 'public/ajax/dev-course-preflight.php')), 'utf8');
const env = fs.readFileSync(sourcePath(path.join(root, 'app/inc/development-php-process.environment.example.txt')), 'utf8');
let checks = 0;
function check(yes, message) { assert.ok(yes, message); checks++; }

check(entrypoint.includes("getenv('SIF_ENV') !== 'development'"), 'DEV-only gate kept');
check(entrypoint.includes("$host !== 'web-dev.prisma.cat'"), 'specific DEV virtual host kept');
check(entrypoint.includes("getenv('WEB_DEV_PREFLIGHT_TOKEN')"), 'strong token sourced privately');
check(entrypoint.includes("strlen($expected) < 32"), 'short token rejected');
check(entrypoint.includes("!hash_equals($expected, $provided)"), 'constant-time comparison');
check(entrypoint.includes("($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'"), 'authenticated checks are POST only');
check(entrypoint.includes("define('PRISMA_DEV_PREFLIGHT_HTTP_VALIDATED', true)"), 'private script gate set only after authentication');
check(preflight.includes("!defined('PRISMA_DEV_PREFLIGHT_HTTP_VALIDATED')"), 'direct HTTP execution still forbidden');
check(preflight.includes("extension_loaded('soap') && class_exists('SoapClient', false)"), 'actual SOAP extension measured');
check(preflight.includes("getenv('WEB_CARNET_JOVE_ENABLED')"), 'real CJ flag inspected');
check(preflight.includes("getenv('WEB_CARNET_JOVE_WSDL')"), 'configured WSDL inspected');
check(preflight.includes("($cjWsdlParts['scheme'] ?? '') === 'https'"), 'HTTPS required');
check(preflight.includes("!isset($cjWsdlParts['user']) && !isset($cjWsdlParts['pass'])"), 'URL embedded secrets forbidden');
check(preflight.includes("getenv('WEB_CARNET_JOVE_USER')"), 'user presence inspected');
check(preflight.includes("getenv('WEB_CARNET_JOVE_PASSWORD')"), 'password presence inspected');
check(preflight.includes("unset($cjEnabled, $cjWsdl, $cjWsdlParts, $cjUser, $cjPassword)"), 'no config values carried into the JSON answer');
check(preflight.includes("'carnet_jove_configuration_present_not_verified'"), 'readiness state named as unverified');
check(preflight.includes("'GO_CARNET_JOVE_LIVE_VALIDATION' => false"), 'live CJ never auto-approved');
check(preflight.includes("'carnet_jove_active_tariff_any_course'"), 'read-only CJ tariff existence reported');
check(preflight.includes('SELECT 1 FROM descomptes'), 'tariff check uses SELECT only');

check(!preflight.includes('new SoapClient('), 'preflight does not contact SOAP provider');
check(!preflight.includes('curl_exec(') && !preflight.includes('file_get_contents($cjWsdl'), 'preflight never fetches remote WSDL');
check(env.includes('# WEB_CARNET_JOVE_ENABLED=0'), 'sample defaults OFF');
check(env.includes('# WEB_CARNET_JOVE_WSDL=https://'), 'sample documents HTTPS-only WSDL');
check(env.includes('# WEB_CARNET_JOVE_PASSWORD=<private-secret>'), 'only placeholder example');
check(env.toLowerCase().includes('not an automatically loaded env file'), 'example cannot be mistaken for runtime');

console.log('UC-020a DEV preflight safe config: ' + checks + ' checks PASS (source only; no HTTP/DB/SOAP)');
