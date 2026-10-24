# Lot 1 implementat — pantalla consumidora de revisió de factura

**Branca:** `feat/intranet-invoice-treatment-review-20261024`, basada en l'auditoria `3078ad0d1d071ef65f6666b3248fd1476e91a06c`. `main` continua al tall `175bb506144a2b13223f310a83e5a79e8eb4536f`. **Autorització:** la responsable demana expressament «comença amb la implementacio» després de revisar l'auditoria, en aquesta mateixa conversa del 24/10/2026. S'apliquen els límits aprovats de 18/06/2026 i DEC-UC074-APROVACIO-ROLS-2026-10-24-01 de #1296; no es canvia cap criteri fiscal.

## Comportament implementat

Nova pàgina `intranet/factura-tractament.php`, per a usuaris autoritzats a la consulta de factures. Permet consultar una factura SIF per UUID, veure'n les dades immutables, prestació i historial de classificació exposat per UC-007, i preparar temporalment els fets que cal revisar. El formulari de fets **no s'envia, no es desa i no altera cap factura**. Canviar de consulta, descartar o netejar un esborrany no buit demana confirmació local.

La decisió que retorna l'API actual **ja és un registre històric d'aprovació**. La pantalla la mostra com a historial, inclosa la versió de política registrada; no l'anomena proposta pendent ni acredita que encara es pugui executar. Una execució fiscal registrada tampoc acredita retorn bancari. L'import facturat es conserva com a text exacte, separat de qualsevol saldo retornable; dades ocultes o absents continuen «No informat».

El nou endpoint `POST /ajax/alumnes/sifTractamentFactura.php` és de **lectura**: només accepta `{uuid_factura}` i crida `SifInternalApiClient::viewInvoice`. No accepta acció, rol, import, correcció, fets o aprovació del client. Comprova que la resposta sigui per la mateixa factura abans de retornar-la. Projecta una allowlist de camps del resultat **ja autoritzat per SIF**, sense desfer redaccions MINIMAL, exposar pagaments, XML, paths de documents, ni copiar la correcció executable.

## Classificació i confirmació: frontera pendent concreta

Els botons «Sol·licitar proposta fiscal» i «Confirmar classificació» queden desactivats, sense handlers de mutació. El backend tampoc implementa aquestes accions, encara que s'enviïn manualment. No existeix al tall una API general de proposta UC-074 que es pugui connectar aquí: `classify-correction.php` només ofereix l'aprovació rectificativa específica; #1313 continua amb font autoritativa unavailable i la consulta UC-007 encara no projecta totes les seves decisions de no-efecte.

Per això aquest lot implementa **consulta + esborrany + historial**, no anuncia el circuit fiscal complet. No transforma baixa/canvi/refund en cap tipus fiscal ni crea un classificador nou. La connexió de proposta/aprovació requereix contracte del front UC-074, font d'operació autoritativa i permisos backend específics dels rols reals de Secretaria/Gestió/Facturació. Un lector pot consultar, però no obté autorització d'aprovació per escriure fets en aquest formulari.

L'enllaç cap al circuit existent retorna a `/alumnes/factura/#/uuid/...`, on UC-007/UC-005 fan els seus propis controls. No se'n copia l'adaptador de rectificació ni es crida cap mutador. Els recursos JS fixats per SHA i els seus pins continuen intactes. La nova pàgina és una entrada independent per `.php`, sense canvi de menú o `.htaccess` ni promoció implícita del canal complet.

## Fitxers i responsabilitats

| Fitxer nou | Responsabilitat |
| --- | --- |
| `intranet/InvoiceTreatmentReview.php` | Validació UUID/payload, comprovació de resposta i projecció mínima de lectura; cap SQL o decisió fiscal. |
| `intranet/InvoiceTreatmentReviewRuntime.php` | Gates i identitat UC-001/007 existents, destí de lectura allowlisted, consulta signada amb client existent i errors públics normalitzats. |
| `intranet/factura-tractament.php` | Entrada GET sense paràmetres, assets locals i headers no-store/CSP; no consulta monòlit. |
| `intranet/ajax/alumnes/sifTractamentFactura.php` | POST JSON de fins a 1024 bytes, autorització i resposta només lectura. |
| `intranet/js/invoice-treatment-review.js` | DOM `textContent`, esborrany transitori, confirmació de descart, abort/generació contra respostes antigues. |
| `intranet/css/invoice-treatment-review.css` | Estils locals adaptables i focus visible; sense CDN. |
| `intranet/tests/test-invoice-treatment-review.php` | Proves pures de contracte/projecció/deny-mode. |
| `intranet/tests/invoice-treatment-review.test.cjs` | Interacció real Chromium amb HTTP sintètic. |
| `intranet/tests/test-invoice-treatment-review-http.py` | HTTP real i prova composta Chromium → PHP → gate/proxy; identitat i SIF simulats. |

## Seguretat i gates existents

- Amb `SIF_UC001_INVOICE_PAGE_ENABLED` o `SIF_UC007_QUERY_ENABLED` absent, diferent d'`1`, entorn no DEV/TEST o pins de sessió no aprovats, es denega abans d'exposar dades. **Cap flag, pin o credencial s'ha configurat en el runtime.** No es crea una excepció per a aquesta pantalla.
- El backend reutilitza `Uc001ReadChannelGate` i `SifInvoiceReadContext`, refresc de sessió/permisos i política d'accés de SIF per factura. No necessita permís d'edició per llegir.
- AJAX exigeix mateix origen i `X-Requested-With: XMLHttpRequest` amb el helper existent. La nova ruta només fa lectura; no introdueix un POST fiscal que es pugui executar sense CSRF. La connexió futura d'aprovació requerirà CSRF i scope propis, no aquesta autorització de lectura.
- `assertSifTarget` restringeix la ruta a la consulta SIF i als entorns suportats. El navegador no proporciona cap URL, actor o rol; el client existent signa la petició i no segueix redireccions.
- Errors sense missatges SQL/stack/raw SIF; `no-store`, `nosniff`, CSP local i `frame-ancestors 'none'`. UUID per POST; els fets no van a URL, storage, logs o xarxa.
- Canvis de factura, errors, neteja i respostes fora d'ordre eliminen la consulta anterior i no poden conservar una decisió aliena. El mateix esborrany no es reutilitza silenciosament per un altre UUID.

## Dependències reconsultades i solapaments

`ls-remote` confirma sense canvis respecte a l'auditoria: #1296 `77adaea33b8486e056159073189d4f3dee6d2c5c`, #1313 `7039d528ede10dc7e7fee99a364fef8d7d8ed7d2`, #880 `ce3f64160f71cb7ff30f89475e36744d76fcb600`. S'han rellegit els seus diffs. Els camins nous no existeixen en aquestes refs, #905/#908 ni la candidata de consulta Intranet inspeccionada. L'API continua sense permetre inventari global d'OPEN; es manté el límit documentat a [dependencies.md](dependencies.md). No es modifiquen cap fitxer SIF, `sifRectificarFactura.php`, `alumnes-factura.js`, gates/pins existents, monòlit, `original/` o `codi-drive/`.

## Proves d'aquest lot

Des de l'arrel, amb PHP 8.4 i les eines Node/Chromium preparades:

```sh
php intranet/tests/test-invoice-treatment-review.php
node intranet/tests/invoice-treatment-review.test.cjs
python3 intranet/tests/test-invoice-treatment-review-http.py
bash intranet/tests/run-uc001-retired-methods.sh
```

En aquest entorn, `source /workspace/cloud-setup/test-env.sh` activa el wrapper PHP preparat. Per al servidor iniciat des de Python també es pot fixar `PHP_BINARY=/workspace/cloud-setup/bin/php`. Les credencials/pins dels fixtures són exclusius del servidor temporal sintètic; no s'ha habilitat el canal real.

| Comprovació | Resultat executat | Abast |
| --- | --- | --- |
| Backend pur | **PASS 40/40** | Intents d'injectar accions/rols/fets, contracte exacte abans de query, UUID resposta, redacció, imports, errors i gates OFF. |
| Chromium real amb transport simulat | **PASS 16/16 grups** | XSS, UUID/headers, dades exactes/desconegudes, esborrany/descart, estat històric, controls bloquejats i respostes antigues. |
| HTTP real | **PASS 22/22** | Mètodes, origen/AJAX, identitat simulada, payloads grans/malformats, errors upstream, coincidència UUID i prohibició d'accions d'aprovació. Gate de lectura real; sessió i client SIF de fixture. |
| Composició Chromium + pàgina PHP + endpoint | **PASS** | Assets i CSP reals, petició del JS real pel guard real d'origen, render; sessió i upstream simulats. |
| Lint dels cinc PHP nous | **PASS 5/5** | Sintaxi; no equival a prova funcional. |
| Retirada UC-001 preexistent | **PASS 80/80 + 6/6** | Classes completes i tombstones GET/POST/PUT; cap writer fiscal reobert. |

[Evidència local d'aquest lot](implementacio-lot1-proves.log). Durant la revisió s'ha corregit una capçalera AJAX inicialment absent i s'ha afegit la prova composta perquè aquesta incompatibilitat no pugui quedar amagada darrere de mocks separats.

**NO EXECUTAT / AJORNAT:** sessió real de PrisMa/rols reals i revocació, HMAC contra PAY-DEV, BD/SIF reals, integració UC-074/005, MySQL/concurrència, Moodle/SMTP/Redsys/AEAT/hosting. Cap d'aquests pendents es declara PASS per les proves de fixtures. Criteris fiscals materials continuen **PENDENT VALIDACIÓ FISCAL** quan correspongui.

**DOCUMENTAT i IMPLEMENTAT EN BRANCA:** sí, lot delimitat anterior. **PROVAT:** local amb els límits descrits. **DESPLEGAT/ACTIVAT:** no. **Circuit fiscal complet:** NO-GO fins a contracte de proposta, permisos reals i proves d'entorn. Cap merge, migració, FTP o flag operatiu.

## Publicació del lot

**Branca publicada per HTTPS**, commit de codi `31f03525b`, amb seguiment `origin/feat/intranet-invoice-treatment-review-20261024`. L'intent real de `gh pr create --draft` contra aquesta branca ha retornat exit 1: `Post "https://api.github.com/graphql": Forbidden`. **No s'ha creat cap PR.** La [descripció draft preparada](implementacio-lot1-PR-DRAFT.md) queda versionada; la ref remota no és evidència d'una PR existent.

El servidor Git ha proporcionat [l'entrada per crear una PR des d'aquesta branca](https://github.com/orgmeriemprismacat-del/verifactu/pull/new/feat/intranet-invoice-treatment-review-20261024). Per completar-ho des de l'agent cal accés HTTPS permès a `api.github.com` i autorització API efectiva per al repositori; la lectura/push Git no la prova. No s'ha canviat la política de xarxa ni demanat/copiat cap token.
