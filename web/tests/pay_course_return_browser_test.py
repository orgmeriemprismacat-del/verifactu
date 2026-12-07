"""Chromium offline: genuine cookies/navigation/fetch, real PHP controllers, synthetic SIF.
Requires Python Playwright and Chromium. Does not install dependencies or access the network.
"""
import http.client
import json
import os
from pathlib import Path
import subprocess
from urllib.parse import urlsplit, parse_qs, quote
from playwright.sync_api import sync_playwright

ROOT = Path(__file__).resolve().parents[2]
proc = subprocess.Popen(['node', str(ROOT/'web/tests/pay_course_return_http_test.cjs')],
    stdin=subprocess.PIPE, stdout=subprocess.PIPE, stderr=subprocess.PIPE, text=True,
    env={**os.environ, 'PAY_RETURN_BROWSER_HANDOFF': '1'})
checks = 0
try:
    first = json.loads(proc.stdout.readline())
    assert first['ok']
    handoff = json.loads(proc.stdout.readline())
    fixture = Path(handoff['fixture'])
    requests = []
    with sync_playwright() as p:
        browser = p.chromium.launch(executable_path=os.environ.get('PAY_CHROMIUM_PATH','/usr/bin/chromium'),
            headless=True, args=['--no-sandbox'])
        context = browser.new_context()
        # Header/footer/vendor presentation is not part of this browser fixture.
        context.add_init_script("window.$ = function(){return {append:function(){}}};")
        def intercept(route):
            req = route.request
            url = urlsplit(req.url)
            headers = req.all_headers()
            requests.append((req.method, req.url, dict(headers)))
            if url.netloc == 'bank.example.invalid':
                back = parse_qs(url.query)['back'][0]
                assert back.startswith('https://pay-dev.prisma.cat/respostaKoPagamentAutomatic.php?view=')
                route.fulfill(status=302, headers={'Location':back}, body='')
                return
            assert url.netloc in ['pay-dev.prisma.cat','web-dev.prisma.cat'], req.url
            if url.path == '/fixture-form':
                second = parse_qs(url.query).get('which',['first'])[0]
                assert second in ['first','second']
                route.fulfill(content_type='text/html', headers={'Referrer-Policy':'no-referrer'},
                    body=f'<form method="post" action="/efectPagAuto/"><input name="fixture" value="{second}"><button>Preparar prova</button></form>')
                return
            if url.path.endswith('.js'):
                file = ROOT/'web/js1619773569'/Path(url.path).name
                contents = file.read_text() if file.name in ['pay-course-return.js','pay-browser-privacy.js'] else ''
                route.fulfill(content_type='text/javascript',body=contents)
                return
            if url.path.endswith(('.css','.ico','.png')):
                route.fulfill(status=200,body='')
                return
            connection = http.client.HTTPConnection('127.0.0.1',handoff['port'],timeout=5)
            headers['host'] = 'pay-dev.prisma.cat'
            headers.pop('content-length', None)
            connection.request(req.method,url.path+('?' + url.query if url.query else ''),body=req.post_data or '',headers=headers)
            response = connection.getresponse()
            data = response.read()
            response_headers = {k:v for k,v in response.getheaders() if k.lower() not in ['content-length','transfer-encoding','connection']}
            route.fulfill(status=response.status,headers=response_headers,body=data)
            connection.close()
        context.route('**/*',intercept)
        page=context.new_page()
        page.goto('https://pay-dev.prisma.cat/fixture-form')
        page.get_by_role('button',name='Preparar prova').click()
        page.wait_for_url('**/efectPagAuto/')
        assert 'No podem preparar' not in page.content(), page.content()
        import base64
        params=json.loads(base64.b64decode(page.locator('[name=Ds_MerchantParameters]').get_attribute('value')))
        back=params['DS_MERCHANT_URLKO']
        view=parse_qs(urlsplit(back).query)['view'][0]
        posts=[h for method,url,h in requests if method=='POST' and '/efectPagAuto/' in url]
        assert posts[-1].get('origin')=='null'
        assert posts[-1].get('sec-fetch-site')=='same-origin'
        checks+=2
        cookies=context.cookies('https://pay-dev.prisma.cat')
        cookie=next(c for c in cookies if c['name']=='PRISMA_PAY_RETURN')
        assert cookie['httpOnly'] and cookie['secure'] and cookie['sameSite']=='Strict'
        checks+=1
        (fixture/'state').write_text('PENDING')
        page.goto('https://bank.example.invalid/bounce?back='+quote(back,safe=''))
        page.wait_for_function("document.querySelector('#pay-course-return-status').getAttribute('data-payment-status')==='PENDING'")
        assert 'Estem confirmant el teu pagament' in page.locator('#pay-course-return-status h1').inner_text()
        checks+=1
        nav=[h for method,url,h in requests if url==back and method=='GET'][-1]
        ajax=[h for method,url,h in requests if '/ajax/consultar_estat' in url][-1]
        assert 'PRISMA_PAY_RETURN=' not in nav.get('cookie','')
        assert 'PRISMA_PAY_RETURN=' in ajax.get('cookie','')
        checks+=2
        (fixture/'state').write_text('PROCESSING')
        page.wait_for_function("document.querySelector('#pay-course-return-status').getAttribute('data-payment-status')==='PROCESSING'",timeout=10000)
        (fixture/'state').write_text('CONFIRMED')
        page.wait_for_function("document.querySelector('#pay-course-return-status h1').textContent.includes('confirmat')",timeout=10000)
        assert 'Hem confirmat el cobrament d’aquest pagament' in page.locator('#pay-course-return-status').inner_text()
        assert 'Rebràs un correu de confirmació del pagament. Pot trigar aproximadament 5 minuts a arribar.' in page.locator('#pay-course-return-status').inner_text()
        assert 'La factura i el correu de confirmació es gestionen per separat' not in page.locator('#pay-course-return-status').inner_text()
        assert 'PII_CANARY' not in page.content()
        checks+=4
        count=len([r for r in requests if r[0]=='POST'])
        page.reload()
        page.wait_for_function("document.querySelector('#pay-course-return-status h1').textContent.includes('confirmat')")
        assert len([r for r in requests if r[0]=='POST'])==count
        assert parse_qs(urlsplit(page.url).query)['view']==[view]
        checks+=2
        # A second browser tab keeps its own selector; the first keeps the earlier one.
        tab=context.new_page();tab.goto('https://pay-dev.prisma.cat/fixture-form?which=second')
        tab.get_by_role('button',name='Preparar prova').click();tab.wait_for_url('**/efectPagAuto/')
        other=json.loads(base64.b64decode(tab.locator('[name=Ds_MerchantParameters]').get_attribute('value')))
        assert other['DS_MERCHANT_URLKO']!=back
        tab.goto(other['DS_MERCHANT_URLKO'])
        tab.wait_for_function("document.querySelector('#pay-course-return-status h1').textContent.includes('confirmat')")
        page.reload();page.wait_for_function("document.querySelector('#pay-course-return-status h1').textContent.includes('confirmat')")
        assert json.loads((fixture/'reads.log').read_text().strip().splitlines()[-1])['ds_order']=='1234First'
        checks+=2
        context.clear_cookies()
        count=len((fixture/'reads.log').read_text().splitlines())
        page.reload()
        page.wait_for_function("document.querySelector('#pay-course-return-status h1').textContent.includes('no disponible')")
        assert len((fixture/'reads.log').read_text().splitlines())==count
        assert page.locator('#pay-course-return-status button').is_hidden()
        checks+=2
        browser.close()
    print(json.dumps({'ok':True,'checks':checks,'browser':'Chromium','external_network':False,'synthetic_sif':True}))
finally:
    if proc.poll() is None:
        proc.stdin.write('done\n');proc.stdin.flush()
        try:proc.wait(timeout=5)
        except subprocess.TimeoutExpired:proc.kill();proc.wait()
