#!/usr/bin/env node
'use strict';

// Actual PHP-CGI per-directory .user.ini discovery. Only synthetic files are
// copied into a disposable existing image with networking disabled. No hosting
// path, repository credential file or application DB adapter enters it.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const crypto = require('node:crypto');
const {spawnSync} = require('node:child_process');

const repository = path.resolve(__dirname, '../..');
const bootstrapFile = path.join(repository, 'web/config/hosting/web-dev-runtime-bootstrap.php');
const userIniFile = path.join(repository, 'web/config/hosting/web-dev.user.ini.example');
const iniExampleFile = path.join(repository, 'web/config/hosting/web-dev-runtime-secrets.example.ini');
const bootstrap = fs.readFileSync(bootstrapFile);
const userIni = fs.readFileSync(userIniFile, 'utf8');
const iniExample = fs.readFileSync(iniExampleFile, 'utf8');
const temp = fs.mkdtempSync(path.join(os.tmpdir(), 'prisma-web-runtime-cgi-'));
const docker = process.env.DOCKER_BINARY || 'docker';
const image = process.env.WEB_BOOTSTRAP_CGI_IMAGE || 'verifactu-apache-tests:20261030';
const phpCgi = process.env.PHP_CGI_BINARY || '/usr/local/bin/php-cgi';
const keys = ['SIF_ENV', 'WEB_DB_HOST', 'WEB_DB_PORT', 'WEB_DB_NAME', 'WEB_DB_USER',
  'WEB_DB_PASSWORD', 'WEB_DEV_PREFLIGHT_TOKEN'];
const forbidden = ['SIF_NOTIFICATION_SMTP_ENABLED', 'SIF_REDSYS_COURSE_CUTOVER_ENABLED',
  'WEB_COURSE_PROMO_FISCAL_BRIDGE_CONFIRMED'];
const values = {SIF_ENV:'development', WEB_DB_HOST:'mysql.synthetic.invalid', WEB_DB_PORT:'3306',
  WEB_DB_NAME:'web_dev', WEB_DB_USER:'synthetic_web_user',
  WEB_DB_PASSWORD:'SYNTHETIC_PASSWORD_MARKER_ONLY', WEB_DEV_PREFLIGHT_TOKEN:'Z'.repeat(64)};
const optional = {SIF_INTERNAL_API_BASE_URL:'https://pay-dev.prisma.cat',
  SIF_REDSYS_EXPECTED_PAY_HOST:'pay-dev.prisma.cat', SIF_INTERNAL_API_KEY_ID:'synthetic-web-dev-key',
  SIF_INTERNAL_API_SECRET:'A'.repeat(64),
  SIF_UC014_GROUP_CHECKOUT_HMAC_SECRET:'C'.repeat(64), SIF_UC015_PACK_CHECKOUT_HMAC_SECRET:'D'.repeat(64),
  SIF_UC017_GIFT_CHECKOUT_HMAC_SECRET:'E'.repeat(64), UC017_GIFT_CHECKOUT_HMAC_SECRET:'E'.repeat(64),
  UC091_GROUP_QUOTE_HMAC_SECRET:'F'.repeat(64),
  UC107_RECOVERY_PORTAL_HMAC_SECRET:'G'.repeat(64), UC107_RECOVERY_SECRETARY_HMAC_SECRET:'H'.repeat(64),
  UC111_PORTAL_EVIDENCE_HMAC_SECRET:'I'.repeat(64)};
const syntheticSecretMarkers = [values.WEB_DB_PASSWORD,values.WEB_DEV_PREFLIGHT_TOKEN,
  ...Object.entries(optional).filter(([key]) => key.endsWith('_SECRET')).map(([,value]) => value)];
const policyKeys = ['WEB_COURSE_AUTHORITATIVE_PRICING_ENABLED','WEB_SIF_CREDIT_CHECKOUT_UI_PREVIEW_ENABLED'];
const documentedKeys = [...iniExample.matchAll(/^\s*;?\s*([A-Z][A-Z0-9_]*)\s*=/gm)].map(match => match[1]);
const observedKeys = [...new Set([...keys,...forbidden,...Object.keys(optional),...policyKeys,...documentedKeys,
  'WEB_ALLOWED_ORIGINS','WEB_DEV_SMTP_MODE','WEB_DEV_SMTP_TEST_RECIPIENT',
  'REDSYS_GATEWAY_URL','SIF_REDSYS_PAYMENT_URL'])];
const probe = `<?php
header('Content-Type: application/json');
$names = ${JSON.stringify(observedKeys).replaceAll('[', 'array(').replaceAll(']', ')')};
$values = []; $local = []; foreach ($names as $name) {$values[$name] = getenv($name); $local[$name] = getenv($name, true);}
$activation = dirname($_SERVER['DOCUMENT_ROOT']) . '/app/inc/CourseRegistrationDevActivation.php';
require $activation;
echo json_encode(['synthetic_handler_ran'=>true, 'sapi'=>PHP_SAPI, 'values'=>$values,
  'local_values'=>$local, 'empty_server_password'=>array_key_exists('WEB_DB_PASSWORD', $_SERVER) ? $_SERVER['WEB_DB_PASSWORD'] : false,
  'existing_dev_policy'=>['pricing'=>CourseRegistrationDevActivation::pricingFromEnvironment(),
    'credit_preview'=>CourseRegistrationDevActivation::previewFromEnvironment()],
  'server'=>array_intersect_key($_SERVER, array_flip(['HTTP_HOST','DOCUMENT_ROOT','SCRIPT_FILENAME','SCRIPT_NAME','REQUEST_URI','REQUEST_METHOD']))]);
`;
const requests = [];
let containerId;
const write = (file, data, mode = 0o644) => {
  fs.mkdirSync(path.dirname(file), {recursive:true, mode:0o700});
  fs.writeFileSync(file, data, {mode});
  fs.chmodSync(file, mode);
};
const ini = entries => Object.entries(entries).map(([key,value]) => `${key}="${value}"`).join('\n') + '\n';
const fixture = (name, {contents = ini(values), bootstrapEnabled = true} = {}) => {
  const local = path.join(temp, name, 'htdocs');
  const remote = `/fixture/${name}/htdocs`;
  write(path.join(local, 'private/config/web-runtime-bootstrap.php'), bootstrap);
  if (contents !== null) write(path.join(local, 'private/config/runtime-secrets.ini'), contents, 0o600);
  if (bootstrapEnabled) {
    const directive = userIni.replaceAll('/furanet/sites/web-dev.prisma.cat/web/htdocs', remote);
    assert.ok(directive.includes(`auto_prepend_file="${remote}/private/config/web-runtime-bootstrap.php"`),
      'Use the reviewed .user.ini template with only its confirmed htdocs prefix substituted');
    write(path.join(local, 'public/.user.ini'), directive);
  }
  write(path.join(local, 'public/index.php'), probe);
  write(path.join(local, 'public/ajax/probe.php'), probe);
  write(path.join(local, 'public/ajax/dev-course-preflight.php'),
    fs.readFileSync(path.join(repository, 'web/public/ajax/dev-course-preflight.php')));
  write(path.join(local, 'app/PrismaWebLayout.php'),
    fs.readFileSync(path.join(repository, 'web/app/PrismaWebLayout.php')));
  write(path.join(local, 'app/inc/CourseRegistrationDevActivation.php'),
    fs.readFileSync(path.join(repository, 'web/app/inc/CourseRegistrationDevActivation.php')));
  return {local, remote};
};
const add = (name, fixtureName = name, relative = 'index.php', options = {}) => {
  const remote = `/fixture/${fixtureName}/htdocs`;
  requests.push({name, file:`${remote}/public/${relative}`, scriptName:`/${relative}`,
    documentRoot:`${remote}/public`, host:'web-dev.prisma.cat', environment:{}, ...options});
};

try {
  fixture('control', {bootstrapEnabled:false}); add('control');
  add('empty-control', 'control', 'index.php', {environment:{WEB_DB_PASSWORD:''}});
  fixture('valid'); add('root', 'valid'); add('ajax', 'valid', 'ajax/probe.php');
  add('actual-preflight-get', 'valid', 'ajax/dev-course-preflight.php');
  fixture('missing', {contents:null}); add('missing');
  fixture('malformed', {contents:'SIF_ENV="unterminated\n'}); add('malformed');
  fixture('wrong-name', {contents:ini({...values, WEB_DB_NAME:'web_pre'})}); add('wrong-name');
  fixture('wrong-environment', {contents:ini({...values, SIF_ENV:'production'})}); add('wrong-environment');
  fixture('empty-password', {contents:ini({...values, WEB_DB_PASSWORD:''})}); add('empty-password');
  fixture('short-token', {contents:ini({...values, WEB_DEV_PREFLIGHT_TOKEN:'short'})}); add('short-token');
  fixture('wrong-host'); add('wrong-host', 'wrong-host', 'index.php', {host:'pay-dev.prisma.cat'});
  fixture('broad-root'); add('broad-root', 'broad-root', 'index.php', {documentRoot:'/fixture/broad-root/htdocs'});
  fixture('priority'); add('priority', 'priority', 'index.php', {environment:{WEB_DB_USER:'existing_process_user'}});
  fixture('priority-conflict'); add('priority-conflict', 'priority-conflict', 'index.php', {environment:{SIF_ENV:'production'}});
  fixture('priority-empty'); add('priority-empty', 'priority-empty', 'index.php', {environment:{WEB_DB_PASSWORD:''}});
  fixture('extra-flags', {contents:ini({...values, SIF_NOTIFICATION_SMTP_ENABLED:'1',
    SIF_REDSYS_COURSE_CUTOVER_ENABLED:'1', WEB_COURSE_PROMO_FISCAL_BRIDGE_CONFIRMED:'1'})});
  add('extra-flags'); add('existing-flags', 'valid', 'index.php', {
    environment:Object.fromEntries(forbidden.map(name => [name, '0']))});
  fixture('default-port', {contents:ini(Object.fromEntries(Object.entries(values).filter(([key]) => key !== 'WEB_DB_PORT')))});
  add('default-port');
  fixture('public-secret');
  fs.renameSync(path.join(temp, 'public-secret/htdocs/private/config/runtime-secrets.ini'),
    path.join(temp, 'public-secret/htdocs/public/runtime-secrets.ini'));
  fs.symlinkSync('../../public/runtime-secrets.ini', path.join(temp, 'public-secret/htdocs/private/config/runtime-secrets.ini'));
  add('public-secret');

  // Exercise the actual complete template; replace only its mandatory private
  // values. All optional comments, safe origins and explicit OFF settings stay.
  let fullTemplate = iniExample;
  for (const [key,value] of Object.entries(values)) {
    fullTemplate = fullTemplate.replace(new RegExp(`^${key}\\s*=.*$`, 'm'), `${key}="${value}"`);
  }
  const templateActive = Object.fromEntries([...fullTemplate.matchAll(/^([A-Z][A-Z0-9_]*)\s*=\s*"([^"\r\n]*)"\s*$/gm)]
    .map(match => [match[1],match[2]]));
  assert.equal(templateActive.WEB_DEV_SMTP_MODE, 'mock', 'Complete example selects the no-send DEV mail mode');
  assert.equal(templateActive.SIF_INTERNAL_API_BASE_URL, 'https://pay-dev.prisma.cat', 'Complete example keeps PAY in DEV');
  for (const key of policyKeys) assert.equal(templateActive[key], undefined, `${key}: preserve existing DEV defaults`);
  fixture('full-template', {contents:fullTemplate}); add('full-template-root','full-template');
  add('full-template-ajax','full-template','ajax/probe.php');
  add('full-template-preflight','full-template','ajax/dev-course-preflight.php');
  fixture('optional-auth', {contents:ini({...values,...optional})}); add('optional-auth');
  fixture('api-origin-variant', {contents:ini({...values,SIF_INTERNAL_API_BASE_URL:'https://pay-dev.prisma.cat:443/'})});
  add('api-origin-variant');
  add('optional-auth-priority','optional-auth','index.php', {environment:{SIF_INTERNAL_API_KEY_ID:'process-auth-key'}});
  add('optional-auth-empty','optional-auth','index.php', {environment:{SIF_INTERNAL_API_SECRET:''}});
  const invalidOptional = {
    'production-api':{SIF_INTERNAL_API_BASE_URL:'https://pay.prisma.cat'},
    'production-pay-host':{SIF_REDSYS_EXPECTED_PAY_HOST:'pay.prisma.cat'},
    'production-gateway':{REDSYS_GATEWAY_URL:'https://sis.redsys.es/sis/realizarPago'},
    'wrong-sandbox-path':{SIF_REDSYS_PAYMENT_URL:'https://sis-t.redsys.es:25443/incorrect'},
    'production-origin':{WEB_ALLOWED_ORIGINS:'https://www.prisma.cat'},
    'invalid-mail':{WEB_DEV_SMTP_MODE:'redirect',WEB_DEV_SMTP_TEST_RECIPIENT:'invalid-recipient'},
    'weak-provided-secret':{SIF_INTERNAL_API_SECRET:'short'}
  };
  for (const [name,extra] of Object.entries(invalidOptional)) {
    fixture(name,{contents:ini({...values,...extra})}); add(name);
  }

  write(path.join(temp, 'cases.json'), JSON.stringify(requests));
  write(path.join(temp, 'driver.php'), `<?php
$cases = json_decode(file_get_contents('/fixture/cases.json'), true, 512, JSON_THROW_ON_ERROR);
$results = [];
foreach ($cases as $case) {
    $environment = ['PATH'=>'/usr/local/bin:/usr/bin:/bin', 'REDIRECT_STATUS'=>'1',
        'REQUEST_METHOD'=>'GET', 'SERVER_PROTOCOL'=>'HTTP/1.1', 'SERVER_NAME'=>$case['host'],
        'SERVER_PORT'=>'443', 'HTTPS'=>'on', 'GATEWAY_INTERFACE'=>'CGI/1.1',
        'HTTP_HOST'=>$case['host'], 'DOCUMENT_ROOT'=>$case['documentRoot'],
        'SCRIPT_FILENAME'=>$case['file'], 'SCRIPT_NAME'=>$case['scriptName'],
        'REQUEST_URI'=>$case['scriptName'], 'QUERY_STRING'=>'', 'CONTENT_LENGTH'=>'0'];
    foreach ($case['environment'] as $name=>$value) $environment[$name] = $value;
    $command = ['/usr/bin/env'];
    // proc_open omits empty values in its environment map. env assignments
    // preserve an explicitly empty OS variable for the precedence regression.
    foreach ($case['environment'] as $name=>$value) if ($value === '') $command[] = $name . '=';
    array_push($command, ${JSON.stringify(phpCgi)}, '-d', 'cgi.force_redirect=0',
        '-d', 'user_ini.filename=.user.ini', '-d', 'user_ini.cache_ttl=0',
        '-d', 'display_errors=1', '-d', 'log_errors=1', '-d', 'error_log=/dev/stderr', '-d', 'expose_php=0');
    $process = proc_open($command,
        [0=>['pipe','r'], 1=>['pipe','w'], 2=>['pipe','w']], $pipes, dirname($case['file']), $environment);
    if (!is_resource($process)) throw new RuntimeException('SYNTHETIC_CGI_UNAVAILABLE');
    fclose($pipes[0]); $stdout=stream_get_contents($pipes[1]); $stderr=stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]); $exit=proc_close($process);
    $results[]=['name'=>$case['name'], 'exit'=>$exit, 'stdout'=>$stdout, 'stderr'=>$stderr];
}
echo json_encode($results, JSON_THROW_ON_ERROR);
`);
  const environment = {...process.env};
  for (const key of ['DOCKER_HOST','DOCKER_CONTEXT','DOCKER_TLS','DOCKER_TLS_VERIFY','DOCKER_CERT_PATH']) delete environment[key];
  const runDocker = arguments_ => spawnSync(docker, ['--host=unix:///var/run/docker.sock', ...arguments_],
    {encoding:'utf8',env:environment,timeout:60000,maxBuffer:4*1024*1024});
  const created = runDocker(['create','--network','none','--cap-drop','ALL',
    '--user',`${process.getuid()}:${process.getgid()}`,
    '--security-opt','no-new-privileges',image,'php','/fixture/driver.php']);
  assert.equal(created.status, 0, `Create synthetic CGI container: ${created.stderr}`);
  containerId = created.stdout.trim();
  assert.match(containerId, /^[a-f0-9]{64}$/, 'Docker returns the new disposable container ID');
  const copied = runDocker(['cp',temp + '/.',containerId + ':/fixture']);
  assert.equal(copied.status, 0, `Copy synthetic fixture only: ${copied.stderr}`);
  const result = runDocker(['start','--attach',containerId]);
  assert.equal(result.error, undefined, 'Synthetic Docker CGI execution starts');
  assert.equal(result.status, 0, `Synthetic Docker CGI execution exits cleanly: ${result.stderr}`);
  const raw = JSON.parse(result.stdout);
  const responses = new Map(raw.map(response => {
    const sections = response.stdout.split(/\r?\n\r?\n/);
    const headers = sections.shift();
    const body = sections.join('\n\n');
    return [response.name, {...response, headers, body,
      status:Number(/^Status:\s+(\d+)/im.exec(headers)?.[1] || 200)}];
  }));
  let checks = 0;
  const check = (condition, message) => {assert.ok(condition, message); checks++;};
  const json = name => JSON.parse(responses.get(name).body);
  check(raw.length === requests.length, 'Every requested CGI process returned a response');
  for (const response of responses.values()) {
    check(response.stderr === '', `${response.name}: no PHP warning or secret-bearing stderr`);
  }
  check(json('control').values.SIF_ENV === false, 'Control without .user.ini has no imported environment');
  check(json('empty-control').values.WEB_DB_PASSWORD === '', 'Control preserves a genuinely empty OS environment variable');
  for (const name of ['root','ajax','default-port']) {
    const response = responses.get(name); const data = json(name);
    check(response.status === 200 && data.synthetic_handler_ran, `${name}: actual CGI handler runs`);
    check(data.sapi === 'cgi-fcgi', `${name}: actual CGI SAPI`);
    for (const key of keys) check(data.values[key] === values[key], `${name}: ${key} imported from private INI`);
    for (const key of forbidden) check(data.values[key] === false, `${name}: no unrelated ${key} activation`);
    for (const key of Object.keys(optional)) check(data.values[key] === false, `${name}: omitted optional ${key} remains unset`);
    for (const key of policyKeys) check(data.values[key] === false, `${name}: ${key} is not inserted automatically`);
    check(data.existing_dev_policy.pricing === true && data.existing_dev_policy.credit_preview === true,
      `${name}: approved existing DEV defaults are unchanged`);
    const expected = requests.find(item => item.name === name);
    for (const [key,value] of Object.entries({HTTP_HOST:expected.host,DOCUMENT_ROOT:expected.documentRoot,
      SCRIPT_FILENAME:expected.file,SCRIPT_NAME:expected.scriptName,REQUEST_URI:expected.scriptName,REQUEST_METHOD:'GET'})) {
      check(data.server[key] === value, `${name}: server ${key} preserved`);
    }
  }
  const form = responses.get('actual-preflight-get');
  check(form.status === 200 && form.body.includes('Comprovació DEV — WEB')
    && form.body.includes('name="token"'), 'Real preflight GET reaches token form without any DB dependency');
  for (const name of ['full-template-root','full-template-ajax']) {
    const data=json(name);
    check(responses.get(name).status === 200 && data.synthetic_handler_ran, `${name}: complete template accepted`);
    for (const [key,value] of Object.entries(templateActive)) check(data.values[key] === value, `${name}: ${key} imported exactly`);
    for (const key of policyKeys) check(data.values[key] === false, `${name}: omitted policy flag remains unset`);
    check(data.existing_dev_policy.pricing === true && data.existing_dev_policy.credit_preview === true,
      `${name}: complete template preserves existing DEV policy`);
  }
  const fullForm=responses.get('full-template-preflight');
  check(fullForm.status === 200 && fullForm.body.includes('name="token"'), 'Complete template reaches actual preflight GET token form');
  for (const [key,value] of Object.entries(optional)) check(json('optional-auth').values[key] === value, `Optional ${key} imported exactly`);
  check(responses.get('api-origin-variant').status === 200
    && json('api-origin-variant').values.SIF_INTERNAL_API_BASE_URL === 'https://pay-dev.prisma.cat:443/',
  'Trusted DEV API origin permits an explicit HTTPS port/trailing slash without normalizing consumer input');
  check(json('optional-auth-priority').values.SIF_INTERNAL_API_KEY_ID === 'process-auth-key', 'Existing optional process value has precedence');
  check(responses.get('optional-auth-empty').status === 200
    && json('optional-auth-empty').values.SIF_INTERNAL_API_SECRET === '',
  'Empty existing optional secret remains unconfigured without falling back or globally requiring an inactive feature');
  for (const name of ['missing','malformed','wrong-name','wrong-environment','empty-password',
    'short-token','broad-root','priority-conflict','priority-empty','public-secret','extra-flags',
    ...Object.keys(invalidOptional)]) {
    const response = responses.get(name);
    check(response.status === 503, `${name}: invalid runtime denied before handler`);
    check(!response.body.includes('synthetic_handler_ran'), `${name}: synthetic handler never executes`);
    check(syntheticSecretMarkers.every(marker => !(response.headers + response.body).includes(marker))
      && !(response.headers + response.body).includes('/fixture/'), `${name}: generic response leaks no secret or private path`);
  }
  const wrongHost = responses.get('wrong-host');
  check(wrongHost.status === 503 || wrongHost.status === 404, 'Wrong host denied before handler');
  check(!wrongHost.body.includes('synthetic_handler_ran'), 'PAY host cannot consume WEB bootstrap');
  check(json('priority').values.WEB_DB_USER === 'existing_process_user', 'Existing process value has precedence');
  for (const key of forbidden) {
    check(json('existing-flags').values[key] === '0', `${key} existing process value is preserved`);
  }
  console.log(JSON.stringify({scope:'ACTUAL_PHP_CGI_USER_INI_AUTO_PREPEND_SYNTHETIC_PRIVATE_CONFIG',
    passed:checks, failed:0, requests:requests.length, image,
    bootstrapSha256:crypto.createHash('sha256').update(bootstrap).digest('hex'),
    userIniTemplateSha256:crypto.createHash('sha256').update(userIni).digest('hex'),
    runtimeIniTemplateSha256:crypto.createHash('sha256').update(iniExample).digest('hex'),
    realDatabase:false, smtp:false, externalNetwork:false, hostingVerified:false}, null, 2));
} finally {
  if (containerId) {
    const environment = {...process.env};
    for (const key of ['DOCKER_HOST','DOCKER_CONTEXT','DOCKER_TLS','DOCKER_TLS_VERIFY','DOCKER_CERT_PATH']) delete environment[key];
    spawnSync(docker,['--host=unix:///var/run/docker.sock','rm','--force',containerId],
      {encoding:'utf8',env:environment,timeout:10000,stdio:'pipe'});
  }
  fs.rmSync(temp, {recursive:true, force:true});
}
