'use strict';
// Extract and execute the real retry functions in a synthetic AJAX/DOM harness.
const fs = require('node:fs');
const path = require('node:path');
function run(source) {
    new Function(source);
    const start = source.indexOf('function giftReviewBlocksNavigation()');
    const end = source.indexOf('function removeEvents()', start);
    if (start < 0 || end <= start) throw Error('retry functions not found');
    const click = source.indexOf('if (retryPendingGiftSubmission()) return;');
    const validation = source.indexOf("documentacio = ''; // The typed validator reads the live DOM below.", click);
    if (click < 0 || validation < click) throw Error('replay must precede live validation');
    const payload = source.slice(source.indexOf('const payload = Object.freeze({'), start);
    for (const field of ['dni:', 'tipus_document:', 'pais_emissor_document:', 'paisDomicili:', 'mailing:', 'codiRegal:', 'edicio:']) {
        if (!payload.includes(field)) throw Error('missing frozen field: ' + field);
    }
    const reset = source.slice(source.indexOf('function resetGiftState()'), source.indexOf('function giftNavigationError()'));
    if (!reset.includes('giftPendingSubmission = null;')) throw Error('page state not cleared');
    if (!source.includes('giftNavigation || giftSubmitting || giftReviewBlocksNavigation()')) throw Error('navigation guard missing');
    return new Function(source.slice(start, end) + cases)();
}
const cases = `
let giftPendingSubmission = null, giftView = 4, giftSubmitting = false, giftSending = false;
let requests = [], messages = [], redirects = [], accept = true, confirms = 0, passed = 0;
const PrismaPay = {webUrl:()=> '/', url:p=>p};
const window = {confirm(){confirms++;return accept;},location:{replace:p=>redirects.push(p)}};
function $(){return {modal(){}};} $.ajax = o=>requests.push(o);
function mostrarModalError(m){messages.push(m);}
function resetGiftState(){giftPendingSubmission=null;giftView++;giftSubmitting=false;giftSending=false;}
function check(ok,label){if(!ok)throw Error(label);passed++;}
function setup(){giftPendingSubmission=null;giftView=4;giftSubmitting=true;giftSending=true;requests=[];messages=[];redirects=[];accept=true;confirms=0;}
const original = Object.freeze({dni:'P123',tipus_document:'PASSPORT',pais_emissor_document:'FR',mailing:'no',edicio:'5'});
function error(status,code){return {status,getResponseHeader:()=>code||null};}
setup(); sendGiftRedemptionPayload(original,giftView); requests[0].error(error(503));
check(giftPendingSubmission.payload===original && !giftSubmitting && !giftSending,'503 retains exact payload');
check(giftReviewBlocksNavigation(),'pending blocks changing course');
accept=false;check(retryPendingGiftSubmission() && requests.length===1,'cancelled retry sends nothing');
accept=true;check(retryPendingGiftSubmission() && requests[1].data===original && giftSubmitting && giftSending,'confirmed retry uses original typed payload');
requests[1].error(error(0));check(giftPendingSubmission.payload===original,'network retry preserves original');
retryPendingGiftSubmission();requests[2].error(error(409));
check(giftPendingSubmission.reviewRequired && !('payload' in giftPendingSubmission),'409 after uncertainty clears payload');
check(retryPendingGiftSubmission() && requests.length===3 && giftReviewBlocksNavigation(),'review blocks further POST and navigation');
setup();sendGiftRedemptionPayload(original,giftView);requests[0].error(error(409));
check(giftPendingSubmission===null && messages[0].includes('Revisa el formulari'),'initial 409 generic');
setup();sendGiftRedemptionPayload(original,giftView);requests[0].error(error(422,'UC087_LEGACY_STUDENT_ACCOUNT_OUT_OF_RANGE'));
check(giftPendingSubmission===null && messages[0].includes('capacitat numèrica'),'UC087 first 422 preserved');
setup();sendGiftRedemptionPayload(original,giftView);requests[0].success('<html>unexpected</html>');
check(giftPendingSubmission.payload===original && !messages[0].includes('<html>unexpected'),'unexpected response kept private');
retryPendingGiftSubmission();requests[1].error(error(422));
check(giftPendingSubmission.reviewRequired && !('payload' in giftPendingSubmission),'replay 422 requires review');
setup();sendGiftRedemptionPayload(original,giftView);requests[0].error(error(500));retryPendingGiftSubmission();requests[1].success('giftconf2.ab_C-123');
check(giftPendingSubmission===null && redirects[0]==='/bescanvia/confirmacio/#giftconf2.ab_C-123','confirmed token resets state');
setup();sendGiftRedemptionPayload(original,giftView);resetGiftState();requests[0].error(error(503));
check(giftPendingSubmission===null && messages.length===0,'stale error ignored after page reset');
setup();sendGiftRedemptionPayload(original,giftView);resetGiftState();requests[0].success('giftconf2.ab');
check(redirects.length===0,'stale success ignored');
return passed;
`;
if (require.main === module) {
    const root = path.resolve(__dirname, '../..');
    const web = fs.readFileSync(path.join(root,'web/public/js1619773569/mostrarBescanvia.min.js'),'utf8');
    const pay = fs.readFileSync(path.join(root,'sif/private/checkout-release/js1619773569/mostrarBescanvia.min.js'),'utf8');
    if (web !== pay) throw Error('WEB/PAY mismatch');
    console.log('PASS',run(web)+run(pay),'assertions');
}
module.exports = {run};
