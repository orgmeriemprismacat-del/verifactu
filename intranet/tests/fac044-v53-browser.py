from pathlib import Path
import re,json,os
from playwright.sync_api import sync_playwright
base=Path(__file__).resolve().parents[1]
src=(base/'app/pages/gestio-devolucions.php').read_text()
markup = src[src.index('<div id="refund-workspace">'):src.index('</div>\n<?php\n$content')+6]
common=(base/'public/assets/css/general.min.css').read_text()+(base/'public/css/intra-dev-access.css').read_text()
style=(base/'public/css/gestio-devolucions.css').read_text()
js=(base/'public/js/gestio-devolucions.js').read_text()
# Test data confined to the browser's local document. Never submit to DEV.
row={'case_id':'11111111-1111-4111-8111-111111111111','reference':'QA TEST READ','student':'Prova de disseny','dni':'12345678Z','course':'Acompanyament educatiu','course_code':'2027CUR-00101','edition':'01/2027','origin':'Baixa','age_days':1,'version':1,'requested_cents':18000,'authorized_cents':18000,'confirmed_cents':0,'reserved_cents':18000,'state':'AUTHORIZED','manage':False,'decide':False,'invoices':[{'number':'A2026/2947','type':'F1','cents':18000}],'history':[],'charges':[{'reference':'QA-123','method':'REDSYS','owner':'Prova','cents':18000}],'enrollment_ids':[42]}
cases=[row,dict(row,case_id='22222222-2222-4222-8222-222222222222',reference='QA TEST WRITE',manage=True,decide=True),
       dict(row,case_id='33333333-3333-4333-8333-333333333333',reference='QA TEST DECISION WRITE',state='DECISION_REQUIRED',origin='Anul·lació de curs',authorized_cents=0,manage=True,decide=True,retention_preview_only=False),
       dict(row,case_id='44444444-4444-4444-8444-444444444444',reference='QA TEST DECISION READ',state='DECISION_REQUIRED',origin='Anul·lació de curs',authorized_cents=0,course='2027CUR-00101',course_display_name='Títol de l’edició original')]
for key,val in {'intake':'0','recovery':'0','transfer-recovery':'0','register':'1','reconcile':'1','invoices':'0','invoice-query':'1','invoice-document':'1','csrf':'a'*64}.items():
    markup=re.sub(r'data-'+key+r'="[^"]*"',f'data-{key}="{val}"',markup)
markup=markup.replace('<?= $payload ?>',json.dumps(cases)).replace('<?php if ($diagnostic !== \'\'): ?> Diagnòstic: <?= htmlspecialchars($diagnostic, ENT_QUOTES, \'UTF-8\') ?><?php endif; ?>','')
markup=re.sub(r'<\?.*?\?>','',markup,flags=re.S)
with sync_playwright() as pw:
    browser=pw.chromium.launch(executable_path=os.environ.get('CHROMIUM_BIN','/usr/bin/chromium'),headless=True,args=['--no-sandbox'])
    p=browser.new_page(viewport={'width':1365,'height':1000})
    requests=[]
    def deny(route):
        requests.append(route.request.url)
        route.abort()
    p.route('**/*',deny)
    p.set_content('<!doctype html><style>'+common+style+'</style><div class="intra-workspace">'+markup+'</div>')
    p.add_script_tag(content=js)
    assert p.locator('#rows tr').count()==4
    def open_case(ref):
        p.locator('#q').fill(ref)
        p.locator('#rows tr').first.click()
        assert p.locator('#modal').evaluate('(m)=>m.open')
    open_case('QA TEST READ')
    assert p.locator('#title').evaluate('(e)=>getComputedStyle(e).color')=='rgb(255, 255, 255)'
    assert p.locator('#proof').count()==0
    assert p.locator('#reviewReturn').is_disabled()
    assert p.locator('#returnForm').is_visible()
    assert p.locator('#redsys').is_disabled() and p.locator('#bank').is_disabled()
    assert p.locator('#returnRef').is_disabled()
    assert p.locator('#bar [data-command=incident]').is_disabled()
    assert p.locator('#bar [data-command=cancel_return]').is_disabled()
    for command in ['incident','cancel_return']:
        assert p.locator('#bar [data-command='+command+']').evaluate('(e)=>e.getBoundingClientRect().height')>=40
    assert p.locator('#title').inner_text()=='Acompanyament educatiu'
    assert 'només de consulta' in p.locator('#inside').inner_text()
    p.locator('#tabs button').nth(1).click()
    assert p.get_by_role('button',name='Veure factura').is_visible()
    assert p.locator('a[href*="/alumnes/factura/"]').count()==0
    p.locator('#close').click()
    open_case('QA TEST WRITE')
    assert p.locator('#redsys').is_enabled()
    p.locator('#returnRef').fill('REFERENCIA-DEV')
    p.locator('#redsys').click()
    assert p.locator('#returnRef').input_value()=='REFERENCIA-DEV'
    p.locator('#proof').set_input_files({'name':'test-not-a-receipt.pdf','mimeType':'application/pdf','buffer':b'UI test only'})
    assert p.locator('#reviewReturn').is_disabled()
    p.locator('#returnDay').fill('2026-12-01')
    assert p.locator('#reviewReturn').is_enabled()
    p.locator('#partial').click()
    assert p.locator('#reviewReturn').is_disabled()
    p.locator('#value').fill('180')
    assert p.locator('#reviewReturn').is_disabled()
    p.locator('#value').fill('72,50')
    p.locator('#partial').click()
    assert p.locator('#value').input_value()=='72,50'
    assert p.locator('#reviewReturn').is_enabled()
    p.locator('#bank').click()
    assert p.locator('#reviewReturn').is_disabled()
    p.locator('#returnRef').fill('UI-REF')
    assert p.locator('#reviewReturn').is_enabled()
    p.locator('#total').click()
    assert p.locator('#value').input_value()=='180.00'
    assert p.locator('#reviewReturn').is_enabled()
    assert p.locator('#bar [data-command=incident]').is_visible()
    assert p.locator('#bar [data-command=cancel_return]').is_visible()
    p.locator('#bar [data-command=cancel_return]').click()
    assert p.locator('#returnForm').is_hidden()
    assert p.locator('#reviewReturn').is_hidden()
    assert 'rectificativa ja emesa' in p.locator('#workflow').inner_text()
    p.locator('#backCase').click()
    assert p.locator('#returnForm').is_visible()
    assert p.locator('#reviewReturn').is_enabled()
    assert p.locator('#attached').inner_text()=='test-not-a-receipt.pdf'
    p.locator('#tabs button').nth(0).focus()
    p.keyboard.press('ArrowRight')
    assert p.locator('#refundTab1').get_attribute('aria-selected')=='true'
    assert p.locator('#barBack').is_visible()
    assert p.locator('#barActions').is_hidden()
    assert p.locator('#reviewReturn').is_hidden()
    assert p.get_by_role('button',name='Veure factura').is_visible()
    p.locator('#barBack').click()
    assert p.locator('#reviewReturn').is_visible()
    assert p.locator('#reviewReturn').is_enabled()
    if os.environ.get('FAC044_ARTIFACT_DIR'):
        p.screenshot(path=os.path.join(os.environ['FAC044_ARTIFACT_DIR'],'modal-desktop.png'))
    # Mobile invoice table scrolls within the modal without losing its headers.
    p.set_viewport_size({'width':390,'height':844})
    p.locator('#refundTab1').click()
    assert p.locator('.invoice-table th').first.is_visible()
    assert p.locator('.invoice-table').evaluate('(e)=>e.scrollWidth>e.clientWidth')
    assert p.locator('#modal').evaluate('(e)=>e.getBoundingClientRect().right<=innerWidth')
    p.locator('#barBack').click()
    if os.environ.get('FAC044_ARTIFACT_DIR'):
        p.screenshot(path=os.path.join(os.environ['FAC044_ARTIFACT_DIR'],'modal-mobile.png'))
    p.set_viewport_size({'width':1365,'height':1000})
    assert p.get_by_role('button',name='Indicar un problema').is_visible()
    assert p.get_by_role('button',name='Cancelar retorn').is_visible()
    # Do not submit a request or claim that the file is a verified receipt.
    p.locator('#close').click()
    open_case('QA TEST DECISION WRITE')
    assert p.locator('.decision-card-grid .decision-card').count()==3
    for label in ['Conservar els diners','Sol·licitar una devolució','Marcar canvi de curs']:
        assert p.get_by_role('button',name=label).is_enabled(),label
    assert p.get_by_role('link',name='Utilitzar diners en una altra inscripció').get_attribute('href')=='/alumnes/mostrar-alumne/#/12345678Z'
    if os.environ.get('FAC044_ARTIFACT_DIR'):
        p.screenshot(path=os.path.join(os.environ['FAC044_ARTIFACT_DIR'],'modal-decision.png'))
    p.locator('#close').click()
    open_case('QA TEST DECISION READ')
    assert p.locator('#title').inner_text()=='Títol de l’edició original'
    for command in ['authorize','retain','change_pending']:
        assert p.locator('#workflow [data-command='+command+']').is_disabled()
    p.locator('#close').click()
    p.locator('#q').fill('')
    assert p.locator('#q').evaluate('(e)=>e.getBoundingClientRect().bottom<document.getElementById("originFilter").getBoundingClientRect().top')
    if os.environ.get('FAC044_ARTIFACT_DIR'):
        p.screenshot(path=os.path.join(os.environ['FAC044_ARTIFACT_DIR'],'list-desktop.png'))
    assert requests==[],requests
    browser.close()
print('PASS Chromium real rendering: modal contrast, case-specific permissions, reference/upload form, incident/cancel/decision controls and invoice button; no HTTP write')
