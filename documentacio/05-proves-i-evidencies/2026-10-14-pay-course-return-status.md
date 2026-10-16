# Retorn CURS amb lectura de l'estat SIF — continuació de #881

## Tall, autorització i abast

Encàrrec de Meriem: «continua» després del lot de correcció WEB/PAY.
Base de treball: #881 a `3cf025873bb08b6b67919d6cb0a90dd850bcecf8`.
Main contrastat: `7cb5a00398477989263df7ad8bc51eb1a85dcbe8`.
AGENTS/protocol/registre i contracte WEB/PAY consultats en el lot anterior,
que es preserva. Aplicació tècnica de la consulta autoritativa i privadesa ja
exigides; cap nova regla fiscal ni autorització d'activació o desplegament.

**Abast executable: retorn del checkout canònic CURS.** No es reobre TALLER,
no s'adapten REGAL, PACK, GRUP, deute de baixa ni una altra via d'intenció.
Els retorns generals sense context continuen neutrals; no s'atribueix l'estat
de l'última compra a un altre canal. Els casos aparcats i la migració WEB
històrica es preserven.

## Traça real de la implementació

`pagina_efectuar_pagament_automatic.php`
→ autorització/confirmació fiscal existents
→ `SifRedsysCourseIntentClient::create` existent
→ `PayCourseReturnContext::remember` abans de l'HTML
→ URLOK/URLKO amb un selector públic aleatori de 128 bits
→ retorn net, sense camps del TPV
→ `pay-course-return.js`
→ GET `ajax/consultar_estat_pagament_curs.php`
→ sessió PAY + selector exactes
→ `PayCourseStatusClient` amb POST intern HMAC
→ **API existent** `sif/public/api/redsys/course-status.php`.

No hi ha un segon callback, worker, productor d'intencions, ledger o servei
fiscal. El POST intern és una consulta: l'autenticador SIF pot registrar el
nonce anti-replay; no és una ordre d'emissió o cobrament.

El navegador no rep `DS_ORDER`, `IDPAG`, UUID de factura/cobrament, dades
personals ni credencials a la resposta d'estat. El selector sol no autoritza
res: cal la sessió HttpOnly, Secure, host-only, SameSite=Strict del PAY correcte.
La sessió de retorn és separada de `PRISMA_BILLING`; es selecciona explícitament
la seva cookie, no l'ID d'una sessió que acaba de tancar el pas fiscal.

Paràmetres tècnics candidats: màxim 20 contextos vius per sessió, límit de
lectura de 24 hores sense pròrroga per GET, i sis consultes automàtiques amb
espera limitada. No són terminis d'autorització econòmica. La caducitat de
sessió/GC del hosting pot ser anterior i s'ha de qualificar. Sessió perduda,
selector aliè o context caducat: resposta 410, mai recuperació per «últim intent».
Una nova entrada del mateix intent reutilitza el selector; dues intencions tenen
selectors diferents. Aquesta correcció no modifica la cookie d'accés PACK.

## Errors, estat i document

- PENDING abans del callback; PROCESSING durant el processament; CONFIRMED
  només amb resultat canònic i els dos UUID terminals vàlids. La UI diu
  «cobrament d'aquest intent», no «curs completament pagat».
- REJECTED/REVIEW/CANCELLED són estats del servidor, no deduccions del nom
  de la pàgina OK/KO o de `Ds_Response` del navegador.
- KO amb resultat SIF confirmat mostra el resultat SIF. POST correlacionat
  al retorn fa 303 a GET: recarregar no reenvia el formulari de pagament.
  Els POST antics sense selector ni query mantenen la resposta neutra anterior.
- Timeout/503/JSON incorrecte/resposta d'una altra ordre no es converteixen
  en pagament rebutjat. Mostren indisponibilitat i només permeten reconsultar.
- Lectura sense sessió vàlida, origen incorrecte o mètode no permès falla
  abans del transport SIF. Cap renovació de token de checkout des del retorn.
- La disponibilitat del PDF és **NOT_CHECKED**. Aquesta API no ofereix l'estat
  del document: no s'inventa un PDF llest ni es duplica el front de documents.
- Referrer/no-store preservats. Només els dos retorns CURS conserven `view`
  de 32 hex; es retiren altres paràmetres. No s'amplia la CSP.

## Origin i limitació de la comprovació de navegador

La vinculació nova rebutja orígens aliens. Amb formularis que apliquen
`Referrer-Policy: no-referrer`, un navegador pot enviar `Origin: null`.
`PayCourseReturnContext::remember` només admet aquest cas quan
`Sec-Fetch-Site` és exactament `same-origin`, a més del host PAY i el POST
ja autoritzat pels passos fiscals previs. No accepta `null` sense aquesta
prova, ni `same-site` o `cross-site`. Les dues negatives/positives específiques
estan incloses en la bateria PHP. Això no modifica l'autenticació ni els
checks d'origen dels passos anteriors de facturació.

**Pendent preexistent:** els guards anteriors de confirmació fiscal i traspàs
legacy s'han de qualificar davant `Origin: null`; aquest increment no en
certifica la compatibilitat. El checkout de la prova HTTP utilitza dobles de
les dependències fiscals, no és el formulari complet de facturació en Chromium.

Referència tècnica: [MDN · Referrer-Policy i formularis POST](https://developer.mozilla.org/en-US/docs/Web/HTTP/Reference/Headers/Referrer-Policy).

## Dependències i coordinació

Les quatre dependències noves són explícites en `pay-web-dependencies.json`.
El router exposa només el nou GET de lectura i el JS; les dues classes són
privades. El generador existent incorpora un delta explícit PAY-only abans de
calcular el manifest de hashes. No copia aquests handlers al WEB públic ni
relaxa els inspectors. No s'ha executat el generador complet ni qualificat el
paquet íntegre: el snapshot de proves és selectiu.

#874 tracta el client que crea la intenció: no se'n copia ni s'edita el canvi.
#839 modifica el bloqueig d'entrada legacy a l'inici del checkout i els manifestos;
aquest lot afegeix la vinculació després de la intenció i les URL de retorn.
Cal conservar els dos increments en integrar. Cap feina de #835, #838, #841
o #875 es declara integrada per aquest lot; no se'n dupliquen els serveis.

## Proves realment executades

```sh
bash web/tests/run-pay-course-return.sh
```

PHP 8.4.24 CLI `-n`, Node 22.16.0, fonts base selectives amb hash Git verificat.

| Bateria | Resultat | Límits |
| --- | --- | --- |
| PHP: sessió/correlació/client/HMAC/entrades/respostes | 97 comprovacions PASS | Transport injectat; no BD/HTTP extern. |
| JS: pendent→processament→confirmat, KO, errors, recàrrega/bfcache, privadesa | 33 casos PASS | DOM/fetch/timers simulats; no navegador real. |
| HTTP loopback: checkout/retorn/endpoint PHP reals i cookies de sessió | 29 casos PASS | Dependències fiscals i cURL simulades; no firma bancària ni BD. |

La prova HTTP comprova el vincle dels dos URL Redsys, dues intencions, reús de
selector, lectura de l'ordre correcta, sessió aliena/perduda, origen/mètode,
303 de retorn, neteja de query, no filtració de dades i absència de noves
crides de creació d'intenció durant les lectures. No és un E2E financer.

### Intent de prova amb Chromium

S'ha preparat `web/tests/pay_course_return_browser_test.py` com a fixture
opcional per a un entorn de navegador autoritzat, amb tots els serveis
substituïts per dades locals. **L'intent en aquest entorn ha estat bloquejat
abans de la primera navegació** per `net::ERR_BLOCKED_BY_ADMINISTRATOR`.
Resultat: **0 comprovacions de navegador executades; cap PASS de Chromium**.
No s'ha alterat ni evitat aquesta política. El runner ordinari no executa
ni instal·la navegadors. SameSite real, `Origin: null` real i el trajecte
complet de banc continuen sense acreditar; els PASS anteriors són només
les proves PHP/HTTP loopback i JavaScript simulades.

## Estat i pendents

Aquest document **supera només el pendent de connexió visual CURS** del
[lot anterior](2026-10-14-web-pay-route-recovery.md), dins l'abast candidat provat.
No resol la llista d'espera absent, la cookie PACK multi-pestanya, el header
campus, variants aparcades o errors funcionals HTTP 200 d'altres consumers.

DOCUMENTAT i IMPLEMENTAT: candidat de #881. PROVAT: bateries locals anteriors.
CI remota, navegador amb SameSite real, TLS/cURL real, PHP/configuració i
persistència de sessions del hosting, callbacks/worker/MySQL, dues sessions
SQL, document/PDF i desplegament: **no acreditats en aquest lot**.
No activar flags, importar dades o desplegar. NO-GO per declarar P1 complet.
