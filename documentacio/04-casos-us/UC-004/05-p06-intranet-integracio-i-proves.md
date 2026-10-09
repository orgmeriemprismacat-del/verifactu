# UC-004 · Lot A004-P06 intranet · Promoció selectiva (09-10-2026)

**Estat:** IMPLEMENTAT només a la branca `feat/uc-004-p06-intranet-selectiu-2026-10-09`, NO verificat a producció, NO validat HTTP/MySQL/CI, NO desplegat. La carpeta `intranet/` és un conjunt de deltes, no una aplicació completa.

## Traçabilitat de procedència

| Destí a `intranet/` | Origen precís i estat | Git blob original |
|---|---|---|
| `SifInvoiceBeforePaymentAccess.php` | `codi-drive/intranet-actual/SifInvoiceBeforePaymentAccess.php` (`main`) | `6f98c46908f708d0ba5c50ba26f5e74bf876b023` |
| `SifInternalDocumentClient.php` | `codi-drive/intranet-actual/SifInternalDocumentClient.php` (PR #221), incorpora mètodes P06 | `f0155c5011b0412b9eba9914d3ececee538c7efb` |
| `ajax/alumnes/sifFacturaAbansPagar.php` | `codi-drive/intranet-actual/ajax/alumnes/sifFacturaAbansPagar.php` (`main`) | `11bd88665214e41d3aa16d03608e12311fe7c60c` |
| `ajax/alumnes/sifFacturaAbansPagarToken.php` | `codi-drive/intranet-actual/ajax/alumnes/sifFacturaAbansPagarToken.php` (`main`) | `00d634df9abae363333ed185f6a47977031737f3` |
| `ajax/alumnes/sifFacturaAbansPagarDocument.php` | `codi-drive/intranet-actual/ajax/alumnes/sifFacturaAbansPagarDocument.php` (PR #221), adaptació de capçalera | `032f785398f1ecbec7786fbc81d6a68dbbcf1e63` |
| `js/alumnes-genera-factura-abans-pagar.js` | `codi-drive/intranet-actual/js/alumnes-genera-factura-abans-pagar.js` (PR #221), protecció de concurrència | `4783fe1637076c88d82249f68eba8362226d0580` |

| `ajax/alumnes/sifFacturaAbansPagarEntitats.php` | `codi-drive/intranet-actual/ajax/alumnes/sifFacturaAbansPagarEntitats.php` (`main`), lectura autoritzada d'entitats | `8c4283d29ec1f0915e36a72b8ecda0453ec583b8` |
| `alumnes-genera-factura-abans-pagar.php` | `codi-drive/intranet-actual/alumnes-genera-factura-abans-pagar.php` (`main`), ruta de JS i retorn sessió adaptats a origen actual | `e3cc579fab0baaa30196362c03fa769c3b404320` |

**Reutilitzat, sense duplicar:** `intranet/SifInternalApiClient.php` ja és a `main` i té SHA `56ce9a61d20d6f667bad7fd7fc286db792379cc4`. **Preservats intactes:** `original/`, `codi-drive/`, `sif/` (en aquesta PR). La pàgina `codi-drive/intranet-actual/alumnes-genera-factura-abans-pagar.php` inclou el JavaScript amb la mateixa ruta, però la versió desplegada NO és verificable només amb el Git.

## Diferencial desenvolupat respecte de PR #221

- Totes les URL AJAX de la pantalla ara són **relatives** (`/ajax/`), evitant que preproducció cridi un endpoint AJAX de producció. La pàgina candidata incorpora referència al JS local i redirect a `/` sense domini de producció.
- `AbortController` cancela consultes d'estat i descàrregues en canviar de factura o sortir de la pàgina.
- `uc004DocumentPollGeneration` i validació `uuid_factura` impedeixen que una resposta antiga habiliti el PDF d'una factura nova.
- Només habilita botó de document amb `READY`, `download_available === true` i ID numèric segur.
- En 401/403/404/409 deixa d'insistir; en pendents limita les consultes a 24 intents amb interval de 5 segons.
- El proxy AJAX comprova la resposta SIF i reenvia `X-SIF-Invoice-UUID`; el navegador valida aquesta capçalera i `Content-Type: application/pdf` abans de descarregar.
- Sanejament de nom de fitxer i revocació diferida d'URL temporal del Blob.

## Proves fetes i límits

1. S'ha compilat amb motor V8 el **JS exactament recuperat de GitHub**: blob `6cafed39bb47bfde319590709889b6d8a6bb5252`, sense errors de sintaxi.
2. Simulació JavaScript *in-memory* amb mocks: **6/6 PASS** (sisena prova: URL AJAX del mateix origen) — resposta tardana de factura A, READY de factura B, UUID discordant, 403 sense reintent, sortida de pàgina amb petició pendent.
3. Les proves han estat executades en entorn JS aïllat, **no** en navegador ni contra el SIF real. El fitxer reproduïble `intranet/tests/test-uc004-p06-browser.cjs` queda registrat.

Per tornar-les a executar a la còpia de la branca:

```sh
node intranet/tests/test-uc004-p06-browser.cjs
node --check intranet/js/alumnes-genera-factura-abans-pagar.js
php -l intranet/alumnes-genera-factura-abans-pagar.php
php -l intranet/ajax/alumnes/sifFacturaAbansPagarEntitats.php
php -l intranet/SifInvoiceBeforePaymentAccess.php
php -l intranet/SifInternalDocumentClient.php
php -l intranet/ajax/alumnes/sifFacturaAbansPagar.php
php -l intranet/ajax/alumnes/sifFacturaAbansPagarToken.php
php -l intranet/ajax/alumnes/sifFacturaAbansPagarDocument.php
```

**No s'afirma que els `php -l`, la suite Node en la còpia física ni HTTP/MySQL s'hagin executat en aquest HEAD.** El CI del repositori no es pot donar per verificat a partir de workflows fallits sense traça de passos.

## Gates abans de fusionar / activar

- [ ] Verificar la dependència de la PR backend [#317](https://github.com/orgmeriemprismacat-del/verifactu/pull/317); l'endpoint P06 del SIF **encara no forma part garantida de main**.
- [ ] Executar les proves locals PHP, Node, CI i regressions del client documental i del client SIF compartit.
- [ ] Comprovar `inc/comprovarSessio.php`, classe d'usuari, permisos reals i càrrega de la plantilla/JS; no inferir desplegament de `codi-drive/`.
- [ ] Comprovar entorns i consistència exacta d'URL/path HMAC entre intranet i SIF (`SIF_INTERNAL_UC004_DOCUMENT_API_URL`, `SIF_INTERNAL_UC004_DOCUMENT_SIGNED_PATH`, `SIF_INTERNAL_API_KEY_ID`, secret), HTTPS, CSRF i limitació d'accés.
- [ ] E2E controlat amb MySQL de `status` i `download`: 200 READY, 401/403 sense permís, 404, 409 UUID no coincident / PDF antic, 503 PDF no disponible, auditoria de document.
- [ ] Prova de factura abans de cobrar i cobrament posterior sobre **el mateix UUID**, sense emissió duplicada; revisar legislació fiscal i PDF/QR.
- [ ] Reconciliar amb `main` del moment de merge i PRs paral·leles, revisar dependències creuades.
- [ ] Cap deploy a producció fins a un GO/NO-GO basat en evidències.

**Estats:** DOCUMENTAT=Sí; IMPLEMENTAT EN BRANCA=Sí; PROVAT=Només JS simulat; VERIFICAT AMB E2E=No; DESPLEGAT=No.
## Addenda: control de destinació d'entorn

Les dues URL AJAX del snapshot #221 eren absolutes a `https://intranet.prisma.cat`; ara els AJAX utilitzen `/ajax/` per mantenir el mateix origen i el document HTML carrega `/js/alumnes-genera-factura-abans-pagar.js?ver=20261009-p06`. **NO** acredita per si sol que l'entorn QA estigui correctament aïllat: també cal revisar la configuració PHP, `inc/comprovarSessio.php`, `mostrarMain.php`, SIF URL i credencials. El CSS de la pàgina conserva enllaços absoluts a la web històrica: revisar-los abans de preproducció, sense confondre CSS amb execució d'operacions.

## Paquet de proves autocontingudes incorporat

- `intranet/tests/test-uc004-p06-browser.cjs`: sis simulacions JS de concurrència, UUID, autorització i separació d'entorns; **6/6 PASS en motor V8 amb mòduls Node simulats** sobre el blob `6cafed39bb47bfde319590709889b6d8a6bb5252`.
- `intranet/tests/test-uc004-access-document-client.php`: nou test PHP amb **9 casos definits**, permisos, identitat, CSRF, secret curt, HTTP sense TLS i UUID/document_id invàlids. **NO executat** en aquest entorn; no s'afirma que passi.
- `intranet/tests/run-uc004-p06.sh`: runner bash que comprova `php` i `node`, fa `php -l` de 8 fitxers inclòs el test, executa els 9 casos PHP i fa `node --check` i les 6 simulacions JS. **NO executat** com a script bash.
- Limitació important: ni aquests tests ni el CI substitueixen les proves d'HTTP autenticat, HMAC real, MySQL, PDF fiscal privat, idempotència i cobrament posterior.

Execució prevista a una còpia íntegra del repositori amb PHP 8.x i Node:

```bash
bash intranet/tests/run-uc004-p06.sh
```

## Addenda: guard del límit SIF → intranet (09/10/2026)

**Troballa de seguretat:** al proxy P06, `Content-Type` absent s'interpretava com `application/pdf`. A més, una resposta d'estat amb HTTP 200 podia ser retransmesa sense comprovar l'UUID contra el sol·licitat (el JavaScript ho rebutjava, però la frontera de confiança del servidor havia de rebutjar-ho igualment).

- Afegit `intranet/SifUc004DocumentResponseGuard.php`, blob Git `f055b88398bd9f800755633669cb13492dd4fa4e`. **Comprovat amb `git hash-object` local: igual al blob GitHub; `php -l` PASS.**
- En `status` correcte obliga `Content-Type: application/json`, `ok === true` i mateix `uuid_factura` (mismatch 409, resposta no JSON/malformada 502).
- En `download` 200 obliga `X-SIF-Invoice-UUID` correcte, `Content-Type: application/pdf` explícit, `X-SIF-Document-Type: PDF` i capçalera `%PDF-n.n`. **No substitueix la validació de PDF íntegre ni el SHA del magatzem SIF**; evita servir HTML/error com a PDF.
- `sifFacturaAbansPagarDocument.php` invoca les dues comprovacions abans d'enviar bytes o JSON. Els noms rebuts només es conserven si són fitxers `.pdf` sanejats.
- `intranet/tests/test-uc004-document-response-guard.php`: **11 proves al repositori**, nou control d'integració estàtic que exigeix que el proxy continuï invocant el guard. Runner `intranet/tests/run-uc004-p06.sh` ampliat.

**Prova real local acotada:** 9/9 regressions dirigides PHP 8.4.24 sobre el guard de SHA exacte, amb entorn de proves autònom (no pas la suite formal de 11 tests de GitHub). Els dos casos estàtics nous de la suite formal **encara no consten executats**. **HTTP/SIF/MySQL, errors de xarxa, sessió i PDF real continuen pendents.** El resultat és *implementat a branca* i *unitat PHP dirigida comprovada*, no desplegat.
