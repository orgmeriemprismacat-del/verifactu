"""Local PHP/MySQL fixture only; never points at hosting or uses real credentials."""
import hashlib, hmac, http.client, json, os, pathlib, subprocess, time
work = pathlib.Path(os.environ['PRISMA_NOTIFICATION_TEST_WORK'])
fixture = json.loads((work/'fixture.json').read_text())
checks = 0

def check(ok, why):
    global checks
    if not ok:
        raise AssertionError(why)
    checks += 1

def request(method='GET', path='/ajax/notificacions.php', actor='reader', payload=None, headers=None, host='intranet-dev.prisma.cat'):
    hdr = {'Host':host, 'Accept':'application/json'}
    if actor:
        hdr['Cookie'] = 'PRISMA_INTRA_DEV_SESSION='+fixture['sessions'][actor]
    if payload is not None:
        hdr['Content-Type'] = 'application/json'
        if not isinstance(payload,str): payload=json.dumps(payload,separators=(',',':'))
    hdr.update(headers or {})
    conn=http.client.HTTPConnection('127.0.0.1',18869,timeout=10)
    conn.request(method,path,body=payload,headers=hdr)
    res=conn.getresponse(); body=res.read(); status=res.status;conn.close()
    return status,json.loads(body) if body else None

check(request(actor=None)[0]==401,'no session denied')
status,data=request();check(status==200 and data['ok'],'current role granted')
check(data['unread_total']==36 and len(data['notifications'])==30,'first page and unread count')
check(fixture['other_id'] not in [x['id'] for x in data['notifications']],'private recipient excluded')
check(len(data['csrf_token'])==64,'CSRF generated')
check(request(actor='other')[0]==403,'different role denied despite assigned notice')
check(request(actor='expired')[0]==401,'expired DEV session denied')
check(request(method='DELETE')[0]==405,'unsupported method refused')
check(request(path='/ajax/notificacions.php?offset=-1')[0]==422,'invalid pagination refused')
status,more=request(path='/ajax/notificacions.php?offset=30&limit=30')
check(status==200 and len(more['notifications'])>0,'older notices reachable')
check(not set(x['id'] for x in data['notifications'])&set(x['id'] for x in more['notifications']),'pages do not overlap on stable dataset')
headers={'Origin':'https://intranet-dev.prisma.cat','X-Requested-With':'XMLHttpRequest'}
payload={'notification_id':fixture['read_id'],'action':'read'}
check(request('POST',payload=payload,headers=headers)[0]==403,'missing CSRF refused')
headers['X-CSRF-Token']=data['csrf_token']
check(request('POST',payload=payload,headers={**headers,'Origin':'https://attacker.invalid'})[0]==403,'cross origin refused')
check(request('POST',payload={**payload,'notification_id':fixture['other_id']},headers=headers)[0]==404,'another user item cannot be mutated')
check(request('POST',payload=payload,headers=headers)[0]==200,'read persists')
check(request()[1]['unread_total']==35,'unread count decreases')
check(request('POST',payload=payload,headers=headers)[0]==200,'read replay accepted')
check(request()[1]['unread_total']==35,'read replay cannot double-decrement')

def feed(body=None,stamp=None):
    body=body or json.dumps({'stream':None,'offset':0,'limit':50},separators=(',',':'))
    stamp=str(stamp or int(time.time()))
    signed='prisma:dev:error-feed:v1\nPOST\n/ajax/errorNotificationsFeed.php\n'+stamp+'\n'+hashlib.sha256(body.encode()).hexdigest()
    signature=hmac.new(b'a'*64,signed.encode(),hashlib.sha256).hexdigest()
    return body, {'X-Error-Feed-Timestamp':stamp,'X-Error-Feed-Signature':signature}

body,auth=feed()
check(request('POST','/ajax/errorNotificationsFeed.php',None,body,{},'web-dev.prisma.cat')[0]==403,'unsigned WEB feed denied')
status,page=request('POST','/ajax/errorNotificationsFeed.php',None,body,auth,'web-dev.prisma.cat')
check(status==200 and len(page['events'])==1,'real WEB endpoint accepts signed feed')
check(set(page['events'][0])=={'code','event_id','severity','occurred_at'},'WEB feed exposes only minimized event')
old,oldauth=feed(stamp=int(time.time())-91)
check(request('POST','/ajax/errorNotificationsFeed.php',None,old,oldauth,'web-dev.prisma.cat')[0]==403,'stale HMAC refused')
check(request('POST','/ajax/errorNotificationsFeed.php',None,body,auth,'www.prisma.cat')[0]==404,'production host refused')
bad,badauth=feed('{"offset":"0","stream":null,"limit":50}')
check(request('POST','/ajax/errorNotificationsFeed.php',None,bad,badauth,'web-dev.prisma.cat')[0]==422,'signed invalid cursor refused')
check(request('POST','/ajax/errorNotificationsFeed.php',None,body+' ',auth,'web-dev.prisma.cat')[0]==403,'tampered body refused')

env={**os.environ,'PRISMA_NOTIFICATION_TEST_ALLOW_DATABASE':'1','PRISMA_NOTIFICATION_TEST_MYSQL_PORT':'13369'}
helper=pathlib.Path(__file__).parent/'notifications/http-fixture.php'
subprocess.run([os.environ['PHP_TEST_BINARY'],str(helper),'revoke'],check=True,env=env)
try: check(request()[0]==403,'real session bootstrap revokes stale role immediately')
finally: subprocess.run([os.environ['PHP_TEST_BINARY'],str(helper),'restore'],check=True,env=env)
print(f'PASS: {checks} HTTP/session/CSRF/HMAC checks (loopback fixture, TLS metadata simulated)')
