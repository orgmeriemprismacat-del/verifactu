# UC-015 · Auditoria de represa i reconciliació (09/10/2026)

> **Nota d'integració 10/10/2026:** document recuperat de la PR #392. L'estat i els SHA de codi descriuen el tall de revisió indicat, no una revalidació del desplegament ni dels canvis funcionals posteriors a `main`. No s'han executat proves MySQL/Redsys.\n\n> **Actualització 10/10/2026 — preval sobre referències anteriors del worker:** la [PR #340 UC-003](https://github.com/orgmeriemprismacat-del/verifactu/pull/340) és la candidata compartida actual per al worker Redsys dirigit i el fencing, derivada de #267/#314. No extreure aquesta part de #216 ni duplicar-la. La [PR #413 UC-015](https://github.com/orgmeriemprismacat-del/verifactu/pull/413) corregeix exclusivament el verificador PACK i falla tancada fins que #340 sigui integrada i verificada. **Les dues PR continuen Draft; cap desplegament.**


> **Tall d'auditoria:** `main@a3f576f8cd0b55eb55b566a14543aaab14440860` (09/10/2026, 15:17:28 UTC). **Estat:** revisió estàtica contrastada parcial; NO equival a prova d'execució, acceptació fiscal ni desplegament. No modificar `original/` ni traslladar `sif/`.

## 1. Continuïtat, no reiniciar

UC-015 = **Comprar pack**, amb dues o més inscripcions acadèmiques vinculades i imputació individual del descompte/preu. Es preserven el treball i les evidències prèvies de #30, #53, #72, #102, #171, #246, #251, #258, #264, #265, #266 i #269 (totes consultables a GitHub; no es reimplementen en aquesta branca). Els documents complets de les auditories anteriors queden en `documentacio-pendent-validacio/06-fitxes-funcionals/uc-015.md` (fitxa 1.18, blob `aa7b523e6bec981d830f4114931258672d0453b1`) i `documentacio-pendent-validacio/07-uml-integrat/`; aquests són **històrics, no documents vigents certificats**.

**PR actives contrastades a 09/10:** #216 (`audit/uc015-sec-015-02-2026-10-08`, DRAFT, 53 fitxers, compare amb main: 218 ahead / 307 behind); #271 (`integration/uc015-gp2-browser-pack-group-on-main-2026-10-09`, DRAFT, 15 fitxers, 2 ahead / 161 behind). Cap no és fusionable sense extracció selectiva, resolució de dependències, proves i actualització sobre main. #157 i #231 són antecedents substituïts, no font de merge indiscriminat. Els guards #264–#269 ja són a main: **no reaplicar-los**.

## 2. Quatre estats (obligatoris)

| Àmbit | ORIGINAL immutable | ACTUAL PRODUCCIÓ | DESENVOLUPAT a main | FINAL exigit |
|---|---|---|---|---|
| Alta PACK | `original/web/ajax/enviarInscripcioPack.php`, `$_GET` i càlcul preus client; `IDPAG` cercat per últim registre | **NO VERIFICAT** (no hi ha hash real de l'entorn) | `codi-drive/web-actual/ajax/enviarInscripcioPack.php` POST, frontera origen, REQUEST_ID + fingerprint, reserva, N files transaccionals, `PACK_ORDINAL` | desplegar només amb paritat, rollback i proves navegador/DB |
| Checkout | `original/web/pagina_efectuar_pagament_grup_automatic.php` i callback legacy, no equivalen a PROD | **NO VERIFICAT** | dos checkouts `codi-drive/{web-actual,pay-prisma-cat-canvis-verifactu}/pagina_efectuar_pagament_grup_automatic.php`; `PackPaymentGate`; SIF intent i contracte de resposta; DS_ORDER canònic | paritat entre canals, tokens/callbacks, pagament preproducció |
| Enllaç /pagaments/ | token històric al path/query; IV no cobert per MAC en el disseny antic | **NO VERIFICAT** | helpers `gp2` caducables integrats per #264, **però productores i consumidor navegador #271 NO integrats** | fragment/POST→cookie segura i URL neta + política compatible d'enllaços antics |
| Pagament i assentaments | `original/web/realitzaPagamentPackAutomatic.php` té lògica legacy i consulta `$_GET['idPag']` | **NO VERIFICAT** | `sif/`: intent, staging comercial, callback/queue/worker genèric, factura, cobrament, ledger i outbox; cobertura estàtica | E2E Redsys real i verificació fiscal/legacy/outbox |
| Acceptació dirigida | sense procés canònic `DS_ORDER→queue→worker` acreditat | **NO VERIFICAT** | script de `main` encara usa processador manual a `--execute` | extreure selecció de worker de #216 a PR petita, provar claim/replay i comprovant |
| Comunicació | correus legacy | **NO VERIFICAT** | notificació outbox en SIF i correu PACK-N en codi de contrast | prova SMTP real, lliurament UC-058, sense dobles enviaments |

**Criteri:** «DOCUMENTAT» = analitzat amb fonts; «IMPLEMENTAT» = blob visible al ref; «PROVAT» = execució registrada; «VERIFICAT» = evidència suficient del resultat; «DESPLEGAT» = comprovant runtime. Cap d'aquests estats s'infereix dels altres.

## 3. Manifest de fonts, SHA i línies revisades

| Codi/fitxer de `main` | Blob Git SHA | Línies/fet contrastat |
|---|---|---|
| `original/web/ajax/enviarInscripcioPack.php` | `817cf52d1cbc6bd6f85bf95ad1e9bbc551bb0ec1` | 17–67 petició GET, 196 MAX/últim IDPAG |
| `original/web/realitzaPagamentPackAutomatic.php` | `995799cd7d0c3512b842b01b90f9187c41ca30b6` | 12 `$_GET['idPag']`; 159–169 Redsys; 529 ORDER BY A_PAGAR DESC |
| `codi-drive/web-actual/ajax/enviarInscripcioPack.php` | `2984d114e02b2686e1756856a281706117e364d8` | 17–46 funcions hash/confirmació, 54–80 POST/origen/UUID, 115–192 replay, 687–760 transacció/snapshot/ordinal |
| `codi-drive/web-actual/js1619773569/mostrarInscripcioPack.min.js` | `59a89f7c82c1338d8a2bc607df2d3fb398b027e6` | 3–55 REQUEST_ID navegador; consultes GET de lectura 67/74 etc. GET de lectura NO és vulneració per si mateix |
| `codi-drive/web-actual/inc/PackPaymentGate.php` | `00487684f073185c4c13136d1155c936092e7b2a` | 14 assertCanPrepare, 23–29 SQL, 112 authorizeRows, 125–162 snapshot, 314 normalització de document |
| `codi-drive/web-actual/pagina_efectuar_pagament_grup_automatic.php` | `dc9f6b9976409fbc38d501fe1b4141f811b9eb31` | 19 POST, 52–86 PACK/SIF, 88–109 validació DS_ORDER/contracte, 111–129 callback HTTPS |
| `codi-drive/pay-prisma-cat-canvis-verifactu/pagina_efectuar_pagament_grup_automatic.php` | `4cdc1443a2dfef4e2b37989cde773ffad5f27561` | 19 POST i flux checkout alternatiu; paritat runtime NO VERIFICADA |
| `sif/src/Service/PackPaymentCommercialStager.php` | `48f0f6d4a4bad221b2397cabd7e66c51ad683c21` | 28–75 stage/idempotència/parts/ordinal; 258 attachIntent |
| `sif/src/Service/RedsysPackPaymentIntentService.php` | `3e39bbca13a9caec9fc6e74bee78eaf09281dfcc` | 28 create, 69–141 transaccions, 147 reintent, 179–210 DS_ORDER i resposta |
| `sif/src/Service/RedsysCallbackWorker.php` | `122f305eec4303619ad53d0a647b07c201e9b409` | 21 runOne; encara sense runOneForDsOrder a main |
| `sif/scripts/verify-redsys-pack-preproduction.php` | `0aa2de804aceb18ab529a4a0a77df43a8197b789` | 110–119: `--execute` usa `process-redsys-pack.php`, no worker |
| `sif/tests/run-uc015-tests.php` | consultar blob actual abans d'executar | 28–55 llista de suites; 101 resum PASS/FAIL; existència no és execució |

**Comparació exacta de fitxers:** `original/web/pagina_pagament_grup_automatic.php` i `codi-drive/web-actual/pagina_pagament_grup_automatic.php` tenen el mateix blob `586cb764163e95a24ac9ce78201c7d0a09ecd2fc`; no copiar per «canvi» inexistent. `original/web/pagina_inscripcio_pack.php` i còpia de contrast **no tenen** el mateix blob (respectivament `7b0106b057c2f1e1e0e9eb2d972a6bf68a511aac` / `079460dcefcc7e67bf1c3698a9a406e01912b08c`), però no se n'ha certificat paritat runtime.

## 4. Gaps reals i decisions d'integració

- **UC015-G01 (bloquejant SEC-015-02):** a main hi ha primitives de seguretat `gp2` (#264), però no el canvi complet de productores i navegador. #271 introdueix conversió de fragment POST a cookie Secure/HttpOnly/SameSite Strict, guard de caducitat i allowlist legacy; **està DRAFT** perquè pot interrompre enllaços existents si s'activa sense estratègia de cutover. Cal prova d'enllaços antics, TTL negoci i reemissió.
- **UC015-G02 (bloquejant evidència):** `main` `verify-redsys-pack-preproduction.php --execute` executa processador manual. #216 aporta worker dirigit amb `RedsysCallbackQueueRepository::claimByDsOrder`, `RedsysCallbackWorker::runOneForDsOrder` i `--ds-order`. La PR #216 està divergent i es solapa amb altres UC Redsys. Extreure només aquesta funcionalitat **després** de validar la propietat/compatibilitat amb UC-003, UC-006 i UC-063 i els nous guards de main.
- **UC015-G03 (bloquejant acceptació):** manca resultat d'una execució en MySQL 8/PHP configurats, concurrència i E2E navegador + Redsys preproducció. Les xifres històriques de CI de PR passades NO acrediten aquest tall de `main`.
- **UC015-G04 (operatiu):** SMTP i prova real de notificació outbox/UC-058, llindars i monitoratge/replays, conciliació legacy de pagaments i dades fiscals, evidències d'entorn i deploy no acreditats.
- **UC015-G05 (documental):** fitxa històrica v1.18 conté marcadors obsolets `PR171_CI_PENDING` i `UC015_CODE_AND_DOCS_CLOSED`. Preservada en el repositori històric, **no es promou literalment** com a veritat actual.
- **UC015-G06 (reorganització):** l'executable segueix a `codi-drive/web-actual` i `.../pay-prisma-cat-canvis-verifactu`; abans de promoure fragments a `web/` cal comprovar include paths, AJAX, asset versioning, desplegament i consumidors, sense reubicar còpies senceres ni trencar altres UC.

## 5. Evidència real d'aquest tall

**Executat només com a inspecció estàtica del contingut GitHub:**
- alta: 4/4 cadenes esperades presents (POST, guard origen, transacció, PACK_ORDINAL) sobre blob `2984d...`;
- checkout: 4/4 (PackPaymentGate, client SIF, mismatch, DS_ORDER canònic) sobre blob `dc9f6...`;
- main verifier: 2/2 (processador manual i flag execute) sobre blob `0aa2de...`;
- candidat #216: 3/3 referències al worker/cua dirigida sobre blob `d5651a...`;
- candidat #271: 3/3 referències a cookie/token exchange sobre blob `17c560...`.

Això és **presència de codi**, NO test PHP/SQL, prova del diagrama, ni seguretat criptogràfica validada. **NO EXECUTATS en aquesta sessió:** PHP lint, suite unit/integration, MySQL, migració, navegador, Redsys, SMTP, env production/preproduction, GitHub Actions CI. Cap dada fiscal real llegida i cap canvi de producció.

## 6. Destinació de fitxers

- `original/`: conservar, **no modificar**.
- `sif/`: conservar nucli. No duplicar ni traslladar; futurs canvis worker/gates només per PR independent i proves.
- `codi-drive/`: conservar com a procedència dels desenvolupaments. No moure fitxers sencers per defecte.
- `web/`: només candidats nous/modificats després d'inventari complet de dependències i prova de paritat. **Cap trasllat ara.**
- `intranet/`, `intranet-alumne/`, `intranet-tutor/`: **cap trasllat verificat** d'aquesta UC; l'excepció de fraccionament gestionada per intranet necessita inventari independent.
- `documentacio-pendent-validacio/`: documentació 1.18 i UML antics íntegres, immutables en aquesta tasca.
- `documentacio/04-casos-us/UC-015/`: únicament documents de represa contrastada, amb semàntica i matriu explícites.
- `00-control/`: referència per coordinació, sense sobrescriure inventaris globals mantinguts per Codex.

## 7. Go / no-go i regla de merge

**Estat: documentació parcialment contrastada, codi de main parcialment implementat, proves reals NO VERIFICADES, PRODUCCIÓ NO VERIFICADA; NO-GO desplegament.** Aquesta branca només proposa documentació. Si el diff documental, els enllaços i els SHAs continuen coherents amb main, el seu merge és separable del bloqueig funcional; un merge de docs no tanca la UC-015.

Per a #271 i l'extracció #216 cal: rebase net sobre main recent, proves amb PHP/MySQL aïllat i navegadors, compatibilitat legacy explícita, validació d'idempotència/replays del worker, proves Redsys preproducció, logs anonimitzats, i acceptació humana del cutover. Cap prova amb bases productives.