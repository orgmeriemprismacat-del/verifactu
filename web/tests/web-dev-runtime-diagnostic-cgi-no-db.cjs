#!/usr/bin/env node
'use strict';
// Execute the actual diagnostic and PHP-CGI .user.ini discovery with synthetic
// files only. No application adapters or hosting configuration enter Docker.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const crypto = require('node:crypto');
const {spawnSync} = require('node:child_process');
const repository = path.resolve(__dirname, '../..');
const sources = 'web/config/hosting/';
const diagnostic = fs.readFileSync(path.join(repository, sources, 'dev-runtime-status.php'), 'utf8');
const bootstrap = fs.readFileSync(path.join(repository, sources, 'web-runtime-bootstrap.php'));
const userIni = fs.readFileSync(path.join(repository, sources, 'web-dev.user.ini.example'), 'utf8');
const prefix = '/furanet/sites/web-dev.prisma.cat/web/htdocs';
const temp = fs.mkdtempSync(path.join(os.tmpdir(), 'prisma-web-runtime-diagnostic-'));
const image = process.env.WEB_BOOTSTRAP_CGI_IMAGE || 'verifactu-apache-tests:20261030';
const phpCgi = process.env.PHP_CGI_BINARY || '/usr/bin/php-cgi8.4';
const environment = {...process.env};
for (const key of ['DOCKER_HOST','DOCKER_CONTEXT','DOCKER_TLS','DOCKER_TLS_VERIFY','DOCKER_CERT_PATH']) delete environment[key];
const docker = args => spawnSync(process.env.DOCKER_BINARY || 'docker',
  ['--host=unix:///var/run/docker.sock', ...args],
  {encoding:'utf8', env:environment, timeout:60000, maxBuffer:2*1024*1024});
const write = (file, data, mode = 0o644) => {
  fs.mkdirSync(path.dirname(file), {recursive:true, mode:0o700});
  fs.writeFileSync(file, data, {mode}); fs.chmodSync(file, mode);
};
const cases = [];
const values = {SIF_ENV:'development', WEB_DB_HOST:'mysql.synthetic.invalid', WEB_DB_PORT:'3306',
  WEB_DB_NAME:'web_dev', WEB_DB_USER:'SYNTHETIC_USER_NOT_PUBLIC',
  WEB_DB_PASSWORD:'SYNTHETIC_PASSWORD_NOT_PUBLIC', WEB_DEV_PREFLIGHT_TOKEN:'T'.repeat(64)};
const syntheticIni = Object.entries(values).map(([k,v]) => `${k}="${v}"`).join('\n') + '\n';
const fixture = (name, options = {}) => {
  const local = path.join(temp, name, 'htdocs'), remote = `/fixture/${name}/htdocs`;
  write(path.join(local, 'public/ajax/dev-runtime-status.php'), options.wrongPublicFile ? bootstrap : diagnostic.replaceAll(prefix, remote));
  if (options.wrongPublicFile) {
    write(path.join(local, 'public/ajax/dev-course-preflight.php'),
      fs.readFileSync(path.join(repository, 'web/public/ajax/dev-course-preflight.php')));
    write(path.join(local, 'app/PrismaWebLayout.php'),
      fs.readFileSync(path.join(repository, 'web/app/PrismaWebLayout.php')));
  }
  write(path.join(local, 'private/config/web-runtime-bootstrap.php'), options.stub ? '<?php /* empty stub */' : bootstrap);
  write(path.join(local, 'private/config/runtime-secrets.ini'), options.invalidIni ? 'SIF_ENV="unterminated\n' : syntheticIni, 0o600);
  if (!options.absentUserIni) write(path.join(local, 'public/.user.ini'), userIni.replaceAll(prefix, remote));
  if (options.nestedOverride) write(path.join(local, 'public/ajax/.user.ini'), 'auto_prepend_file=""\n');
  if (options.otherPrepend) {
    write(path.join(local, 'private/other.php'), '<?php /* different prepend */');
    write(path.join(local, 'public/.user.ini'), `auto_prepend_file="${remote}/private/other.php"\n`);
  }
  cases.push({name, remote, script:'dev-runtime-status.php', method:'GET', host:'web-dev.prisma.cat', filename:'.user.ini',
    documentRoot:remote + '/public', query:'', environment:{}, ...options});
};
let containerId, checks = 0;
const check = (condition, message) => {assert.ok(condition, message); checks++;};
try {
  fixture('ready');
  fixture('disabled-user-ini', {filename:''});
  fixture('different-user-ini-name', {filename:'.hosting.ini'});
  fixture('absent-user-ini', {absentUserIni:true});
  fixture('nested-override', {nestedOverride:true});
  fixture('other-prepend', {otherPrepend:true});
  fixture('stub-bootstrap', {stub:true});
  fixture('wrong-root', {filename:'', documentRoot:'/fixture/wrong-root/htdocs'});
  fixture('wrong-host', {filename:'', host:'www.prisma.cat'});
  fixture('post-denied', {filename:'', method:'POST'});
  fixture('query-ignored', {filename:'', query:'load=1&path=/etc/passwd&token=QUERY_NOT_PUBLIC'});
  fixture('unreadable-ini', {filename:'', unreadableIni:true});
  fixture('invalid-ini', {invalidIni:true});
  fixture('wrong-process-env', {environment:{SIF_ENV:'production'}});
  fixture('bootstrap-as-diagnostic', {filename:'', wrongPublicFile:true});
  cases.push({...cases.at(-1), name:'same-layout-preflight-without-env', script:'dev-course-preflight.php'});
  write(path.join(temp, 'cases.json'), JSON.stringify(cases));
  write(path.join(temp, 'driver.php'), `<?php
$results = [];
foreach (json_decode(file_get_contents('/fixture/cases.json'), true, 512, JSON_THROW_ON_ERROR) as $case) {
    $file = $case['remote'] . '/public/ajax/' . $case['script'];
    if (!empty($case['unreadableIni'])) chmod($case['remote'] . '/private/config/runtime-secrets.ini', 0);
    $env = ['PATH'=>'/usr/local/bin:/usr/bin:/bin', 'REDIRECT_STATUS'=>'1',
        'REQUEST_METHOD'=>$case['method'], 'SERVER_PROTOCOL'=>'HTTP/1.1', 'SERVER_NAME'=>$case['host'],
        'SERVER_PORT'=>'443', 'HTTPS'=>'on', 'GATEWAY_INTERFACE'=>'CGI/1.1',
        'HTTP_HOST'=>$case['host'], 'DOCUMENT_ROOT'=>$case['documentRoot'],
        'SCRIPT_FILENAME'=>$file, 'SCRIPT_NAME'=>'/ajax/' . $case['script'],
        'REQUEST_URI'=>'/ajax/' . $case['script'], 'QUERY_STRING'=>$case['query'], 'CONTENT_LENGTH'=>'0'];
    foreach ($case['environment'] as $key=>$value) $env[$key] = $value;
    $command = [${JSON.stringify(phpCgi)}, '-d', 'cgi.force_redirect=0',
        '-d', 'user_ini.filename=' . $case['filename'], '-d', 'user_ini.cache_ttl=0',
        '-d', 'display_errors=1', '-d', 'log_errors=1', '-d', 'error_log=/dev/stderr', '-d', 'expose_php=0'];
    $process = proc_open($command, [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']], $pipes, dirname($file), $env);
    if (!is_resource($process)) throw new RuntimeException('SYNTHETIC_CGI_UNAVAILABLE');
    fclose($pipes[0]); $stdout=stream_get_contents($pipes[1]); $stderr=stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]); $exit=proc_close($process);
    $results[]=['name'=>$case['name'], 'stdout'=>$stdout, 'stderr'=>$stderr, 'exit'=>$exit];
}
echo json_encode($results, JSON_THROW_ON_ERROR);
`);
  const created = docker(['create','--network','none','--cap-drop','ALL','--security-opt','no-new-privileges',
    '--user', `${process.getuid()}:${process.getgid()}`, image,'php','/fixture/driver.php']);
  assert.equal(created.status, 0, created.stderr);
  containerId = created.stdout.trim(); assert.match(containerId, /^[a-f0-9]{64}$/);
  const copied = docker(['cp',temp + '/.',containerId + ':/fixture']); assert.equal(copied.status, 0, copied.stderr);
  const result = docker(['start','--attach',containerId]); assert.equal(result.status, 0, result.stderr);
  const raw = JSON.parse(result.stdout);
  check(raw.length === cases.length, 'All CGI requests completed');
  const responses = new Map(raw.map(r => {
    const [headers, ...rest] = r.stdout.split(/\r?\n\r?\n/);
    return [r.name, {...r, headers, body:rest.join('\n\n'), status:Number(/^Status:\s+(\d+)/im.exec(headers)?.[1] || 200)}];
  }));
  for (const r of responses.values()) {
    check(r.stderr === '', `${r.name}: no warnings with display_errors and log_errors enabled`);
    for (const marker of [values.WEB_DB_HOST,values.WEB_DB_USER,values.WEB_DB_PASSWORD,
      values.WEB_DEV_PREFLIGHT_TOKEN,'QUERY_NOT_PUBLIC','/fixture/','/furanet/','/etc/passwd']) {
      check(!r.stdout.includes(marker), `${r.name}: no secret, request or private path disclosure`);
    }
    if (r.status === 200) {
      check(/Cache-Control: no-store, private, max-age=0/i.test(r.headers), `${r.name}: no cache`);
      const j=JSON.parse(r.body);
      check(j.diagnostic_revision === 'WEB_DEV_RUNTIME_STATUS_V2', `${r.name}: identify the delivered diagnostic`);
      check(j.php_sapi === 'cgi-fcgi', `${r.name}: actual CGI SAPI`);
      check(Object.values(j.required_variables_present).every(v=>typeof v === 'boolean'), `${r.name}: presence only`);
      check(Object.values(j.diagnostic_effects).every(v=>v===false), `${r.name}: diagnostic does not activate anything`);
    }
  }
  const json = name => JSON.parse(responses.get(name).body);
  for (const name of ['disabled-user-ini','different-user-ini-name','absent-user-ini','nested-override','query-ignored','unreadable-ini']) {
    check(json(name).state === 'PREPEND_NOT_EFFECTIVE', `${name}: correctly diagnoses no effective prepend`);
    check(Object.values(json(name).required_variables_present).every(v=>v===false), `${name}: no INI load via diagnostic`);
  }
  check(json('ready').state === 'READY_FOR_PREFLIGHT', 'Actual .user.ini discovers actual bootstrap before diagnostic');
  check(json('ready').bootstrap_matches_reviewed_source, 'Reviewed bootstrap source identified');
  check(json('ready').bootstrap_was_included, 'Bootstrap execution observed');
  check(Object.values(json('ready').required_variables_present).every(v=>v===true), 'Seven synthetic variables present');
  check(json('disabled-user-ini').public_user_ini_exists && !json('disabled-user-ini').user_ini_enabled,
    'Correct file can exist while PHP disables per-directory INI');
  check(!json('different-user-ini-name').user_ini_filename_is_default, 'Different configured user INI filename detected');
  check(!json('absent-user-ini').public_user_ini_exists, 'Missing public file distinguished');
  check(json('nested-override').ajax_user_ini_exists, 'Nested override presence observed');
  check(json('other-prepend').state === 'DIFFERENT_PREPEND_CONFIGURED', 'Existing other prepend preserved');
  check(json('stub-bootstrap').state === 'BOOTSTRAP_DID_NOT_INITIALIZE_ENV', 'Empty stub distinguished from missing prepend');
  check(!json('stub-bootstrap').bootstrap_matches_reviewed_source, 'Wrong bootstrap content detected');
  check(json('wrong-root').state === 'DOCUMENT_ROOT_MISMATCH', 'Wrong real DocumentRoot detected');
  check(!json('unreadable-ini').private_ini_readable, 'Unreadable INI detected without reading contents');
  check(responses.get('wrong-host').status === 404 && responses.get('wrong-host').body === 'Not found', 'DEV host boundary');
  check(responses.get('post-denied').status === 405, 'GET only');
  for (const name of ['invalid-ini','wrong-process-env']) {
    check(responses.get(name).status === 503, `${name}: actual bootstrap fails before diagnostic`);
    check(/X-Prisma-Runtime-Error: WEB_RUNTIME_/i.test(responses.get(name).headers), `${name}: bounded existing diagnostic header`);
  }
  check(responses.get('bootstrap-as-diagnostic').status === 503
    && /X-Prisma-Runtime-Error: WEB_RUNTIME_LAYOUT_INVALID/i.test(responses.get('bootstrap-as-diagnostic').headers),
    'Reproduce actual misdelivery: public bootstrap is rejected before opening the INI');
  check(responses.get('same-layout-preflight-without-env').status === 404
    && responses.get('same-layout-preflight-without-env').body === 'Not found',
    'Public bootstrap LAYOUT_INVALID alongside preflight404 does not establish any active prepend');
  console.log(JSON.stringify({ok:true,scope:'ACTUAL_WEB_RUNTIME_DIAGNOSTIC_CGI_NO_DB',checks,requests:raw.length,
    diagnosticSha256:crypto.createHash('sha256').update(diagnostic).digest('hex'),
    bootstrapSha256:crypto.createHash('sha256').update(bootstrap).digest('hex'),
    image,network:'none',hostingVerified:false,realSecretsRead:false,realDatabase:false,smtp:false},null,2));
} finally {
  if (containerId) docker(['rm','--force',containerId]);
  fs.rmSync(temp,{recursive:true,force:true});
}
