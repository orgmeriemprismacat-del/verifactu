# GENERAL · regal i mapper fiscal central · 11-10-2026

> **Port selectiu al main actual (11/10/2026).** Els recomptes de PHP/MySQL i SHAs a continuació són evidència històrica de la #559, no execució del nou HEAD. El test del worker de regal ja fallava al control anterior (65 PASS / 1 FAIL en el lot local); la UC-017 no queda tancada ni autoritzada per preproducció.


**Propietari:** Codex GENERAL, frontera UC-017/UC-001. **Branca:** `codex/gift-central-fiscal-contract-2026-10-10`. **Commit de codi:** `2009978fb9a64e9cdca5eeca72c6352f62da0284`.

El FAIL de regal descobert a [#459](https://github.com/orgmeriemprismacat-del/verifactu/pull/459) provenia d'un contracte antic: el builder afegia `aeat_fields/aeat_header`, prohibits pel validador central. L'enricher ara transporta `tax_code` i `tax_regime_key` a les línies fiscals i conserva l'exempció del payload. El mapper central construeix el registre oficial i hi incorpora la identitat del servidor.

**Resultat local final: 65 PASS / 1 FAIL, exit 1.** Les vuit proves del contracte de regal passen; la fallada restant del worker també es reprodueix abans d'aquest patch. No es declara verda la bateria completa ni tancada UC-017.

## Canvi delimitat

| Fitxer | Canvi i límit |
|---|---|
| [GiftAeatInvoicePayloadEnricher.php](../../sif/src/Service/GiftAeatInvoicePayloadEnricher.php) | Deixa de fabricar arbres AEAT; passa els codis fiscals de configuració a les línies. Conserva la signatura del constructor i els controls de configuració previs |
| [GiftAeatInvoicePayloadEnricherTest.php](../../sif/tests/Integration/GiftAeatInvoicePayloadEnricherTest.php) | Comprova dades de domini, snapshot persistit, identitat runtime, Redsys amb staging/replay, composició manual configurada i rebuigs |
| [IssueInvoiceTest.php](../../sif/tests/Integration/IssueInvoiceTest.php) | Completa la fixture de preproducció amb adreça postal sintètica de l'emissor, exigida pel main incorporat durant aquest lot |

La classificació existent no es reescriu silenciosament. `LegacyGiftInvoicePayloadBuilder` i `GiftPurchaseCommercialStager` fixen `EXEMPT/E1`; una configuració d'exempció contradictòria es rebutja. També es rebutgen codis de línia ja presents que contradiguin la configuració. Els catàlegs de valors admesos continuen sent els existents; les proves amb codis alternatius només comproven transport de dades, no n'aproven l'aplicació fiscal.

Les assercions del registre oficial es comproven després de persistir-lo, on correspon al contracte central. El test utilitza deliberadament identitats diferents al constructor antic i al runtime: només la segona arriba al snapshot. La configuració antiga continua validant-se per compatibilitat, però no selecciona emissor/productor ni substitueix un runtime absent.

No canvien el mapper central, validador, guard destructiu, staging, ledger, worker, endpoints, esquemes ni `original/`.

## Consumidors i concurrència

- Construccions directes de l'enricher: `sif/scripts/preview-redsys-gift.php`, `process-redsys-gift.php` i `process-redsys-callback-queue.php`, a més dels tests. La signatura actual es conserva; aquests scripts no canvien.
- `RedsysGiftInvoiceService` rep el builder configurat. `ManualGiftInvoicePayloadBuilder` accepta el mateix builder per injecció. Les seves referències comercials, metadades, imports i identitats de pagament es conserven.
- **Límit manual:** els CLI `preview-manual-gift.php` i `process-manual-gift.php` encara construeixen el builder per defecte, sense enricher. Continuen fallant de forma tancada en entorn qualificat. La prova nova cobreix la composició amb builder explícitament configurat; no acredita aquests CLI en preproducció.
- [#166](https://github.com/orgmeriemprismacat-del/verifactu/pull/166), head `c85b6ea14abed733e10046d8aa34d0abf82bce52`, comparteix l'enricher, builder i tests. El blob de l'enricher `e48eee4f28713d07848917acd8d2c130bb27fe6a` coincideix amb l'antic de main i encara fabrica arbres natius. No se n'ha importat la candidata.
- [#229](https://github.com/orgmeriemprismacat-del/verifactu/pull/229), head `39cdc906581fe14112175e27ca3deec4139695e6`, comparteix builder i consumidors manuals, però no l'enricher en la llista de canvis consultada. La candidata divergent no s'ha fusionat.
- #340/#267 comparteixen el worker CLI; aquest lot no el modifica. #543 modifica peces del ledger/pagament, però cap dels tres fitxers d'aquest lot; cal coordinar-hi el diagnòstic de dates abans d'ampliar l'abast a `InvoiceService`.
- La cerca de PR obertes amb `UC-017` al títol no retorna candidats; no és prova d'absència de feina en altres xats. Les branques alienes no s'han modificat.

## Bases, main i composició exacta

La branca parteix de **#459 a `d758374e8a21e9ae7448b9289c59f01d10f004c2`**, sobre main `ebee4d34b01edf27a6aa2dc9d8d68a8dd5ce0ac4`. La nova PR s'adreça a la branca de #459 per separar la preparació segura de fixtures del canvi funcional de regal. No s'ha reescrit la branca de #459 ni traslladat en bloc els canvis posteriors de main.

Durant la pausa main ha avançat a **`5a9e3394762e6d44e273b955dd19c6f81fb4b2ef`**. Contrastats protocols, decisions, índexs i dependències: els tres fitxers del lot no han canviat a main, però sí `FiscalSnapshotFactory`, `InvoicePayloadValidator` i configuració. El nou snapshot exigeix dades postals de l'emissor/receptor en entorn qualificat; les fixtures s'han completat, sense retirar el guard. Els canvis del catàleg de tipus no s'alteren.

Validació final d'integració: exportació de **1.087 fitxers de `sif/` amb bytes Git exactes** d'aquest main, més els tres fitxers del lot. `IssueInvoiceTest` inclou la preparació segura de #459 i les noves dades postals. Els tres fitxers superposats s'han comparat byte a byte amb el workingtree abans de registrar-los al commit de codi indicat; Git conserva la normalització habitual dels salts de línia.

**#391 ja està fusionada** en aquest main: aquesta execució no afegeix migracions candidates ni patches #399/#458. És una composició d'integració amb main, no una afirmació que tot el checkout antic de la branca hagi estat actualitzat o que el HEAD s'hagi provat remotament.

Contrast immediat abans de publicar: main `cafd7e4d0daf801680ba972d0752105dbce7767b`. L'únic fitxer SIF canviat des de la base final provada és `RectificationIntranetProxyContractTest.php`, fora de les 13 classes seleccionades; no hi ha canvis als components productius provats ni als protocols/decisions examinats. No es reetiqueta el SHA realment executat.

## Proves executades

PHP **8.4.22**, MySQL **8.0.40** nou i sintètic a `127.0.0.1:13322`, base local `sif_test_general`, credencials efímeres i AEAT desactivat. Els noms auxiliars del runner són locals de QA; no identifiquen ni validen els esquemes reals del hosting. Warnings convertits en excepcions i restauració dels **14** valors d'entorn observats verificada.

| Bateria final | PASS | FAIL |
|---|---:|---:|
| Contracte de regal actualitzat | 8 | 0 |
| Emissió `IssueInvoiceTest` | 19 | 0 |
| Builder legacy de regal | 7 | 0 |
| Servei Redsys de regal | 5 | 0 |
| Servei manual de regal existent | 4 | 0 |
| Intencions Redsys/staging de regal | 10 | 0 |
| Worker de regal amb callback/replay | 0 | 1 |
| Fluxos i unitàries del mapper central | 8 | 0 |
| Contractes estàtics dels quatre CLI de processament/preview | 4 | 0 |
| **Total** | **65** | **1** |

La prova nova Redsys en entorn qualificat comprova una sola factura, registre, transacció, assignació, operació, entitlement i enllaç de línia després del replay, conservant els UUID. El flux manual configurat comprova emissió i replay amb data/hora completa. Els casos negatius cobreixen identitat runtime absent amb rollback, injecció dels tres camps natius, configuració absent/invàlida i contradiccions de classificació.

Control abans/després sobre el mateix main: els vuit mètodes de regal nous/actualitzats amb l'enricher antic donen **2 PASS / 6 FAIL**. El worker afegit al control també falla: baseline total **2 PASS / 7 FAIL**. Després del patch els sis FAIL causals del regal passen i el worker manté la mateixa fallada. La baseline fa servir les fixtures noves per aïllar el canvi de producció.

Lint dels tres PHP i `git diff --check`: correctes. Durada final amb inicialització i aturada: **116,4 s**. MySQL aturat i absència de procés/listener residual comprovada. Els quatre tests CLI només inspeccionen fonts; no s'han executat enviaments AEAT, HTTP real, desplegaments ni correus.

## Dos límits independents conservats

1. `RedsysGiftWorkerEndToEndTest.php:110` espera `false` a `gift_entitlement.idempotency_reused` en la primera resposta, però rep `true`. Es reprodueix abans i després amb main actual; la resta d'aquell mètode no queda acreditada. No s'ha modificat ni suavitzat aquesta asserció. Propietat: UC-017/UC-003 i servei d'entitlements.
2. El primer assaig del nou test manual usava `movement_date=2026-06-10`: la primera emissió funciona, però el replay retorna 409 perquè el valor persistit incorpora l'hora i `InvoiceService` compara la cadena literal. Un diagnòstic addicional sobre el codi anterior, en `test` i sense enricher, reprodueix el mateix error i conserva una sola factura. La prova de composició usa ara la data/hora completa, com el cas manual existent; la limitació de dates sense hora continua pendent de GENERAL/UC-001/UC-002. No s'ha canviat el ledger en aquest lot.

El primer assaig del 10/10 donava 64 PASS / 2 FAIL; el segon, amb data completa, 65 PASS / 1 FAIL sobre la base antiga amb #391 només a QA. L'execució final de l'11/10 repeteix **65/1** sobre el main actual amb #391 integrada. Les proves de la base antiga no es presenten com a proves del main nou.

## Evidència i estat

Evidència local ignorada a `sif/var/qa-gift-central-20261010/`, intents v1/v2/v3 preservats. Els digests de stdout v2/v3 coincideixen perquè els missatges/resultats són idèntics; les fonts i l'entorn de cada intent s'identifiquen separadament a dalt.

| Artefacte final | SHA-256 |
|---|---|
| `attempt-v3/before.log` | `9ac29683e938e6ad3a8592f2a52497722f57f859ca45001cbfc4d4ddbe205a16` |
| `attempt-v3/sif-suite.log` | `20545c3f70a63e7416bde93fef65767c28a4c3f384b1fbdc8639c7161b951cdd` |
| `attempt-v3/sif-suite.stderr.log` | `e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855` (buit) |
| `run-targets.php` final | `89d8bde443aec39011890b017bcf2ffce2b084805cd58cdc0a38f6ae7caaef34` |

**DOCUMENTAT / IMPLEMENTAT:** contracte de dades fiscals de regal i fixtures completes. **PROVAT:** 66 mètodes seleccionats i diagnòstic de data manual. **VERIFICAT:** els 65 casos PASS, incloent persistència fiscal de regal, snapshot central i replay Redsys configurat. **PENDENT:** expectativa del worker, dates manuals, configuració dels CLI manuals, CI executable del HEAD, rebase/integració amb #459 i gates E2E. **DESPLEGAT:** no; candidata DRAFT, cap merge d'aquest lot.

La fallada F04 de #399/#459 queda resolta en la composició local descrita. No s'ha repetit la suite global ni recalculat el resultat històric 1.694 PASS / 31 FAIL. El CI del HEAD publicat es registrarà a la PR.
