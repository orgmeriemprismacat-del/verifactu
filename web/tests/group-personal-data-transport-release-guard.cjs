#!/usr/bin/env node
'use strict';
const {sourcePath} = require('./support/source-tree.cjs');
// Static release contract for UC118 public WEB GRUP previews.
// Does not execute HTTP, DB, application PHP, notifications or payments.
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '../..');
const routes = [
  'mostrar_formulari_inscripcions_grup.php',
  'mostrar_formulari_dades_contacte.php',
  'mostra_dades_curs_i_grup.php'
];
const grab = file => fs.readFileSync(sourcePath(path.join(root,file)),'utf8');
function requestBlock(js, endpoint) {
  const target = 'url: "/ajax/' + endpoint + '"';
  const start = js.indexOf(target);
  if (start < 0) return '';
  const end = js.indexOf('});', start);
  return js.slice(start,end >= 0 ? end + 3 : start+1700);
}
function audit(sources) {
  const {js,initial,helper,mailing,handlers} = sources;
  const errors = [];
  const flag = (test,message) => {if (!test) errors.push(message);};
  flag(initial.includes('Uc118GroupFormTransport::issueToken()')
    && initial.includes('grup-form-preview-csrf'),
    'INITIAL_GROUP_CSRF_TOKEN_NOT_ISSUED');
  flag(js.includes("$('#contingut #grup-form-preview-csrf').val()")
    && js.includes('grupFormCsrf'),
    'GROUP_BROWSER_SESSION_CSRF_NOT_CONSUMED');
  flag(helper.includes('PublicWebMutationAuthorization::assertSameOriginAjax()')
    && /\bhash_equals\s*\(/.test(helper) && helper.includes('session_status()')
    && helper.includes('$_GET') && helper.includes('validPayload('),
    'GROUP_TRANSPORT_CSRF_OR_ORIGIN_CHECK_MISSING');
  flag(mailing.includes("!== 'POST'")
    && mailing.includes('PublicWebMutationAuthorization::assertSameOriginAjax()')
    && mailing.includes('NewsletterSubmissionRequest::email($_POST, $_GET)'),
    'GROUP_NEWSLETTER_POST_BACKEND_NOT_SUPPORTED');
  flag(mailing.includes('NewsletterSubmissionRequest::dependencyStatus()')
    && mailing.includes("!$newsletterDependency['available']")
    && mailing.indexOf('NewsletterSubmissionRequest::dependencyStatus()')
      < mailing.indexOf("PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php')"),
    'GROUP_NEWSLETTER_UNAVAILABLE_CONFIRMATION_MUST_FAIL_BEFORE_WRITES');

  for (const route of routes) {
    const block=requestBlock(js,route);
    const php=handlers[route]||'';
    flag(block.includes('url: "/ajax/'+route+'"')
      && /method\s*:\s*["']POST["']/.test(block),
      'GROUP_PERSONAL_FIELDS_ON_GET_OR_NONPOST: '+route);
    flag(/csrf_token\s*:\s*grupFormCsrf/.test(block),
      'GROUP_BROWSER_POST_CSRF_MISSING: '+route);
    flag(php.includes('Uc118GroupFormTransport::authorizePreview('),
      'GROUP_ENDPOINT_WITHOUT_SHARED_SESSION_POST_GUARD: '+route);
    flag(!/\$_GET\s*\[\s*['"](?:nom|nomCentre|cognoms|dni|telefon|email|adreca|cp|poblacio|poble)['"]\s*\]/.test(php),
      'GROUP_PII_READ_FROM_QUERY_STRING: '+route);
    if (route === routes[0]) {
      flag(!/\b(?:nom|cognoms|dni|telefon|email|adreca|cp|nomCentre|poble)\s*\:\s*(?:nomPersonaContacte|cognomsPersonaContacte|dniPersonaContacte|telefonPersonaContacte|emailPersonaContacte|adrecaPersonaContacte|cpPersonaContacte|nomCentreContacte|poblacioPersonaContacte)/.test(block),
        'GROUP_STEP_2_EXPOSES_UNUSED_PERSONAL_FIELDS');
    }
  }
  for (const endpoint of ['enviamentPubli.php','mailingNou.php']) {
    flag(/method\s*:\s*["']POST["']/.test(requestBlock(js,endpoint)),
      'GROUP_EMAIL_TRANSMITTED_USING_GET: '+endpoint);
  }
  const sourceBlock=requestBlock(js,'comHasConegutPrisma.php');
  flag(!sourceBlock.includes('emailPersonaContacte')
    && /val\s*:\s*["']1["']/.test(sourceBlock),
    'GROUP_EMAIL_USED_AS_UNNECESSARY_GET_SENTINEL');
  return {ok:errors.length===0,errors,checkedRoutes:routes.length,
    scope:'OFFLINE_WEB_GROUP_PRIVACY_NOT_E2E',
    legacyNewsletterGetStillSupportedOutsideGroup:false,
    deploymentAuthorized:false,readyToActivate:false};
}
function canonicalSources() {
  return {
    js:grab('web/public/js1619773569/mostrarDescompteGrup.min.js'),
    initial:grab('web/public/ajax/mostrar_pagina_descompte_grup.php'),
    helper:grab('web/app/inc/Uc118GroupFormTransport.php'),
    mailing:grab('web/public/ajax/mailingNou.php'),
    handlers:Object.fromEntries(routes.map(p=>[p,grab('web/public/ajax/'+p)]))
  };
}
if (require.main===module) {
  const result=audit(canonicalSources());
  console.log(JSON.stringify(result));
  if (!result.ok) process.exitCode=1;
}
module.exports={audit,canonicalSources,requestBlock,routes};
