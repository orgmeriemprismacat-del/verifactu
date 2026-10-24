# UC-020b · Finalització SIF després de rebut WEB verificat

**Data:** 16/10/2026. **Repositori:** orgmeriemprismacat-del/verifactu. **PR:** #973, DRAFT, no integrada.
**Main de referència:** `23d37db9ceb5b919fd9349ee1aee0c7cf9de0c0c`. **Dependències encara en branca:** #958/#972 (evidència i resolució) i #996 (pagament).

## Què s'ha implementat

`SensitiveDiscountProjectionFinalizer` afegeix el pas **SIF** que mancava després que un adaptador autoritzat hagi executat i persistit a WEB un CAS amb un rebut durador. El servei **no escriu a WEB**, no pot crear el rebut, no fa SMTP i no habilita el cobrament. Només quan tots els requisits següents són revalidats marca dos registres SIF en `DONE` dins de la **mateixa transacció SIF**:

1. Actor actual autoritzat específicament per expedient i `commercial_operation` pendent amb `SOURCE_TYPE=INSCRIPCIO`, EUR, estat permès configurat i sense factura, pagament ni intenció vinculats.
2. `discount_validation` resolta (`APPROVED`/`REJECTED`) a la mateixa operació, revisor i moment acreditats.
3. Un sol `discount_evidence_work/REVIEW/PENDING_PROJECTION`, amb actor/subjecte/cas/operació/decisió i SHA del payload validats segons el contracte de la PR #972.
4. Una única fila `PRICE_PROJECTION/READY_FOR_WEB` vinculada al mateix expedient/evidència, amb reconfirmació server-side i hashes SHA canònics verificats; un replay `DONE` també verifica el rebut, no produeix nous canvis.
5. **Closure obligatòria de payment fence:** retorna `true` només quan *tots* els escriptors de pagament, Redsys i facturació rebutgen operacions 5–8 fins a la reconciliació final. Sense aquesta garantia, 503 i cap UPDATE.
6. **Closure obligatòria de rebut WEB**: obté d'una font WEB **durable, independent i autenticada** la prova que la matrícula, tipus, `VALID_DESC`, quantia, versió/proposta i UUID de validació/operació són exactament els esperats. Cap JSON del navegador, URL o simple boolean de la pantalla és un rebut.
7. **Cotització autoritativa fresca:** la proposta/fingerprint ha de coincidir amb el journal i el rebut; els imports es comproven amb cèntims exactes i contra el snapshot comercial congelat.

Si tot és coherent, un UPDATE canvia `PRICE_PROJECTION.READY_FOR_WEB → DONE`, guarda el SHA256/UTC del rebut WEB al JSON canònic i un segon UPDATE passa `REVIEW.PENDING_PROJECTION → DONE` ambdues sota la transacció SIF. Una excepció al segon UPDATE desfà **també el primer**. Un replay idèntic llegeix DONE i no duplica res; rebut contradictori deriva a 409/revisió.

El resultat sempre retorna `payment_enabled=false`: la classificació de recepció no crea cap ordre econòmica. Amb els dos journals DONE, el `SensitiveDiscountPublicLineFactory` de la mateixa PR pot construir la línia de factura neutra, però les UC fiscals/pagaments continuen aplicant permisos, classificació i condicions addicionals.

## Errors i recuperació

- 403: actor sense permís per expedient; 503: fence desconegut, cap contracte d'estat configurat, callback de rebut inactiva o manca de font fiable.
- 409: UUID/descompte/versió discrepant, factura/intenció/pagament ja existent, work absent/duplicat, reconfirmació pendent, REVIEW preacabat, contingut adulterat, rebut WEB diferent, imports inconnexos o canvi concurrent.
- Rollback atòmic a SIF; no s'afirma que hi hagi atomicitat entre bases. Crash després del CAS WEB però abans d'aquesta finalització: utilitzar `SensitiveDiscountProjectionRecoveryPolicy`, comprovar el mateix rebut i repetir la finalització idempotent. **No executar un segon CAS WEB a cegues**.
- Si el servei no pot demostrar el fence, cal mantenir WEB pendent i operació en revisió. Un `PRICE_PROJECTION/DONE` sense prova WEB d'origen seria una incidència, no un GO.

## Proves executades

| Element | SHA Git blob | Resultat local PHP 8.4.24 |
| --- | --- | --- |
| `sif/src/Service/SensitiveDiscountProjectionFinalizer.php` | `e2806a2fcba61fd82a364b0ac700e31b775749d1` | `php -l` PASS |
| `sif/tests/run-uc020b-projection-finalizer-fakepdo.php` | `fa0635d931c33f351f742d1d3078776283b1de20` | **29 PASS / 0 FAIL** i `php -l` PASS |

Els casos inclouen èxit/replay, comprovació de la línia fiscal neutra, falta de fence, rol, cotització, rebut i quantitat, factura ja emesa, estats no vàlids, dos REVIEW, SHA adulterat, fallada del primer o segon UPDATE amb rollback i transaccions externes.

La bateria local **actual** de 10 runners UC-020b suma **273 PASS / 0 FAIL i 20/20 lints PHP** sobre blobs exactes, amb FakePDO/dades sintètiques. Les 27 proves més antigues del guard WEB/consulta són una passada independent i no es recompten.

**NO EXECUTAT:** dues connexions MySQL reals i bloquejos, DB WEB de producció, migració UC-116, closure de rebut i payment fence reals, HTTP amb HMAC/CSRF, WEB CAS, Redsys, SMTP/outbox, factura/PDF/AEAT, PRE/PROD, desplegament, FTP, flags o cron. No s'han alterat els fitxers de propietat d'#996 ni #972.

## Què continua impedint el tancament

Falta el productor autoritzat WEB/INTRANET i de validació PENDING, la creació d'operacions i justificants, un writer WEB amb recibo CAS durable/segur i reintents amb control de concurrència, el `payment fence` compartit a #996 abans de cap UPDATE de VALID_DESC, consumidors SMTP postcommit, catàleg/rols/textos/retenció aprovats i la classificació fiscal. El callback del finalitzador **no** és una implementació d'aquest writer ni substitueix les proves d'entorn.

**Estat final d'aquesta revisió: implementació SIF avançada en branca, UC-020b encara PARCIAL / NO-GO.**

