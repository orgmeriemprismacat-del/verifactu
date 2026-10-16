# UC-016 — Revalidació de proves de frontera canònica WEB/PAY/SIF (16/10/2026)

**Base:** main@23d37db9ceb5b919fd9349ee1aee0c7cf9de0c0c; AGENTS.md, registre de decisions, DEC-FRAC-2026-10-11-01..06 i DEC-INT-PACK-GRUP-2026-10-12-01. **No canvia cap decisió fiscal.** Una factura única obligatòria per IDPAG està SUPERADA PER la cobertura real aprovada el 12/10.

## Defecte de la regressió actual

El fitxer `sif/tests/Integration/RedsysGroupCheckoutBoundaryTest.php` (blob anterior `d3b615646ff404c6f553e0510d3f5313a9a6d93a`) inspeccionava només fitxers històrics `codi-drive/pay-prisma-cat-canvis-verifactu` i `codi-drive/web-actual`, amb assertions que exigien `(float)` abans de Redsys i una ruta legacy fixa. Aquestes assertions no protegeixen `web/` i poden donar resultats falsos quan els dos arbres divergeixen. No són evidència que les rutes canòniques siguin incorrectes.

**Canvi:** la mateixa classe d'integració comprova `web/pagina_efectuar_pagament_grup_automatic.php`, `web/inc/SifRedsysGroupIntentClient.php`, `web/realitzaPagamentGrupAutomatic.php`, l'endpoint SIF actual i els exemples de configuració. Exigeix import de pagament en string amb cèntims exactes, ordre SIF, confirmació fiscal signada, display escapçat, flags OFF en PRE/PROD i callback legacy de custòdia/REVIEW sense escriptures fiscals/correus antics. Ja no tracta `codi-drive` com a runtime.

**Classificació:** test existent **adaptat**; les rutes `web/`/SIF que observa són **ja consolidades en main**, no s'han alterat. Històrics de codi-drive i original **substituïts com a oracle**, però preservats com a antecedent immutable. Cap promoció de codi fiscal antic.

## Resultats i límits

- **Revisió estàtica PASS** de les assertions bàsiques de client signat, imports string, guard de cèntims, DS_ORDER i callback de custòdia contra els blobs canònics de main.
- **PHP runner i lint NO EXECUTATS encara** en aquest lot de test: no atribuir PASS PHP pel fet que les cadenes es trobin als fitxers.
- **E2E, MySQL, Redsys, SMTP, PDF, AEAT i entorns NO EXECUTATS.** Sense flags, migracions, DDL ni deploy.
- La PR [#976](https://github.com/orgmeriemprismacat-del/verifactu/pull/976) continua propietària dels imports/outbox/worker GRUP. La [#1002](https://github.com/orgmeriemprismacat-del/verifactu/pull/1002) continua propietària del contracte SOURCE_ID i del retorn de consulta SIF; aquest canvi no modifica cap dels seus fitxers.
- La factura per cobertura i els receptors múltiples segueixen les decisions vigents, amb validació fiscal i E2E pendents. No implica GO de UC-016.

**Estat:** correcció de prova en branca, sense merge; UC-016 continua NO TANCADA.
