> **UC-016 · procedència de factura anterior (20/10/2026):** la [PR #1099](https://github.com/orgmeriemprismacat-del/verifactu/pull/1099) conserva l'ID literal de `FACTURA_RELACIONADA` abans de construir `fact_rels`, en lloc de fer un cast PHP permissiu. Prova ampliada amb 8 vectors nous, **runner real NO EXECUTAT**. Casos malformats fail-closed; cap escriptura de BD ni merge. DRAFT / NO-GO.

> **UC-016 · preflight del rebut GRUP (19/10/2026):** [Dossier 34 — verificació de signatura, resultat, IDPAG i import abans del staging](34-preflight-rebut-grup-abans-staging-2026-10-19.md) i [evidència no-DB](../../05-proves-i-evidencies/UC-016/2026-10-19-grup-frozen-prestage-local.json). La #1099 consumeix el mateix blob de la #976 i manté els guards transaccionals finals. **29/29 PASS únicament en PHP local reproduït**, runner versionat de 32 comprovacions i proves d'entorn NO EXECUTATS. DRAFT / NO-GO.

> **UC-016 · correu GRUP receipt-only (19/10/2026):** [Dossier 33 — identitat literal del grup a l'outbox](33-idpag-notificacio-rebut-2026-10-19.md) i [evidència](../../05-proves-i-evidencies/UC-016/2026-10-19-outbox-idpag-literal.json). La #1099 consumeix el mateix blob de #976 per rebutjar `IDPAG` ambigu en snapshot i CHARGE, preservant `GROUP_RECEIPT_CONFIRMED` i el compositor únic. 13/13 PASS **només en parser PHP aïllat**; runner complet, MySQL i SMTP NO EXECUTATS. **DRAFT / NO-GO**.

> **UC-016 · elegibilitat del curs a SIF (19/10/2026):** [Dossier 32 — control GTAF i forma estable del snapshot](32-gtaf-curs-abans-snapshot-2026-10-19.md), [evidència](../../05-proves-i-evidencies/UC-016/2026-10-19-course-gtaf-check-no-db.json). Promogut des de #976: la SIF replica el filtre GTAF de WEB i no afegeix la clau a l'intent congelat. Proves 7/7 PASS **només en mètode aïllat PHP**, no E2E ni MySQL real. **DRAFT/NO-GO.**

> **UC-016 · codi fiscal i IDPAG literal (19/10/2026):** [Dossier 30 — descompte/net i identitats congelades](30-snapshot-descompte-coherent-2026-10-19.md), [dossier 31 — callback i staging IDPAG literal](31-callback-idpag-literal-2026-10-19.md). A la integradora #1099 es reutilitzen exactament els blobs de la propietària #976, amb `GroupSchoolPayerTakeoverGuard` de main preservat. **32/32 + 38/38 PASS només de mètodes purs aïllats en PHP local; runners Git de 218+51 casos NO EXECUTATS**. DRAFT / NO-GO global.

> **UC-016 · saldo individual SIF (19/10/2026):** [Dossier 29 — comprovació `PAGAMENT <= A_PAGAR` per inscripció abans de snapshot](29-saldo-inscripcio-sif-2026-10-19.md) i [evidència sense BD](../../05-proves-i-evidencies/UC-016/2026-10-19-member-balance-offline.json). A la #1099, promogut des de la propietària #976 amb la regressió del lector SIF; **15/15 PASS només en reproducció PHP aïllada**, no test integral ni entorn. DRAFT / NO-GO global.

> **UC-016 · correcció de staging GRUP (19/10/2026):** [Dossier 28 — precisió fiscal de brut/descompte/net i reús](28-stager-imports-exactes-2026-10-19.md) i [evidència no-DB](../../05-proves-i-evidencies/UC-016/2026-10-19-stager-exact-money-no-db.json). Implementat a la integradora DRAFT #1099 com a promoció del mateix blob de #976. **55/55 proves aïllades PASS** amb PHP 8.4.24 normal i `php -n`; runner productiu/checkout complet, MySQL, Redsys i entorns NO EXECUTATS. **NO MERGED, NO-GO global.**

> **REVALIDACIÓ VIGENT UC-016 · 18/10/2026, post-main `2e896a69ed75921cf65d157b1264f8590341eec5`:** [Dossier 27 — consolidació executable WEB–PAY–SIF, SHA de fonts, comparació original/codi-drive/main, moneda, UI, retorn i recuperació](27-consolidacio-executable-post-main-2026-10-18.md) i [evidència delimitada d'execució](../../05-proves-i-evidencies/UC-016/2026-10-18-post-main-grup-1099.json). Correccions **només a [PR #1099](https://github.com/orgmeriemprismacat-del/verifactu/pull/1099)**: import GRUP canònic sense float, preservat guard de replays escolars, span de nom, pagador declarat, recuperació i identificació fiscal, fitxa `SUPERADA PER`, i tests. **NO MERGED / NO DEPLOYED / NO-GO UC global:** no s'ha executat el runner integrat PHP/Node en checkout real, MySQL8, Redsys, SMTP ni els tests d'entorn. Aquest apartat **SUPERADA PARCIALMENT** les fotografies posteriors que encara assenyalen com a absents aquests deltes; històric conservat a continuació. Multi-receptor F-01/UC-088 sense executor N-F1/1 CHARGE ni validació fiscal segueix fail-closed.

> **Revalidació del 18/10/2026 (main@69f3696fcd0d):** [dossier 25 — unió additiva de manifest PAY i 7 dependències SIF exactes de main](25-reconciliacio-manifest-main-2026-10-18.md). El defecte del dossier 24 de 7 rutes perdudes queda **SUPERAT EN BRANCA #1099**, no a main. Altres defectes i proves segueixen pendents; **DRAFT / NO-GO / sense merge**.

> **Reauditoria del 18/10/2026 (main@055e37d7):** [dossier 24 — manifest main/#1099, recorregut, defecte WEB i resultats](24-reauditoria-main-release-view-2026-10-18.md). El nucli SIF ja és a main, però la #1099 perd 7 rutes del manifest actual; checker no mutador [uc016-main-manifest-union-check.cjs](../../../sif/tests/uc016-main-manifest-union-check.cjs) executat en offline. Les lectures WEB no comprovades pertanyen a #1078, i F-01 continua incomplet. **SUPERADA PARCIALMENT** la compatibilitat de release afirmada pels SHA antics; no s'ha fet merge, desplegament ni activació. **NO-GO**.

> **UC-016 / UC-015 — integració conjunta sense pèrdua de main (17/10/2026):** [dossier UC-015/35](../UC-015/35-consolidacio-selectiva-codi-pack-grup-main-2026-10-17.md). Recomposta la candidata #1099 sobre main actual conservant 146 fitxers PACK/GRUP i els guards de l'altre front; nou origen PAY abans del primer SELECT compartit. Manifests additius: 961 SIF / 124 WEB / 674 WEB-runtime / 78 PAY. Proves Git tree i estàtiques PASS; proves natives, multireceptor, entorn i desplegament PENDENTS. **NO-GO; no merge a main**.

# UC-016 — Pagament de grup (GRUP)

> **REVALIDACIÓ SELECTIVA DEL 17/10/2026 — [dossier 23](23-consolidacio-selectiva-main-2026-10-17.md).** S'ha publicat una **candidata en branca**, sense merge ni deploy, que reuneix els guards de #1051, el retorn PACK read-only de #1006, el ledger de correu de #1017, les defenses F-01 de #856 i la vista WEB de #1078. Els serveis GRUP centrals de #976 comprovats són ja byte-idèntics a main i no s'han duplicat. **SUPERADA PARCIALMENT** qualsevol lectura dels apartats històrics següents que afirmi que aquests canvis continuen sense una candidata conjunta; **continua cert que NO estan integrats a main**. Multi-receptor fiscal, proves natives/entorn i GO segueixen pendents. [Evidència estàtica separada](../../05-proves-i-evidencies/UC-016/2026-10-17-consolidacio-selectiva-static.json).

**Estat al 17/10/2026:** circuit WEB/PAY en consolidació, **UC global NO TANCADA · NO-GO PRE/PROD**. No s'ha autoritzat activar el tall GRUP, fer merge de branques grans, publicar una release ni migrar dades.

## Fonts de veritat i vigència

- [Decisió de cobertura fiscal PACK/GRUP](../../../00-control/01-governanca/DECISIO-PACK-GRUP-COBERTURA-2026-10-12.md) — **DEC-INT-PACK-GRUP-2026-10-12-01**: la regla general «una factura per IDPAG / tot el grup al primer cobrament» de #240 està **SUPERADA PER** cobertura fiscal efectiva, fraccions i destinatari real.
- [Decisions de fraccionament](../../../00-control/01-governanca/DECISIONS-FRACCIONAMENT-2026-10-11.md) — **DEC-FRAC-2026-10-11-01..06**: cèntims exactes, rebut real únic `CHARGE`, `payment_allocation` traçables; no refacturar cobertura legítima anterior.
- [Fitxa funcional reconciliada](01-fitxa-tracabilitat-2026-10-09.md) — antecedents conservats, no restaura V1, historial `original/` i `codi-drive/` només consultat.
- [Reauditoria i implementació selectiva](21-reauditoria-main-i-regressio-monetaria-2026-10-17.md) — SHA, recorregut i dependències; [evidència offline](../../05-proves-i-evidencies/uc016-pay-scope-2026-10-17/resultats.json).

## Responsabilitats d'integració

- **#1051 (DRAFT):** checkout WEB/PAY SIF-only, origen PAY i callback signat exacte, deute per membre, nonce i identitat, resposta SIF tipada, retorn GRUP sense crear nous cobraments; tests offline. **No integrat a main.**
- **#976 (DRAFT):** settlement SIF, cobrament/factura/ledger i manifest compartit. Imports `float` i migració/coordinació pendents. No copiar globalment el manifest antic sobre main.
- **#1017 (DRAFT):** revalidació d'assignacions confirmades abans del correu al responsable. SMTP real OFF.
- **#856 (DRAFT):** frontera i executor fiscal multireceptor incomplet, pendent decisió i validació fiscal.
- **#1006 (DRAFT, UC-015 PACK):** retorn PACK opac. Toca **la mateixa** `web/pagina_efectuar_pagament_grup_automatic.php` que #1051; cal integrar els dos hunks propietaris de PACK **selectivament**, sense substituir el checkout GRUP, no reactivar el callback V1 ni fer merge d'ambdues branques a cegues.

## Gates pendents abans de GO

Cal confirmar release `--require-complete`, configuració d'entorns WEB/PAY/SIF, MySQL 8 amb dades reals i concurrència/doble worker, callback Redsys signat i replays, cobertura fiscal mixta/per receptor, PDF/QR/AEAT, recuperació postcommit i transport SMTP controlat. Els tests natius PHP offline o els asserts estàtics **no** acrediten aquests gates. Els jobs de GitHub Actions observats amb `steps=[]` tampoc no han executat tests.

**No integrar com a complet un component existent només en PR. No executar DDL, FTP, flags, diners o emails reals sense autorització.**
