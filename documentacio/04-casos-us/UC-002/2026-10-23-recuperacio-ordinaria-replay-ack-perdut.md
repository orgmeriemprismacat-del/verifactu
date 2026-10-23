# UC-002 — recuperació d'ACK perdut i projecció WEB ordinària (23/10/2026)

**ABAST DELTA:** només `recover-uc002-web-payment.php` i la seva regressió offline de recuperació d'un CHARGE MANUAL/TRANSFERENCIA confirmat sobre factura **existent** de tipus ordinari `INVOICE_PAYMENT`. «Passar pagaments» i verificació humana al banc/TPV (#1233) fora; primera F1 i noves fraccions (`INSTALLMENT_PAYMENT`) del propietari UC-023, també fora.

## Defecte reproduïble del contracte anterior

El CLI privat de recuperació tenia `--list` i `UUID_FACTURA [--apply]` per reconstruir el resum WEB des del ledger SIF post-COMMIT. Filtrava per factura, `CHARGE` `CONFIRMED`, canal `INTRANET` i mètode `MANUAL/TRANSFERENCIA`, però **no per tipus persistent `payment_allocation.TIPUS_ASSIGNACIO` ni per la unicitat de la imputació**. Un rebut UC-023 fraccionat, compartit entre factures o en una família mixta podia ser descobert i projectat per l'eina ordinària. El guard del projector HTTP corregit a #903 no protegeix aquest CLI, que instanciava directament `OrdinaryEnrollmentPaymentProjection`.

## Implementació acotada al front #903

- **Descoberta `--list`:** només `INVOICE_PAYMENT`, sense una assignació del mateix `UUID_PAYMENT` a una altra factura i sense cap assignació confirmada no ordinària a la mateixa factura. `NOT EXISTS` SQL amb igualtat null-safe de MySQL per no ignorar tipus `NULL`. Es preserva la paginació de 100 factures + cursor explícit, sense checkpoint temporal.
- **`UUID_FACTURA` i `--apply`:** consulta **totes** les files CHARGE confirmades del canal/mètode, no amaga files de tipus incorrecte. En cada fila exigeix tipus literal `INVOICE_PAYMENT`, una única imputació total del `UUID_PAYMENT`, cap assignació no ordinària confirmada a la família de factura, UUID de rebut vàlid i import del CHARGE igual a la imputació en cèntims exactes. Dades absents/contradictòries: `PENDING_OR_REVIEW` i `retry_payment=false`, sense obrir cap writer WEB.
- **Escriptura només després dels guards:** l'aplicació continua exigint `SIF_UC002_WEB_PAYMENT_PROJECTION_ENABLED=1`, compte WEB separat, entorn qualificat i `OrdinaryEnrollmentPaymentProjection` existent; aquest servei reconstrueix la projecció des dels assentaments confirmats, **mai reenvia CHARGE ni crea F1**.
- El CLI continua privat (PHP CLI), `--list` i consulta per factura sense flag escriuen només JSON de diagnòstic, no dades monetàries.

## Evidència real i límits

- Branca propietària #903: script `sif/scripts/recover-uc002-web-payment.php` blob **`818d105f1b05e2e06c26b296289dafb7dd2e978c`**; runner `sif/tests/run-uc002-web-projection-cli-offline.php` blob **`cf2e6e35596b023919eaf7b6ab3ce13864eb550a`**.
- En una còpia local dels **mateixos blobs exactes**, amb `git hash-object` comparat contra GitHub, PHP **8.4.24**: dos `php -l` PASS i runner **20 PASS / 0 FAIL**. El doble SIF només permet SELECT; el doble WEB només marca l'intent d'obrir writer en un fitxer temporal; no hi ha cap connexió MySQL real, HTTP, SMTP, AEAT o moviment bancari.
- El runner copia **els fitxers canònics reals** `ExactSqlDecimal.php` blob `990a19b1369c17b0690e008621532e054b234677` i `StrictMoneyCents.php` blob `672e608abc8c76f6a9976e33a1d227776bab649f`, amb una excepció doble mínima per la fixture. La primera execució no va passar perquè faltaven aquestes classes a l'autoload simulat; després de corregir el muntatge, **20/20 PASS** al nou SHA. No atribuir PASS a la primera execució.
- Evidència reproduïble: `documentacio/05-proves-i-evidencies/UC-002/2026-10-23-recovery-cli-ordinary-scope-php84.log`.
- **NO EXECUTAT:** MySQL 8 real (`EXPLAIN`, permisos, `<=>` i dues sessions), cursa de COMMIT ambigu WEB, dades d'entorns DEV/PRE/PROD, HMAC/HTTP/browser, comprovació bancària/ERP, PDF/QR/SMTP ni builder/release FTP. Resultat operatiu continua **NO-GO**.

**Aprovació/activació:** cap merge a main, cap DDL, flag, FTP, correu, pagament o cutover. Els 503/410 d'UC-002 i les PR propietàries #1235, #1227, #1221 resten intactes. El contracte canònic de DEC-FRAC exigeix no reaplicar un import ja registrat i no derivar un repartiment des d'un resum WEB.

## 23/10/2026 — precisió addicional de descoberta `--list`

El cursor de descoberta ja filtrava rebut ordinari i exclusions UC-023, però podia incloure una factura si **un mateix CHARGE tenia dues assignacions a aquella factura** (cap assignació «foreign» detectada) o si el **total del CHARGE diferia de la seva imputació**. La inspecció per UUID_FACTURA/`--apply` ho rebutjava després, però la llista inicial no representava bé el subconjunt ordinari.

El SELECT `--list` ara exigeix també `pa.IMPORT_ASSIGNAT = pt.IMPORT` com a DECIMAL MySQL i **exactament una fila de `payment_allocation` per `pt.UUID_PAYMENT`**. Els guards de tipus, imports i factura de la consulta detallada continuen obligatoris abans del writer. La resposta de `--list` manté `status=INSPECT_ONLY` i `projection_verified=false`; la descoberta no és ni una certificació de projecte WEB correcte ni una ordre d'escriptura.

- Script propietari #903: blob `9971325d125555eba969ea85d288aa73953bd402`.
- Runner amb dos casos de descoberta més: blob `22fb649d882f387445b9045c4053cd07ccfa9d45`. Comprova la presència dels predicats SQL i usa el PDO de només lectura. **Proves natives d'aquests nous blobs encara no executades en aquest tall**; els 20/20 PASS anteriors eren per als blobs precedents i no s'han d'extrapolar.
- Cap adaptació del circuit «Passar pagaments» (#1233), cap nou CHARGE, cap importació de branca externa ni retirada del 503/410.
