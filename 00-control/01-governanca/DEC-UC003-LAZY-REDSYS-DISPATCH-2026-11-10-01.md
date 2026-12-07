# DEC-UC003-LAZY-REDSYS-DISPATCH-2026-11-10-01 · Aïllament dels processadors Redsys per origen

**Data:** 10/11/2026  
**Estat:** ACORDADA expressament per la responsable («aplica-la doncs», després de proposar evitar que tots els processadors s'inicialitzin).  
**Abast:** només `sif/scripts/process-redsys-callback-queue.php`, adaptador privat de dispatch i proves; cap canvi fiscal ni bancari.  
**Desplegament i execució:** pendents de transferència FTP i validació PAY-DEV.

## Motiu i evidència

Una autorització Redsys signada d'un curs (`DS_ORDER=373172386332`, 80,00 €) continuava `QUEUED` i `ATTEMPTS=0`: el cron `RUN` fallava a `WORKER_SETUP_HANDLERS`, amb un error PHP en `RedsysGroupInvoiceService.php:502`. La causa és la **instanciació anticipada de tots els handlers** abans del primer `claim` (CURS, PACK, GRUP, REGAL i USOC). La classe GRUP es carrega encara que el treball real sigui CURS. La línia mostrada a la captura conté un `catch` vàlid en PHP 8; el diagnòstic no acredita que hi hagi una factura de grup o que el mètode `amount()` s'hagi executat.

## Decisió i contracte

1. El worker manté l'únic callback asíncron signat, journal, cua durable, validesa d'evidència, mutex d'ordre, fencing, retries, incidències, auditoria i idempotència SIF. No es mou fiscalitat a l'HTTP.
2. Es registren **factories en closures**, no instàncies dels handlers. Només quan el worker ha seleccionat i protegit un job mitjançant la ruta normal es resol `SOURCE_TYPE` i s'instancia el handler corresponent. No s'autocarrega el codi dels altres tipus.
3. El rutatge només admet els tipus ja existents: `CURS`, `PACK`, `GRUP`, `REGAL`, `USOC_ALUMNE` i, exclusivament amb el flag original `SIF_WITHDRAWAL_DEBT_REDSYS_SETTLEMENT_ENABLED=1`, `WITHDRAWN_COURSE_DEBT`. El tipus desconegut o deshabilitat es rebutja; **mai no hi ha fallback a CURS**.
4. La nova classe `RedsysDeferredCallbackDispatcher` delega la validació del snapshot i la crida econòmica en el `RedsysCallbackDispatcher` canònic, sense canviar el payload ni els serveis de facturació existents. Reté una instància per origen en cada execució del worker, com abans.
5. Les dependències exclusives de CURS (novell) només es construeixen quan CURS és seleccionat. Les dependències SIF compartides i la configuració de base de dades continuen inicialitzant-se de forma prèvia per preservar la barrera d'error i la connexió comuna.
6. Un error del **handler seleccionat** continua passant pel mateix circuit de `RETRY/INCIDENT`; no es silencia ni es processa cap altre tipus en substitució. En particular, un problema de GRUP continua afectant GRUP fins que se'n resolgui la causa, però no bloqueja CURS abans del claim.
7. La construcció del worker/cron i la base de dades operativa no es modifiquen; la migració, els flags, el SMTP i el PDF no s'activen. Un merge no desplega res.

## Alternatives descartades

- Canviar el `catch` GRUP a cegues o eliminar-ne la classe: no hi ha prova d'error sintàctic concret; podria ocultar un defecte en facturació real de GRUP.
- Ignorar treballs `GRUP` o convertir-los a `CURS`: trencaria la identitat signada i els controls fiscals.
- Separar workers, bases de dades o crons per cada origen: duplicaria gestió d'errors, locks i autoritat sobre cobrament.
- Duplicar els serveis fiscals al nou dispatch: perill de divergència funcional.

## Proves, traçabilitat i estat

- Registre i executors: `sif/src/Service/RedsysDeferredCallbackDispatcher.php`, `sif/scripts/process-redsys-callback-queue.php`.
- Proves sintètiques sense BD: `sif/tests/run-uc003-deferred-handler-dispatch-no-db.php`, per aïllament CURS davant GRUP no carregable, cache per origen, tipus alternatius, gate de baixes, snapshot invàlid i orígens desconeguts.
- SHA/PR d'integració: completar en fusionar. Les proves MySQL real, workers a Comvive, Redsys TEST, factura, PDF, SMTP i E2E queden **pendents**; no atribuir cap PASS a l'entorn per una prova de fixtures.
- **Advertiment d'activació:** si PAY-DEV continua en `RUN`, després de desplegar aquesta millora el worker podrà reclamar la comanda Redsys anterior `373172386332`. No repetir cap pagament ni fer UPDATE manual d'estats, i comprovar els identificadors econòmics abans de provar altres operacions.
