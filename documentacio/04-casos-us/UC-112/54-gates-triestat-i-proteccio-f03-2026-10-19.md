# UC-112/54 · Recuperació de proves multicanal després de #1151 (19/10/2026)

**Estat: CANVIS DE PROVA IMPLEMENTATS EN PR #1096, NO A `main` · PROVES NATIVES FOCALITZADES PASS · UC-112 GLOBAL PARCIAL/NO-GO E2E.** Aquesta auditoria conserva les decisions fiscals i els dossiers històrics; no activa F-03, places, nous pagaments ni cap circuit de recuperació sense verificació bancària.

## Baseline i propietat dels canvis

- `main@2e896a69ed75921cf65d157b1264f8590341eec5` (consultat de nou), [PR #1096](https://github.com/orgmeriemprismacat-del/verifactu/pull/1096) **OPEN/DRAFT/NO MERGED**.
- `sif/tests/run-uc112-selective-offline.php`: `3147a8863bc984fff49a94f87562a056e1b20cef` → **`38c2399c9fb758d59a922b998ca16ff307a5a94e`**; [commit `e1e04d5e`](https://github.com/orgmeriemprismacat-del/verifactu/commit/e1e04d5e0f57b2b277692cc0513e535803f34ec5).
- `sif/tests/run-uc112-selective-integration-scope-no-db.php`: `4b867b68ce9708822d599e62cd8d3231d756aea9` → **`0434077aa52e4c1977f83e2271a8ec5ec913f18b`**; [commit `324b27fc`](https://github.com/orgmeriemprismacat-del/verifactu/commit/324b27fcbf05a49789884b1225807fcdd6c4a1b2).
- Cap dels dos fitxers se solapa amb els deltes de les PR propietàries #976 (GRUP), #856 (PACK/F-01), #1010, #935, #989 ni les peces selectives ja integrades a #1151. **No s'ha modificat cap PHP productiu en aquest lot**.

## Defecte A · El codi 2 del fill no és FAIL

El runner pare diferenciava bé els fitxers físicament absents, però fins ara **comptava com FAIL qualsevol subprocess amb codi no zero**, encara que el mateix fill hagués emès correctament `exit 2 = NO EXECUTAT/prerequisit no disponible`. La classificació actual és:

| Resultat del subprocess | Recompte al pare | Resultat global si no hi ha altres errors |
| --- | --- | --- |
| `exit 0` | PASS | PASS només si s'han executat tots els esperats |
| `exit 2` | NO EXECUTAT | `exit 2`, cap fals FAIL |
| `exit 1`, `255` o qualsevol altre codi anòmal | FAIL | `exit 1`; un error PHP no s'amaga com a absència |

Es conserven els **8 processos del `--course-only`** i els **34 de la suite multicanal**, amb el control de cardinalitat ja implementat. No s'ha afluixat cap comprovació del flux de cobrament o del paquet.

**Executat en PHP 8.4.24 CLI** sobre el blob exacte del runner: `php -l` PASS, **13/13 autoproves PASS**, `--course-only` **8 PASS/0 FAIL/0 NO EXECUTAT, exit 0**. Gate general sobre checkout parcial: **8 PASS/0 FAIL/26 NO EXECUTAT, exit 2**. Proves locals de mutació, sense publicar els mutadors: forçar un fill a `exit 2` produeix **7 PASS/0 FAIL/1 NO EXECUTAT, exit 2**; forçar `exit 1` o `255` produeix **7 PASS/1 FAIL/0 NO EXECUTAT, exit 1**. Després es restaura el test original i es comprova `git hash-object = 581b06de8fa035747922e0fe2a8e49005450e32b`, amb 8/8 PASS. Això distingeix prerequisit i fallada **sense falsejar el resultat global**.

## Defecte B · El test F-03 confonia una revocació amb activació

Des del merge selectiu [#1151](https://github.com/orgmeriemprismacat-del/verifactu/pull/1151), `RedsysPaymentIntentService.php@516fd963e7b4d9b43b50977a4219a53ed23cd01c` **ha de** consultar `GroupSchoolPayerTakeoverGuard` per impedir reobrir l'antic CURS/GRUP quan una escola ha assumit irrevocablement el pendent. Un test UC-112 encara exigia l'absència de la classe, i hauria donat FAIL amb el main correcte.

**SUPERADA PER aquest contracte de proves** únicament l'assercció «F-03 school takeover implementation NOT imported into generic». Ara es comprova conjuntament: existència del guard original CURS i GRUP, estat `COMMITTED` a `group_school_payer_assumption`, denegació de l'enllaç antic i la llista genèrica estricta `['PACK', 'WITHDRAWN_COURSE_DEBT']` a `RedsysGenericIntentSourceGuard.php@5094e460c066267700684370f57664d29baa756e`, aplicada per `/api/redsys/intents/create.php@1b64fdab5f1cc029dc0626d135e8c196148c97c2`.

**PASS verificat:** 10/10 predicats de font sobre blobs autenticats de GitHub i **6/6 fixtures PHP natius del mètode pur extret**, incloent absència de barrera CURS, GRUP, ledger COMMITTED, ampliació il·lícita de fonts i supressió del control API. La fixture PHP executada és una **extracció fidel**, no el fitxer de test complet executat dins del checkout. El test complet encara necessita tots els fitxers del paquet SIF.

La **protecció** F-03 de `main` no és un **GO** d'alta/assumpció fiscal ni de cobrament escolar. Els seus flags, migració opcional i condicions DEV/TEST continuen a les seves decisions i fronts propis.

## Verificació del manifest amb l'arbre Git, sense paquet físic

La consulta recursiva de l'arbre Git del HEAD de #1096 `74deac5a48960952bee1e753d19b802541a8fe46` ha retornat **21.042 entrades, sense truncament**. Contra el blob de manifest PAY `97af56ef41c3b03c002fc9d0aed8d137c8bb585b`, s'han comprovat totes les rutes declarades: **964/964 SIF**, **124/124 WEB** i **676/676 WEB-runtime**, amb **0 absents, 0 duplicades dins de cada conjunt i 0 symlinks/gitlinks**. No s'ha llegit ni alterat cap fitxer privat d'hostings; comparació només de paths i modes Git. [Evidència remota completa](../../05-proves-i-evidencies/UC-112/2026-10-19-manifest-git-tree-1764-paths.json).

**PASS exclusivament d'existència de fonts al Git remot.** No es converteix en PASS del test PHP que exigeix les 964 fonts del manifest presents en un **checkout físic**, ni en paquet generat/paritat runtime, `php -l` de tots els fitxers o hosting validat. Les tres col·leccions poden compartir alguna ruta WEB, de manera que les 1.764 entrades són declaracions per conjunt, no necessàriament fitxers únics globals.

## Resultats complementaris i límits

- Comprovador de contractes UC-112 en V8 sobre fonts GitHub: **50 PASS/0 FAIL**; sis fixtures del comprovador **PASS**. No és Node CLI ni E2E.
- L'execució prèvia dels tres runners natius CURS després de l'enduriment 1062 segueix associada als seus SHA: **20.379 assercions PASS/0 FAIL**, com es documenta a [UC-112/53](53-runner-curs-executable-2026-10-18.md). No s'han recomptat com a noves.
- **NO EXECUTAT:** tota la suite de 34 subprocessos sobre un checkout complet (el checkout local només conté fonts del subconjunt CURS); la comprovació física de **964 rutes SIF del manifest**; el fitxer de test F-03 sencer contra el paquet; MySQL real amb dues sessions; callback signat Redsys/banc; worker, CHARGE, factura, AEAT, PDF/QR, outbox/SMTP; DEV/PRE/PROD, migracions i desplegament.
- [Evidència JSON amb SHA, mutacions i límits](../../05-proves-i-evidencies/UC-112/2026-10-19-reconciliacio-f03-i-subprocessos-triestat.json).

**Regles que NO es modifiquen:** [DEC-UC112-RENEWAL-2026-10-16-01](../../../00-control/01-governanca/DEC-UC112-RENEWAL-2026-10-16-01.md), que exigeix verificació bancària expressa, definitiva i auditada del tancament sense càrrec; DEC-UC106 de matrícula persistent; UC-115 reserva de places **PAUSADA**. Els deltes F-01/F-03 multireceptor i GRUP/PACK no es reimplementen en aquest lot.

**Estat d'entrega:** codi de l'UC-112 CURS i proves propietàries consolidades en **#1096**, pendent de promoció i qualificació d'entorn, **NO MERGED**. No s'ha efectuat merge, DDL, activació de flags, transferència FTP, consulta bancària o desplegament.
