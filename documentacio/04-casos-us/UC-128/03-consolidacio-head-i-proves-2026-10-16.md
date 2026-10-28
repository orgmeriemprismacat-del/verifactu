> **Vigència: [reauditoria independent 04](04-reauditoria-main-i-delegacio-2026-10-16.md). SUPERADA PARCIALMENT** la informació següent sobre #944, #935 i proves no executades. El tall nou acredita 62/62 PHP amb PHP 8.3.6, Node natiu 4/4 i lint 17 PHP; conserva els resultats històrics i els seus SHA.

# UC-128 · Reauditoria executiva i consolidació del HEAD (16/10/2026)

**Estat:** PARCIAL / NO-GO. Auditoria nova sobre el codi i els blobs vigents, continuació sense competència a la PR #945. **No és** l'aprovació d'un validador postal geogràfic ni una autorització de desplegament.

## Tall i jerarquia

- Repo: orgmeriemprismacat-del/verifactu; `main` fixat en `16e9b300680c1b1f8705ab7a26aabe5f6165d6f8`. `AGENTS.md` blob `c30d3d58bd74c7b2ffb4e474b734f8ab41eab9c3`; protocol decisions blob `cbaed7b42c4f4134b3d9ecce75b8af2ecc1c63da`.
- Tall inicial d'aquesta reauditoria: PR #945 `bc6b122bec2db662676f1d7a389fca664f2123ac`, 8 commits per davant de main, cap per darrere. Continuació: quatre correccions de resum fiscal, test estàtic, comentaris contractuals i workflow de regressió, sobre **la mateixa PR**; HEAD final i SHA de publicació a la descripció de la PR.
- Altres fronts: PR #942 UC-087 `93b0c7a362c98765cf94039ba7b025e217933d10`, propietària del model NIF/IDOtro i gates AEAT; ha retirat del seu delta els dos validadors compartits. PR #944 UC-069, confirma fiscalitat d'operador INTRANET; cap de les dues està fusionada. PR #935 UC-112, #852 (intent genèric), #856 (multireceptor) separades. Reconsultar el HEAD de #944 perquè hi ha canvis concurrents.
- La DEC-UC128-MINIM-2026-10-16-01 és **ACORDADA per a priorització**, documentada a la PR #945, no a main. Les descripcions antigues de #945 que diuen «el guard és de #942» queden **SUPERADES PARCIALMENT** per l'addenda de coordinació i per aquests blobs executables; conservar l'històric de les proves 41/41, que era d'un altre HEAD, i no atribuir-lo a aquest.

## Regla vigent, no inventar política

Exigir dades fiscals mínimes del receptor **confirmades abans del snapshot o l'intent de pagament** i preservar la separació receptor/pagador. Per a `country=ES` (inclòs `es` canonitzat), `province` no pot ser buida, nul·la ni només espais en la confirmació PAY i en la revalidació SIF. No inventar província, CP ni població; `poblacions_validar` són propostes, no verificacions. Un país estranger no obliga província espanyola, però **UC-087/IDOtro encara no habilita el checkout internacional**. No confondre validació de presència amb correcció geogràfica o tributària.

El normalitzador avançat de CP–població, catàleg o servei postal, font/versionat, proposta i aprovació, fitxa de discrepància i propagació estan ajornats. **No bloquejar el desenvolupament nominal només per absència d'aquest servei**; les dades legalment necessàries i la seva confirmació sí que poden bloquejar.

## Recorregut real traçat i límits

1. WEB `ajax/enviarInscripcio.php` processa POST i conserva `inscripcions` (`ADRECA`, `Codi_Postal`, `Poblacio`); la taula `poblacions_validar` no aporta una geovalidació. El lector SIF `LegacyCourseSnapshotRepository::loadCourseContextByIdpag` recupera dades de `inscripcions`.
2. En les quatre pàgines PAY `pagina_confirmar_facturacio_automatic.php`, `_grup.php`, `_pack.php` i `_regal.php`: origen i flags corresponents, scope autoritatiu, entrada POST, camps fiscals editables, CSRF de sessió, confirmació explícita, nonce i navegació al pagament. No s'origina cap CHARGE només per confirmar. GRUP/PACK/REGAL deleguen en `Group/Pack/GiftBillingConfirmation` i, per al bloc de receptor, `CourseBillingConfirmation::normalize`.
3. PAY i SIF imposen la mateixa condició provincial a `web/inc/CourseBillingConfirmation.php` i `sif/src/Service/CourseBillingConfirmationPolicy.php`. SIF revalida després de l'autenticació signada; `RedsysCourse/Group/Pack/GiftPaymentIntentService` consumeixen el receptor i pagador, els congelen com a `confirmed_billing` i `declared_payer`, i a reintents exigeixen equivalència (`assertSameFrozen`/polítiques delegades).
4. El constructor `LegacyCourseInvoicePayloadBuilder` prefereix `confirmed_billing`, però la via llegat sense aquesta frontera encara pot obtenir `billing.address/cp/city/province` de la inscripció. `InvoicePayloadValidator` de main comprova sobretot nom i NIF, **no** normalitza CP/població ni aplica universalment aquest guard provincial. `InvoiceRepository::insertInvoice` grava `BILLING_ADRECA/CP/POBLACIO/PROVINCIA/PAIS` una sola vegada en la creació fiscal; no és cap servei de mutació postal.
5. El document fiscal, registre AEAT, cua i PDF depenen dels fluxos d'emissió corresponents; cap prova UC-128 de MySQL, AEAT, PDF/QR o notificació real s'ha executat. La traça de canvis d'adreça i la propagació a WEB/INTRA per `personal_data_change_request` només tenen esquema/antecedents, no executor postal funcional acreditat.

**Error / recuperació:** PAY denega entrada host/origen, mètode o flag invàlids, CSRF/caducitat, camp obligatori absent; SIF retorna validació 422 o conflicte 409 quan el snapshot no coincideix. Una intenció Redsys amb adreça diferent o caducada requereix reconciliació, **no** editar `DS_ORDER` ni el snapshot. Després d'emetre, ni `BILLING_*` ni PDF es reescriuen: valorar UC-074/UC-005 i UC-120 segons situació. La discrepància CP–població *coneguda*, concurrència, errors de propagació, reintents idempotents i permisos d'INTRANET encara requereixen política/proves de circuit complet.

## Classificació de fitxers (comparació selectiva)

| Fitxer/família | Classificació i procedència | Acció |
| --- | --- | --- |
| `web/inc/CourseBillingConfirmation.php` i `sif/src/Service/CourseBillingConfirmationPolicy.php` | Consolidats a main per UC-014, **adaptats a #945** amb guard ES/`province`; cap equivalent literal modern a les còpies legacy | Conservar el canvi d'aquesta branca; no barrejar-hi IDOtro de #942 |
| Quatre `web/pagina_confirmar_facturacio_*.php` | **Adaptats a #945**: CSP estricta, avís ES i província fiscal visible i escapada després de confirmar | Preservar CSRF, nonce i flag; revisar navegador i host |
| `web/inc/Group/Pack/GiftBillingConfirmation.php` i polítiques SIF homòlogues | **Ja consolidats** com a delegació/revalidació de receptor; no són validació postal geogràfica | Preservar i revalidar E2E per variant |
| `web/ajax/enviarInscripcio.php` | **Adaptat** main blob `e07c92e348e414e16296e76194e1a8450722facd` vs codi-drive `8bbb14c764ca4e576ef5da61812e7a3775a5c970` (POST) vs original `2c730d9193ff36b698d341e329a8f77273e3f089` (GET) | No restaurar GET ni cópia íntegra |
| `intranet/ajax/alumnes/guardarDadesFactura_Factures.php` | **Substituït/retirat**: main `20548601e3e226e056567daea0d6f6125ac2d7e2` retorna 410; codi-drive `9c460c5f50cc575f85dbb93b0a492a7ce01bf812` edita dades després de guard; original `bf502220098c3f5151bc28c80b36c27ec0dc77b2` via GET | **No** restaurar escriptura fiscal antiga |
| `sif/src/Repository/LegacyCourseSnapshotRepository.php` | **Ja consolidat** com a lector, main blob `759ef726bd145659ccffc880d2f02915ea56491b` | No classificar com a normalitzador |
| `sif/src/Service/LegacyCourseInvoicePayloadBuilder.php` | **Ja consolidat** com a builder, blob `84e74296781706bf9a029667448b5d601957c046`; fallback no confirma receptor | Deute d'altres canals, coordinar |
| `sif/src/Service/InvoicePayloadValidator.php` | **Ja consolidat** com a validador general, blob `5d479ef1f3f91b3196929bfc97da7c1eb5bd94be`; #942 en modifica altres regles | No duplicar modificació |
| `sif/src/Repository/InvoiceRepository.php` | **Ja consolidat** com a escriptor fiscal, blob `5b988e6b8e0ff79b30ffc26389d732c21689f100` | Preservar immutabilitat |
| `InvoiceBeforePaymentFiscalConfirmation::fromPreview` a #944 | **Pendent a front propietari**: acceptació observada de `province=null` amb ES; preview/fingerprint nou abans d'emetre | Incidència per #944; no alterar #945 |
| Altres writers WEB/INTRANET/portals i executor avançat UC-128 | **Pendent de determinar** per fitxer o funcionalitat avançada realment absent | No fer promoció massiva sense decisió |

## Proves executades al tall actual

PHP CLI **8.4.24** sobre reconstrucció aïllada dels **bytes exactes de GitHub**, verificats amb `git hash-object`. Sense BD, xarxa ni credencials.

| Prova | Blob validador / runner | Resultat |
| --- | --- | --- |
| `php web/tests/uc128_billing_minimum_test.php` | `9aad13114002016b15997158dc6b364d6ebe6171` / `6f26710465d700070e97ff5e878d51c38b5f3e89` | **9/9 PASS**, lint dels dos PASS |
| `php sif/tests/run-uc128-fiscal-address-pure.php` | `eff0e093df63762a90e42ad6429a456083c7d3ba` / `ab501ff393c24cde9409b6df39a918332c82b7b1` | **11/11 PASS**, lint dels dos més autoload i exception PASS |
| `php web/tests/uc014_billing_confirmation_test.php` | token `29e6da71b943837fe7c6d281931829a1bdcde12b` / runner `a45503b746170f29cf2026635219e39d3056eef9` | **9/9 PASS**, PHP lint PASS |
| `php sif/tests/run-course-billing-confirmation-pure.php` | runner `0691d2741c042de028c7efffeca704095a8f92b5` | **9/9 PASS**, PHP lint PASS |
| Controls negatius sobre els blocs exactes de main | PAY `2ad824d326163c186003d239e42b505adcf55007` i SIF `7ef1d6981e13538cda6d0d3dc17e71651f53e373` | **FAIL esperat als dos**: main admet província ES buida |
| Revisió estàtica de les quatre pàgines actuals (8 invariants de runner i 2 nous controls escapament) | Blobs UI: CURS `e25b8e73a0c3b84d583e7f86e6d964db0acf27a5`; GRUP `0f28ae3293e96ed156a77c9d0afd29220891b825`; PACK `e11f00a46677bb3033b79267a0cc91575a0ac8b4`; REGAL `274a4bc32edbbd557f2c7300f5b32e94c4e014d3` | **4/4 PASS ESTÀTIC** |
| GitHub Actions del HEAD inicial `bc6b122...`, run `38838293153` | Jobs 8.2/8.4 `steps=[]`, log no disponible (404) | **FAIL CI sense execució demostrada**; no és prova de regressió PHP |
| Node runner complet i PHP lint de les quatre pàgines, PHP 8.2 | S'han activat tests focals al workflow, però no acreditats executats remotament | **NO EXECUTAT** localment |
| MySQL 8, HTTP real, navegadors/CSP efectiva, REDSYS, AEAT, PDF/QR, SMTP, E2E, PRE/PROD | Entorns i proves ajornades | **NO EXECUTAT** |

**TOTAL executat del HEAD actual: 38/38 PHP PASS** (9 PAY UC-128 + 11 SIF UC-128 + 9 PAY UC-014 + 9 SIF UC-014), `node --check` PASS i 4/4 PASS de revisió estàtica UI. Els 41 PASS del dossier 01 i de l'evidència antiga pertanyen **només** als blobs i al HEAD històrics, **SUPERATS PARCIALMENT PER aquesta revalidació**; no sumar-los amb el 9+11 d'ara. El contracte nou guarda `country=ES => province no buida`, no la consistència CP–població.

## Pendents sense crear fronts competidors

- **#944/UC-069:** corregir la preview de l'operador de `province=null` i exigir reacceptació amb nou fingerprint en fitxers d'aquest front, no en #945. Prova: ES sense província ha de fallar abans del consentiment auditat; ES amb província correcta, actor autoritzat i rollback/replay.
- **#942/UC-087:** validar tipus NIF/IDOtro, país del document i mapper AEAT, gate internacional OFF. No obrir vendes internacionals pel fet que UC-128 accepti el format de país.
- **#935/#852/UC-112 i serveis de pagament:** intent PENDING antic, caducitat, comparació de snapshot i recuperació sense duplicar factura ni charge. No tocar aquests serveis des de #945.
- **UC-069/UC-120/UC-074/005:** permisos, canvis d'adreça després d'emetre, auditories i correcció fiscal; faltaria verificació de tots els canals.
- **Decisions pendents:** camps fiscals legals per país/tipus de factura, quan una discrepància postal coneguda obliga a revisió humana, rol/autoritat de confirmació i política de canvi després de crear `DS_ORDER`. **PENDENT VALIDACIÓ FISCAL** on pertoqui.
- **Entorns:** característiques reals de PAY-DEV/WEB-DEV, confirmació navegador/CSP i formularis, dades de prova sense PII, esquema MySQL de cada entorn, reintents signats, E2E i camps de documents. **No** executar cap migració ni activar flags per aquest lot.

**Lliurament:** DRAFT #945 amb correcció d'UI i guard a PAY/SIF, regressions focalitzades habilitades i dossier/evidència vinculats. Sense merge a main, deploy, FTP, migració, flags ni mutació d'`original/` o `codi-drive/`. No declarar UC-128 finalitzada.
