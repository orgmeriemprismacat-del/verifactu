'use strict';
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path'),vm=require('node:vm');
const root=path.resolve(__dirname,'../..');
for (const prefix of ['web/public','sif/private/checkout-release']) {
 const src=fs.readFileSync(path.join(root,prefix,'js1619773569/mostrarRegal.min.js'),'utf8');
 const start=src.indexOf('sendInsc.fail(function(jqXHR, textStatus, errorThrown) {');
 const end=src.indexOf('\n\t});',start);
 assert.ok(start>=0&&end>start);
 const cb=src.slice(start+'sendInsc.fail('.length,end)+'\n}';
 for(const [status,header,incident,expected] of [
  [503,'PAYMENT_ROUTE_NOT_READY','51c05acbca822af4','retryable'],
  [503,'PAYMENT_ROUTE_NOT_READY','<script>','unknown'],
  [503,'PAYMENT_ROUTE_NOT_READY','','unknown'],
  [409,'PAYMENT_ROUTE_NOT_READY','51c05acbca822af4','unknown'],
  [503,null,'51c05acbca822af4','unknown'],
  [503,'CARD_PREPARATION','51c05acbca822af4','retryable']
 ]){
  let result='';
  const context={jqXHR:{status,getResponseHeader(n){return n==='X-Prisma-Gift-Reservation-Error'?header:incident}},
    giftReservationRetryable(msg){result='retryable';assert.ok(!msg.includes('<script>'));if(header==='PAYMENT_ROUTE_NOT_READY')assert.match(msg,/No s’ha creat cap comanda.*51c05acbca822af4/)},
    giftReservationUnknown(){result='unknown'}};
  vm.runInNewContext('('+cb+')(jqXHR)',context);
  assert.equal(result,expected);
 }
}
console.log('PASS REGAL typed preflight only; ambiguous failure remains blocked, WEB/PAY');
