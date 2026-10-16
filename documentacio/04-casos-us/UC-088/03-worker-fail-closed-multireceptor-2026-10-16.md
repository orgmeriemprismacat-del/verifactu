# UC-088 — Worker monoreceptor: rebuig explícit de declaracions multireceptor (16/10/2026)

**Main revisat i base d'aquest lot:** `16e9b300680c1b1f8705ab7a26aabe5f6165d6f8`. **Abast:** només el worker compartit PACK/GRUP sota gate DEV/TEST i la detecció explícita de declaracions plurals; cap cobrament, factura, migració, flag o operació d'entorn nova. **UC-088 global: PARCIAL / NO-GO multireceptor.**

## Decisió aplicable i propietat dels fronts

- La responsable **ha aprovat funcionalment** un cobrament de 200 € amb factures separades de 100 € per dos receptors, dues assignacions econòmiques i **un sol CHARGE**. La decisió és a [PR #961](https://github.com/orgmeriemprismacat-del/verifactu/pull/961) (encara branca, no main). No es confon aquesta aprovació amb validació fiscal ni suport runtime. Com s'ha d'obtenir i confirmar la identitat fiscal individual **segueix PENDENT DE DECISIÓ DE PRODUCTE**; el requisit d'agrupabilitat legal és **PENDENT VALIDACIÓ FISCAL**.
- Les decisions de cobertura [DEC-FRAC-2026-10-11-01..06](../../../00-control/01-governanca/DECISIONS-FRACCIONAMENT-2026-10-11.md) i [DEC-INT-PACK-GRUP-2026-10-12-01](../../../00-control/01-governanca/DECISIO-PACK-GRUP-COBERTURA-2026-10-12.md) prevalen sobre l'antiga regla de factura única general, **SUPERADA PER** aquest contracte. No s'atura la factura compartida legítima d'un receptor.
- [PR #806](https://github.com/orgmeriemprismacat-del/verifactu/pull/806) ja ha fusionat el planificador i lector bloquejat de PACK multireceptor: **només fan preview / comprovacions**, no emeten N F1 ni un CHARGE. [PR #856](https://github.com/orgmeriemprismacat-del/verifactu/pull/856) continua en draft per al consentiment/guard SIF i no és substituïda per aquest canvi. [PR #932](https://github.com/orgmeriemprismacat-del/verifactu/pull/932) conserva dossier i runner de regressió, sense tocar-los. [Issue #778](https://github.com/orgmeriemprismacat-del/verifactu/issues/778) descriu la confirmació fiscal completa per inscripció.
- [PR #835](https://github.com/orgmeriemprismacat-del/verifactu/pull/835) i [PR #838](https://github.com/orgmeriemprismacat-del/verifactu/pull/838) figuren **fusionades** al tall de GitHub; no presentar-les com a treball pendent de merge. No equival a prova d'entorn.
- Descompte d'amics [#948](https://github.com/orgmeriemprismacat-del/verifactu/pull/948) **APARCAT**; venda de llibres/SL **històrica, no activa**. No són recorreguts que activi o modifiqui aquest lot.

## Defecte preventiu i solució

`SharedReceiptWorkerBridge::settle()` ja llegia l'intent congelat de Redsys i n'extreia un únic `confirmed_billing` abans de delegar a `InvoiceService::settleSharedConfirmedReceipt()`, una via amb com a màxim una factura F1 nova per rebut i el destinatari únic. Una futura declaració plural afegida al snapshot, si no fos verificada per controls superiors, es podria ignorar en aquest punt.

**Canvi d'aquest lot:**
1. `sif/src/Service/SharedSingleRecipientWorkerBoundary.php`: política pura `assertSupported(snapshot, SOURCE_TYPE)`, només PACK/GRUP, detecta camps explícits de receptors plurals al snapshot, dins `confirmed_*_scope` i als `items`. En aquests casos llança conflicte 409 abans d'emetre o cobrar. Entrada malformada: 422. **No** infereix qui és receptor a partir de l'alumne o del pagador.
2. `sif/src/Service/SharedReceiptWorkerBridge.php`: invoca la política després de llegir el snapshot SIF i **abans** de copiar `confirmed_billing` o cridar l'emissor/cobrador compartit; manté els gates ja existents de DEV/TEST.
3. `sif/tests/run-uc088-worker-single-recipient-boundary-no-db.php`: 23 casos purs; PACK/GRUP actuals d'un destinatari són compatibles, camps plurals explícits es rebutgen, variacions en scope/ítems no fan bypass i camps malformats retornen 422. CI focal de tres PHP.

**Límit explícit:** aquest guard no pot certificar que una inscripció té un receptor fiscal diferent si cap font autoritativa no ho expressa, ni pot suplir `PackMultiRecipientFrozenRecipientGuard`, ni el lector bloquejat SIF, ni executar N F1/1 CHARGE. És defensa en profunditat temporal per evitar que un productor futur de mapes fiscals sigui silenciosament interpretat com a monoreceptor; **no és activació del multireceptor**. Per implementar la ruta aprovada cal un executor transaccional específic que substitueixi aquest bloqueig sota una decisió/versionament pròpia i proves de rollback/replay.

## Recorregut d'error i recuperació

`validated Redsys notification → intent SIF/DS_ORDER → snapshot congelat → guard de receptors → settleSharedConfirmedReceipt → factura/CHARGE/assignacions → outbox/projecció`. Un mapa plural detectat abans del settlement genera **409/REVIEW**: no canvia la notificació ni el rebut bancari real ja confirmat, i el sistema haurà de gestionar incidència/reconciliació sense segon CHARGE, segona notificació econòmica o factura d'un únic receptor inventat. Aquesta PR **no modifica** el tractament general d'incidències del worker ni el seu ACK; s'ha de verificar el comportament de cua quan s'executin proves MySQL/worker.

Per a la ruta futura: estats d'errors abans de commit → rollback fiscal i econòmic; errors postcommit WEB/PDF/QR/AEAT/SMTP → reintent de la projecció/artefacte, no nova emissió. Aquí és **contracte pendent**, no E2E executat.

## Evidència, proves i pendents

- **PASS LOCAL aïllat PHP 8.4.24:** lint de la classe nova i del runner, 23/23 casos PASS contra la nova classe i un doble local de `SifException` amb codis 409/422 idèntics als del repo. Aquest test aïllat no és l'execució amb tot el checkout.
- **NO EXECUTAT inicialment:** `php -l` del fitxer `SharedReceiptWorkerBridge.php` complet després de la modificació; runner sobre el checkout complet amb l'autoload i excepció real del repositori; MySQL, dues sessions, Redsys, fiscal_queue, XML, PDF/QR, SMTP, HTTP, PRE/PROD. Executar l'Action del SHA publicat i registrar si arrenca passos; `failure` sense runner és infraestructura, no FAIL PHP.
- **Futur test d'entorn obligatori:** dos receptors fiscals legítims de PACK, intent confirmat/replay, cobrament de 200 €, 2 F1 de 100 € i un CHARGE amb dues assignacions, concurrència/fallada de segona F1 (rollback) i cap duplicat, idempotència, visibilitat de factures, coherència `SIF.fact_rels`/outbox/`WEB.fact_rels`, fiscalitat i notificacions.
- **Sense merge/desplegament/FTP/migracions/flags**. Revisió de fitxers d'altres fronts: **NO** s'han modificat els 10 fitxers reservats a #856, ni els 3 de #932. No declarar UC-088 acabada.

**Estat:** DOCUMENTAT i IMPLEMENTAT només en la branca d'aquesta PR; proves pures locals aïllades PASS, suite integrada i entorns NO EXECUTAT; DESPLEGAT NO.


## Primera execució de CI publicada

Workflow **UC-088 fail-closed shared worker**, run [#38834342198](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/38834342198), job `uc088-worker-guard` **116759964075**: `conclusion=failure`, **`runner_id=0`** i **`steps=[]`** (16/10/2026 01:17:51–01:17:52 UTC). És **FAIL d'infraestructura / NO EXECUTAT de les ordres PHP**. No atribuir a la classe un FAIL funcional ni un PASS integrat. Es preserva el PASS local de 23 proves pures aïllades, amb SHA de blobs idèntics al repositori, independent de CI. Quan hi hagi runner, executar `php -l` dels tres PHP i el runner sobre el checkout complet.
