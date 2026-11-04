#!/usr/bin/env node
'use strict';
// Test the actual release gate on real candidate sources and synthetic mutations.
const assert=require('node:assert/strict');
const {audit,canonicalSources,routes}=require('./group-personal-data-transport-release-guard.cjs');
const source=canonicalSources();
const positive=audit(source);
assert.equal(positive.ok,true,JSON.stringify(positive.errors));
let checks=1;
function mustReject(label,change,pattern) {
  const src={...source,handlers:{...source.handlers}};
  change(src);
  const actual=audit(src);
  assert.equal(actual.ok,false,label+' unexpectedly accepted');
  assert.ok(actual.errors.some(e=>pattern.test(e)),label+' did not reject for the expected reason: '+actual.errors);
  checks++;
}
mustReject('GET on contact preview',s=>{
  s.js=s.js.replace('url: "/ajax/'+routes[1]+'",\n\t\t\tmethod: "POST"',
                     'url: "/ajax/'+routes[1]+'",\n\t\t\tmethod: "GET"');
},/GROUP_PERSONAL_FIELDS_ON_GET_OR_NONPOST/);
mustReject('missing form csrf',s=>{
  const field='csrf_token: grupFormCsrf';
  s.js=s.js.replace(field,'csrf_token: ""');
},/GROUP_BROWSER_POST_CSRF_MISSING/);
mustReject('GET direct PHP PII',s=>{
  s.handlers[routes[2]]+="\n$unsafe = $_GET['dni'];\n";
},/GROUP_PII_READ_FROM_QUERY_STRING/);
mustReject('missing same-origin validator',s=>{
  s.helper=s.helper.replace('PublicWebMutationAuthorization::assertSameOriginAjax()','/* removed */');
},/GROUP_TRANSPORT_CSRF_OR_ORIGIN_CHECK_MISSING/);
mustReject('missing server session binding',s=>{
  s.helper=s.helper.replace('hash_equals(','not_a_hash_check(');
},/GROUP_TRANSPORT_CSRF_OR_ORIGIN_CHECK_MISSING/);
mustReject('email in public GET',s=>{
  s.js=s.js.replace('val: "1"','val: emailPersonaContacte');
},/GROUP_EMAIL_USED_AS_UNNECESSARY_GET_SENTINEL/);
mustReject('legacy newsletter GET in this page',s=>{
  s.js=s.js.replace('url: "/ajax/mailingNou.php",\n\t\t\t\t\tdata:', 'url: "/ajax/mailingNou.php",\n\t\t\t\t\tdata:')
    .replace('method: "POST",\n\t\t\t\t\tdataType: "html"','method: "GET",\n\t\t\t\t\tdataType: "html"');
},/GROUP_EMAIL_TRANSMITTED_USING_GET/);
mustReject('no initial CSRF issuance',s=>{
  s.initial=s.initial.replace('Uc118GroupFormTransport::issueToken()','false');
},/INITIAL_GROUP_CSRF_TOKEN_NOT_ISSUED/);
mustReject('newsletter backend accepts mutating GET',s=>{
  s.mailing=s.mailing.replace("!== 'POST'", "!== 'GET'");
},/GROUP_NEWSLETTER_POST_BACKEND_NOT_SUPPORTED/);
mustReject('newsletter missing confirmation dependency guard',s=>{
  s.mailing=s.mailing.replace('NewsletterSubmissionRequest::dependencyStatus()', '[]');
},/GROUP_NEWSLETTER_UNAVAILABLE_CONFIRMATION_MUST_FAIL_BEFORE_WRITES/);
console.log(JSON.stringify({ok:true,tests:checks,scope:'UC118_GROUP_PREVIEW_RELEASE_GATE_SYNTHETIC_NO_DB'}));
