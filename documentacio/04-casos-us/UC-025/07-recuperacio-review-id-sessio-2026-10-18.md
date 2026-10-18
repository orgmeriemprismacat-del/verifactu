# UC-025 — conservar review_id en sessió autenticada · 18/10/2026

**Estat: implementat en PR #916, pendent d'execució integrada i entorn; NO-GO.** Sense merge, FTP, BD, flags, dades reals o desplegament.

## Defecte C-025-REVIEW-RELOAD

La pàgina `PaymentReconciliationPage.php` generava un identificador aleatori nou a cada GET. Si el POST de conciliació arribava al SIF però la resposta era incerta i l'operador recarregava la pàgina, el nou `review_id` creava una clau `TPV|REDSYS13-EXACT-V2|SHA256|review_id` diferent per al mateix fitxer. No es duplicaven cobraments —el servei és diagnòstic— però es perdia la recuperació directa del run immutable.

## Adaptació en la mateixa PR propietària

- `PaymentReconciliationContext::reviewId(actor, submitted?)`: un UUID de revisió per sessió PHP i operador autenticat, amb comprovació de forma. GET reutilitza el mateix; POST validat el fixa **abans de contactar PAY**. El hash de l'actor i de `SIF_ENV` evita heretar el review_id quan canvia l'operador. Un POST que intenta reutilitzar un valor de l'actor anterior falla amb 403. No es guarda cap CSV, import, DNI, clau HMAC ni banc al valor de sessió.
- `PaymentReconciliationPage.php`: renderitza la revisió existent, no crea una nova a cada recàrrega. El botó «Nova revisió» continua generant una nova UUID voluntària al navegador; el POST següent la persisteix. Després d'un timeout sense recàrrega, la mateixa UUID es manté al formulari.
- `ajax/alumnes/analitzarFitxerTPV.php`: només després de sessió/ACL/origen/CSRF i validació de fitxer, fixa la UUID al servidor. Un identificador malformat retorna 422, sense consultar SIF.
- Regressió a `sif/tests/Contract/Uc025DiagnosticWorkflowTest.php`: conservar la UUID en lectures repetides, renovar expressament, rebutjar sintaxi invàlida sense alterar-la, aïllar el canvi d'actor i denegar una reutilització posterior al canvi. La fixture de navegador adapta el nou contracte de context.

**Límits:** la persistència dura només mentre existeix la sessió PHP, no és un cercador històric de runs després de caducar la sessió. Dues pestanyes d'una mateixa sessió poden alternar la darrera revisió del servidor; els formularis ja oberts conserven la seva UUID. Si desapareix la sessió, cal un procediment autoritzat de consulta de l'històric, no deduir que no hi ha cap run.

## Estat de comprovació

- Inspecció estàtica sobre #916 i #927: efecte diagnòstic, claus/idempotència, fronteres de sessió i propietat de fitxers.
- **PASS 8 / 0 FAIL** de l'únic mètode `reviewId()` copiat sense adaptacions (PHP 8.4.24) amb sessions sintètiques: UUID inicial, recàrrega, revisió explícita, GET posterior, error 422, conservació després d'error, rotació d'actor i 403 per reutilització antiga. `php -l` PASS. Identitat del fragment de producció confirmada per llargada **1.740 caràcters** i FNV32 **178fb4b7** a la font GitHub i a la còpia local (blob `30b591d48fcf1ae81369102819793b828e1c7057`). És prova **aïllada del mètode**, no de sessió HTTP real ni del PHP complet.
- Els tests del checkout de la PR **NO EXECUTATS íntegrament** contra PHP de producció/mbstring/PDO SQLite ni contra un servidor INTRANET.
- Falta verificar sessió real, recàrrega amb timeout, CSRF, actor revocat, dues pestanyes, GET/POST amb cookies, recuperació en MySQL i semàntica del banc. Cap dada real utilitzada.

**SUPERADA PARCIALMENT** l'afirmació anterior que el botó i el mateix formulari cobrien tota la recuperació: sense conservar la sessió a través del GET, el reintent després de recàrrega canviava de clau. Aquest document no modifica les regles econòmiques, els criteris fiscals o la dependència de transacció única #927.
