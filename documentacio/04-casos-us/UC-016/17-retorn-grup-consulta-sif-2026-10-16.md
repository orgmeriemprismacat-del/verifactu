# UC-016 · Retorn segur Redsys GRUP i consulta real de l'estat SIF (16/10/2026)

> **REVALIDACIÓ 17/10/2026 · política d'assignacions SIF (estat vigent):** sobre `main@89859625f94629c56d83649cf7c62358a962f22d`, la PR #1002 continua **DRAFT sense merge**. El lector `RedsysGroupPaymentStatusService` ara consulta també `pa.TIPUS_ASSIGNACIO` i `RedsysGroupPaymentStatusPolicy` exigeix `INVOICE_PAYMENT` abans de mostrar `CONFIRMED`. Una assignació amb tipus aliè o sense tipus queda `REVIEW`, sense afirmar cobrament fiscal complet. La comparació amb la política antiga (blob `669ab23e...`) reprodueix **2 FAIL** esperats del runner nou, que abans retornaven `CONFIRMED`; la candidata (blob `c9da60731f04b506e80a79597d4a5d96ba1a239a`) supera **48/48 PASS locals PHP 8.4.24**, amb runner Git exacte `909b4cfe8609d45ff815306a1178dcd6b09eb764`. Es manté el cas **101 files** de `payment_allocation` sobre dues factures i la partició en cèntims; cap límit inventat per files. [Evidència exacta 17/10](../../05-proves-i-evidencies/uc016-group-return-2026-10-17-assignacions.json). **SUPERADA PARCIALMENT** l'evidència 46 PASS del 16/10 només quant a aquest contracte nou; l'històric es conserva. Servei HTTP/MySQL/CI/E2E **NO EXECUTAT**. No canvia cap decisió fiscal ni s'autoritza deploy.
>

**Tall canònic inicial:** `main@ac7ca979e6e9019bf425f60054038c9f60a8b6d4`. **Lot:** [PR #1002](https://github.com/orgmeriemprismacat-del/verifactu/pull/1002), en branca **DRAFT**, no integrat, sense activacions. Abast: **GRUP ordinari**, un rebut/intenció `DS_ORDER` per vegada, incloent fraccions i imputació a múltiples factures ja acreditades. No incorpora UC-016A/B, F-03 escola, PACK, consumer SMTP ni una via nova de cobrament.

## Governança i regla vigent

Es mantenen [AGENTS](../../../AGENTS.md), [DEC-GOV-2026-10-11-01](../../../00-control/01-governanca/PROTOCOL-DECISIONS-2026-10-11.md), [DEC-FRAC-2026-10-11-01..06](../../../00-control/01-governanca/DECISIONS-FRACCIONAMENT-2026-10-11.md) i [DEC-INT-PACK-GRUP-2026-10-12-01](../../../00-control/01-governanca/DECISIO-PACK-GRUP-COBERTURA-2026-10-12.md). **Una factura obligatòria per IDPAG, com a regla general de #240, SUPERADA PER la decisió de cobertura fiscal del 12/10.** Un rebut confirmat té un únic `CHARGE`, però pot imputar-se a N factures, i el mateix grup pot rebre diversos cobraments legítims. Consultar un estat no crea cap factura, correu, reserva ni moviment.

L'issue de referència [#971](https://github.com/orgmeriemprismacat-del/verifactu/issues/971) acreditava al main anterior que el retorn PACK/GRUP apuntava a les pantalles generals sense un lector PAY–SIF del seu propi `DS_ORDER`; el JS `pay-course-return.js` només coneix `course_return_v1`. **Aquest lot resol la part executiva GRUP en branca**, no el retorn PACK ni el desplegament complet de #971.

## Recorregut executable introduït

1. `web/pagina_efectuar_pagament_grup_automatic.php`: després de reconstruir, confirmar i validar la intenció signada GRUP (import, `IDPAG`, `SOURCE_ID=IDPAG:n|PAID_BEFORE:cèntims`, `DS_ORDER`, `EUR`, `PENDING`), crea la capacitat **abans d'enviar HTML**. Si falla la sessió o el preflight, no prepara Redsys.
2. `web/inc/PayGroupReturnContext.php`: sessió PAY pròpia `PRISMA_PAY_GROUP_RETURN` (host-only, Secure, HttpOnly, Lax), 24 hores, 20 intents com a límit tècnic de sessió, sense renovar l'expiració en reintents. Cada intenció `DS_ORDER + IDPAG + SOURCE_ID` té un selector aleatori de 128 bits; diverses pestanyes no es confonen. Sense cookie + selector no hi ha lectura. Mai es posa `DS_ORDER`, DNI, UUID fiscal o el token de pagament a la URL.
3. Redsys rep `URLOK/URLKO` en les pantalles existents amb `?groupview=<32 hex>`, mentre `DS_MERCHANT_MERCHANTURL` continua essent el callback SIF signat. El navegador no pot confirmar cap `CHARGE`.
4. `web/respostaOkPagamentAutomatic.php` i `respostaKoPagamentAutomatic.php` carreguen **només** `pay-group-return.js` quan hi ha `groupview`. El flux CURS continua amb `pay-course-return.js` quan no hi ha `groupview`; si hi ha ambdós selectors, GRUP no fa cap consulta.
5. `web/js1619773569/pay-group-return.js` consulta només `/ajax/consultar_estat_pagament_grup.php?groupview=...` via GET, same-origin, sense cache ni redirects, amb reintents limitats, reconsulta manual i control de bfcache. No publica dades personals, números de factura ni una afirmació sobre tot el deute o el PDF.
6. `web/ajax/consultar_estat_pagament_grup.php` exigeix GET, cabeceres same-origin/AJAX, únic camp query, sessió i selector vigents. `PayGroupStatusClient` fa POST privat HMAC (rol `PAYMENT_CHANNEL`) a `/api/redsys/group-status.php`, host PAY de l'entorn i TLS validats.
7. L'endpoint SIF `group-status.php`, autenticat amb `InternalApiAuthenticator`, exigeix ordre i IDPAG, llegeix **només** `redsys_payment_intent`, notificació, cua, `payment_transaction`, `payment_allocation` i `factura`. Cap `INSERT/UPDATE`, mail o recomanació de pagar altra vegada. `RedsysGroupPaymentStatusPolicy` distingeix estats amb evidència fail-closed.

## Criteri per mostrar CONFIRMED

No es dedueix de `URLOK`, `STATUS=PENDING`, un document o un callback solt. Cal:
- intenció **GRUP** i **IDPAG/DS_ORDER/SOURCE_ID** exactes;
- notificació validada amb signatura vàlida, import i EUR coherents;
- job `PROCESSED` de la mateixa intenció i notificació, amb resultat `ok=true`, UUIDs;
- **exactament un** `payment_transaction` associat al DS_ORDER, tipus `CHARGE`, `ESTAT=CONFIRMED`, mateix import, IDPAG i UUID;
- **almenys una** `payment_allocation` sobre factures fiscalment identificades, suma dels cèntims exactament igual a l'import cobrat, incloent la factura primària del job. Cap límit artificial de 100 assignacions.
- `invoice_count` únicament per a verificar internament la resposta; el navegador rep **només** `status` i `document_status=NOT_CHECKED`. PDF/QR no s'infereix de `CONFIRMED`.

Una intenció cancel·lada amb notificació tardana, prova contradictòria, quota de notificació `INCIDENT`, imports sense traça o factura incoherent dona `REVIEW`; falta de notificació manté `PENDING` o `REVIEW` si ja ha vençut; validació en curs és `PROCESSING`; un error bancari signat dona `REJECTED`. Cap estat provoca un segon CHARGE.

## Classificació de fitxers i fonts

| Ruta/conjunt | Estat de consolidació |
| --- | --- |
| `sif/src/Service/RedsysGroupPaymentStatusPolicy.php`, `RedsysGroupPaymentStatusService.php`, `sif/public/api/redsys/group-status.php` | **Nous en branca #1002**; lector signat de només lectura, sense DDL. |
| `web/inc/PayGroupReturnContext.php`, `PayGroupStatusClient.php`, `web/ajax/consultar_estat_pagament_grup.php`, `web/js1619773569/pay-group-return.js` | **Nous en branca #1002**; frontera navegador–PAY–SIF. |
| `web/pagina_efectuar_pagament_grup_automatic.php`, `web/respostaOkPagamentAutomatic.php`, `web/respostaKoPagamentAutomatic.php`, `sif/config/pay-web-routes.php` | **Adaptats en branca #1002**, no toquen els 34 paths de #976 ni els fitxers de #954. |
| `RedsysExactMoney`, `PrismaPayUrls`, `DecimalAmount`, `InternalApiAuthenticator`, `RedsysPaymentIntentRepository`, `RedsysNotificationRepository`, `RedsysCallbackQueueRepository` | **Ja consolidats a main**, reutilitzats. |
| `codi-drive/web-actual/realitzaPagamentGrupAutomatic.php` | **Substituït**: no restaurar correus/cobraments/escriptures fiscals antigues. `original/` també immutable. |
| `sif/config/pay-domain-deployment.json` | **Pendent de promoció**, propietat de [#976](https://github.com/orgmeriemprismacat-del/verifactu/pull/976), comentari de coordinació. |
| `sif/config/pay-web-dependencies.json` | **Pendent de promoció**, propietat de [#954](https://github.com/orgmeriemprismacat-del/verifactu/pull/954), comentari de coordinació. |
| Consumer de `GROUP_RECEIPT_CONFIRMED`, auditoria de descomptes/preu brut, multireceptor | **No acreditats com a tancats**; fronts separats #902, #976 i #856. |

La comparació amb `codi-drive` i l'original és selectiva: no confondre diferències de codi canònic modern amb defectes, ni donar per executiu un dossier històric. El retorn CURS canònic (`PayCourseReturnContext`, `PayCourseStatusClient`) s'ha contrastat com a patró, no es modifica ni es converteix silenciosament en una capacitat de GRUP.

## Proves executades i pendents

**Local sobre blobs exactes Git (PHP 8.4.24, Node 22.16.0):**
- `php sif/tests/run-uc016-group-return-status-no-db.php`: **46 PASS / 0 FAIL**. Cobrament mixt, 101 assignacions, invalidacions, sessió temporal UTC, replay, fallada de factura/CHARGE.
- `php web/tests/uc016_group_return_no_network.php`: **28 PASS / 0 FAIL**. Sessió, dues pestanyes, cookie, origin/host, HMAC, errors del contracte, absència de PDF.
- `node web/tests/uc016_group_return_browser_test.cjs`: **19 PASS / 0 FAIL**. Diferència CURS/GRUP, query opac, cap POST, revisió i reconsulta.
- Sintaxi PASS de PHP reconstruïts i identificats per blob i JS amb `node --check`. Evidències/SHAs: [resultats JSON](../../05-proves-i-evidencies/uc016-group-return-2026-10-16/resultats.json).

**NO EXECUTAT:** MySQL 8 real i dues connexions, proves HTTP amb signatura privada, navegador real/cookies després de Redsys, suite fiscal completa, consum SMTP, PDF/QR, AEAT, PRE/PROD, lint del checkout complet i release complet. GitHub Actions `failure` amb `steps=[]` és **CI_BLOCKED**, no FAIL de PHP acreditat, fins a verificació dels passos.

## Configuració, dades i portes posteriors

- Revisar els manifests amb els fronts propietaris sense duplicar commits. La release PAY ha de contenir tots els nous PHP/JS privats i la release SIF els tres nous PHP. La ruta pública del SIF segueix al `sif/public/` existent, sense crear un segon document root.
- Verificar envs aïllats `web-dev → pay-dev → sif_dev`; secret HMAC de la configuració privada, HTTPS, sessió PAY persistent, proxy i cookie Lax post-Redsys, route allowlist, esquema físic compatible i nivell d'accés `PAYMENT_CHANNEL`.
- Criteris d'acceptació posterior amb proves d'entorn autoritzades: preemesa 200 EUR cobrada 80+120, nova cobertura 50+40, rebut mixt 30+20, diverses factures per un CHARGE, error postcommit/replay, dues pestanyes, retorn OK/KO no autoritatiu, valors esgotats o caducats, callback tardà a REVIEW, 2 workers simultanis, PDF no READY i destinatari de correu real.
- El dump poblat del **13/10** no s'ha de descriure com a migració històrica pendent per notes velles. Verificar per separat el writer de noves dades WEB–SIF i la reconciliació fiscal real.

**Estat final d'aquest increment: IMPLEMENTAT en branca + proves pures PASS; integració, CI, MySQL, Redsys, SMTP i E2E no acreditats; NO MERGE / NO-GO PRE-PROD / UC-016 NO TANCADA.** No s'han aplicat migracions, DDL, flags, FTP, secrets ni cobraments reals.
