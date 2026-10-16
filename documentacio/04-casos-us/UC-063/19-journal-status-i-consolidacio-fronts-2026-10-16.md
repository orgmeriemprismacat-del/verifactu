> **SUPERADA PER la consolidació de codi del dossier 20 (16/10/2026):** [lector únic i quarantena resolta en candidates](20-lector-unic-journal-resolt-2026-10-16.md). El probe original s'ha reexecutat (8 PASS/8 FAIL); ara 36 casos PASS i un mateix lector als fronts #993/#998/#1001. Històric i límits d'entorn preservats a continuació.

# UC-063 · Quarantena signada i consolidació dels lectors d'estat

**Continuació 16/10/2026. Main reconsultat:** `ac7ca979e6e9019bf425f60054038c9f60a8b6d4`, sense canvi. **Pendent real de codi identificat:** no declarar UC-063 acabada. La conclusió del dossier 18 «no s'ha identificat altre buit propi» queda **SUPERADA PER aquesta comprovació**. Els resultats locals anteriors es conserven associats al seu tall; no inclouen el nou probe vermell.

## Defecte i recorregut comprovat

1. `sif/public/api/redsys/callback.php` verifica la signatura i custodia el rebut en transacció independent.
2. `quarantineSigned()` posa `redsys_signed_callback_evidence.STATUS=REVIEW_REQUIRED` i registra incidència davant clau retirada, intenció desconeguda, mismatch o contradicció. No necessàriament canvia l'antiga notificació o job; preservar-los és correcte, no s'ha de desfer el cobrament real.
3. `RedsysSignedCallbackEvidenceRepository::assertWorkerMaySettle()` falla tancat amb evidència en revisió o múltiples rebuts signats; això protegeix nous efectes del worker.
4. `RedsysCoursePaymentStatusService` llegeix només intenció/notificació/cua. Pot projectar PENDING, REJECTED o CONFIRMED tot i la quarantena o els múltiples rebuts del journal. El lector no representa la incidència que el callback/worker ja exigeixen revisar.

És un **defecte de projecció i recuperació**, no evidència d'un nou càrrec ni d'una factura incorrecta. La reparació ha de mostrar REVIEW amb identitat exacta de l'ordre, preservar el cobrament existent, no mutar el journal, i mantenir compatibilitat amb notificacions anteriors sense journal. No s'ha de convertir qualsevol KO signat coherent en REVIEW ni declarar que una revisió anul·la un cobrament confirmat.

## Reproducció executable i límits

`php sif/tests/run-uc063-signed-status-probe.php` usa classes/repositoris complets i PDO simulat SELECT-only amb fixtures d'intenció, notificació, job i evidència. Cap firma real, config, accés a BD o dada d'alumne. Prova els tres controls legacy sense journal, quatre estats en quarantena/conflicte i identitat incorrecta, per CURS i USOC_ALUMNE.

Contra #993@`794cd2b13ae07f7a6ec23a81acc8e3b2951d9285`: **8 PASS / 8 FAIL, exit 1**. Quatre divergències per cada font: quarantena sense notificació, després de CONFIRMED, després de REJECTED i múltiples CAPTURED. Els tres controls legacy i el rebuig d'un altre IDPAG passen. No són vuit defectes independents.

La mateixa sonda també s'ha executat contra els serveis complets dels heads #998/#1001. Les fallades CURS de quarantena són reproduïbles en aquests talls; USOC encara no és admès pels seus lectors, i s'ha de separar aquest 404 del defecte del journal. [Ordres, sortides i SHA exactes](../../05-proves-i-evidencies/UC-063/2026-10-16-journal-status-probe.json).

**Probe intencionadament vermell:** no s'afegeix a un workflow que es presenti com verd ni se suma als 386 PASS històrics. Lint del probe PASS. MySQL, banc, callback HTTP, concurrència, worker fiscal i E2E NO EXECUTATS; ajornament preservat.

## Solapament aparegut després de la primera passada

| PR oberta | HEAD contrastat | Codi que cal preservar en la consolidació |
| --- | --- | --- |
| #993 | `794cd2b13ae07f7a6ec23a81acc8e3b2951d9285` | CURS/USOC_ALUMNE, identitat literal, caducitat i 50 regressions d'estat |
| #998 | `c1b1d7cb2caec8ebe4b254c5df7b079943ca3afc` | Fallbacks caducats, rellotge intern i suite UC-106, integració MySQL preparada |
| #1001 | `f1a69c8faeb41b7ee830cb3c80e5322e76f5d81b` | Estat/identitat i productor literal, retirada verificada/renovació i proves UC-112 |

Les tres PR modifiquen `sif/src/Service/RedsysCoursePaymentStatusService.php`; #998/#1001 també comparteixen la prova d'integració. **No s'afegeix aquí una quarta variant del servei ni es fusionen successivament fitxers sencers.** Seguint la instrucció expressa de no competir amb altres fronts, aquest lot publica defecte, fitxer, reproducció i dependències, sense nou delta runtime sobre aquell path compartit.

La reparació pendent ha de consolidar un únic lector que preservi les tres aportacions i incorpori la projecció de quarantena. Cal executar totes les regressions d'estat UC-063/106/112 i el probe actual fins que sigui verd; després comprovar read-only, coincidència literal de DS_ORDER i que la revisió no propaga cap nou efecte econòmic. El circuit d'estat ha de continuar restringit a CURS/USOC_ALUMNE.

**Decisió nova identificada en branca, no a main:** DEC-UC112-RENEWAL-2026-10-16-01, llegida a #1001 (blob `f23d7980d8a7c85570176fbc49c7c97403f9ac0c`). Meriem ha aprovat un nou intent després de verificació bancària explícita d'impagament i tancament definitiu de l'ordre. No és renovació automàtica ni permís de producció, ni es pot presentar l'executor de #1001 com integrat. No es reimplementa aquí.

## Consolidació documental realitzada

El README d'UC-063 s'actualitza **a la seva PR #955 existent**, sense crear-ne un canvi competidor a #993. Preserva el contingut anterior literalment dins un bloc històric; incorpora main i heads actuals, #960 superada per #984, resultats locals, els solapaments i aquest nou defecte. Els enllaços a candidats no presents a aquella branca són explícits a GitHub, sense inventar paths locals integrats.

#994@`c29095f811817ed5921eeee211eb4f5f0a09a8c2` conserva el front worker/terminal i #962 el bridge; no es toca cap dels seus fitxers. #955 només canvia README, #993 incorpora aquest dossier, nota de vigència, probe i evidència.

**Estat:** codi creador existent; correccions prèvies del lector en branca; **nou pendent de projecció del journal i consolidació compartida, no resolt**. No merge, rebase/force-push, desplegament, FTP, DDL, migracions, BD operativa, flags o comunicacions externes. No s'ha confós completar la documentació amb completar el cas d'ús.
