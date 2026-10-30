# UC-011 — Reconciliació de codi amb `main` per SHA, sense fusió

**Tall:** 30/10/2026. `main@25d45eeb2ac412a3871e9df3c0c547c65ac31360`; propietari UC011 `#870@c387dcf33680679e775fda08487c46cace059bc7`; estructura #1410 `76061595d66387fed6041427ac7b5bb67ebd7620`. Aquests SHA es fixen com a fotografia: una ref nova **requereix una revisió nova**, no una substitució silenciosa.

## Auditoria completa de fitxers

Les dues consultes `git/trees?recursive=1` han retornat arbres **no truncats** (26.217 entrades a main i 19.719 a la branca). Els 148 paths de `list_pr_changed_filenames(#870)` s'han creuat amb els **blobs reals** dels dos arbres:

| Classificació | Fitxers |
|---|---:|
| Només a la branca UC011 | **126** |
| Existeixen a main i UC011, SHA diferent | **21** |
| Mateix SHA als dos costats | **1** |
| Eliminats de la branca | **0** |
| **Total** | **148** |

La llista íntegra de paths, SHA de main/owner i estat està al [manifest de reconciliació](../../05-proves-i-evidencies/UC-011/2026-10-30-matriu-integracio-main-148-paths.json). **No és una ordre de copiar-los**, sinó la base verificable per preparar una integració selectiva sense perdre treball d'altres UCs.

## Prioritats de reconciliació

1. **Importador de factura històrica i domini decimal.** `HistoricalInvoiceMigrationService.php`, `HistoricalInvoicePayloadBuilder.php` i `HistoricalInvoiceMigrationRepository.php` existeixen a ambdós costats amb SHA diferent. No copiar els fitxers UC011 damunt del `main` actual. Cal preservar alhora la validació decimal estricta, idempotència material, la numeració fiscal i les dependències del main.
2. **Custòdia dels originals.** `HistoricalInvoiceMigrationRepository.php` a main encara declara `insertDocument()`, mentre que la candidata UC011 separa custòdia del writer. No reintroduir falsos `ARCHIVED` ni considerar un PDF generat com a original històric. La decisió i el contracte de custòdia han de conciliar-se abans del merge.
3. **Claims, originals R, seqüències i errors.** `HistoricalInvoiceLegacyCoveragePreflight.php`, l'adaptador i les proves d'integració difereixen. La branca propietària exigeix `readyForControlledImport()` i el backfill/ledger canònic de #1410; no crear claims rivals, numeradors o un segon gate.
4. **Entrades CLI històriques.** Els tres `sif/scripts/*historical*` ja existeixen a main, però amb blobs diferents. Cal portar-hi la protecció de fonts del dossier 29 i el COUNT estricte del dossier 30 per **merge selectiu**, no per substitució global.
5. **126 paths nous.** Les eines SELECT-only, els dos generadors privats de revisió i diversos tests són additius segons aquest tall. Poden preparar-se en lots d'integració, però només després d'inspeccionar les importacions/dependències que fan servir; no és certificar que 126 paths s'executin íntegrament a main.
6. **`TransactionRunner.php`.** És l'únic fitxer del diff amb SHA exactament igual a main. No crear una còpia ni sobrescriure aquesta autoritat compartida.

## Criteris de desenvolupament i estat

Segons `DEC-GOV-UC-DEV-2026-10-16-01`, `DESENVOLUPAMENT ACABAT` exigeix codi i contractes necessaris integrats en un recorregut canònic, no sols proves en una branca. **Per a la UC-011 global, la qualificació continua PENDENT D'INTEGRACIÓ/CONCILIACIÓ**, a banda dels gates fiscals materials independents.

**Implementat i provat en aquest torn:** dos generadors de review-only amb SHA dels bytes realment llegits i 37 regressions Python. **No fet:** fusió de cap dels 21 overlaps, execució fiscal real, aprovació individual dels documents, MySQL8 de destí, migracions #1410, verificació PDF, dades de pagament o desplegament.

**NO-GO:** `#870` segueix DRAFT/no fusionable; aquesta matriu no és autorització per fer un merge, rebase o importació automàtics.
