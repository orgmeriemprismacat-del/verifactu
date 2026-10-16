# UC-014 — Contracte estricte del productor d'outbox CURS (16/10/2026)

**Tall de base:** `main@ec5b776ce2a7c9146a2577744c2adc0c705aa092`. Canvi exclusiu del productor `CoursePaymentNotificationService`, una unitat de regressió i el registre al runner UC-014 existent. **La branca no equival a integració en main.**

## Defecte verificat per lectura del codi

El productor d'outbox de pagament CURS confiava en `is_numeric` + `(int)` per validar `idpag` i `id_insc`. Per exemple, `'12.9'` passa `is_numeric` i es transforma en `12`. A més, la comparació de les identitats del snapshot feia `(int)`, que pot amagar una identitat materialment diferent. El validador monetari acceptava `float` convertit a `string`, en contradicció amb el contracte de cèntims exactes integrat per #835.

## Adaptació

1. `DS_ORDER` ha de seguir el mateix patró canònic de Redsys `[0-9]{4}[A-Za-z0-9]{0,8}` que el client PAY i el SIF.
2. `IDPAG` i `ID_INSC` admeten només `int` positiu o `string` decimal positiu canònic que representi exactament un enter PHP; rebutgen notació científica, fraccions, zeros inicials, `bool`, arrays i overflow.
3. Les identitats conservades al snapshot utilitzen la **mateixa validació estricta** abans de comparar-les amb l'estat projectat de WEB, sense coercció a enter.
4. `UUID_FACTURA` i `UUID_PAYMENT` han de tenir format UUID verificable; un valor simplement no buit no és prova d'una identitat fiscal/econòmica vàlida.
5. Imports de l'outbox admeten només `string` decimal / `int` exacte, mantenint la normalització de coma/espais de l'entrada històrica. Rebutgen `float` perquè l'origen textual precís ja es podria haver perdut.

No s'introdueixen nous pagaments, factures, assignacions, plantilles, destinataris, credencials ni canvis de BD. El productor continua després del COMMIT fiscal i de la projecció WEB, amb idempotència `NOTIFY|COURSE_PAYMENT_CONFIRMED|ORDER:<DS_ORDER>`. Un conflicte de dades manté el resultat no notificat perquè el worker pugui recuperar/reconciliar sense repetir el cobrament.

## Traçabilitat

| Peça | Estat |
| --- | --- |
| `sif/src/Service/CoursePaymentNotificationService.php` | ADAPTADA: blob base `287ae527545d55c940886b233ec4660668d4485c`; es preserva el writer d'outbox canònic. |
| `sif/tests/Unit/CoursePaymentNotificationContractTest.php` | NOVA: PDO sentinella sense connexió real, casos de corrupta ID, ordre i import abans de qualsevol SQL. |
| `sif/tests/run-uc014-tests.php` | ADAPTAT: la suite existent (que fa `TestDatabase::fresh()`) registrarà la nova classe **només quan se n'autoritzi l'execució**. |
| #947 | Front diferent: error `curl_setopt_array` al client PAY, branca pendent; no duplicat. |
| #951 | Front diferent: consulta terminal del consumer SMTP; no duplicat. |
| #949/#835/#838/#875/#909 | Fusionades en el tall. |
| `original/`, `codi-drive/` | Històric preservat; cap restauració. |

## Verificació diferida

**Revisió estàtica:** identificació de les conversions que acceptaven IDs fraccionaris i floats; substitució amb validador canònic i regressió registrada. **Prova executada en aquesta fase: NO EXECUTAT** per ajornament exprés de la responsable fins a disposar de codi al hosting. **Posteriors:** proves pures/DB amb estat de l'outbox i retry, fraccions, rebut mixt i correu QA real. No executar el runner destructiu `run-uc014-tests.php` contra `sif_dev`, PRE o PROD; únicament BD descartable amb autorització.

**Operació:** migració de #838 només versionada, flags OFF, sense desplegament, SMTP, Redsys, AEAT ni fusió automàtica. El canvi millora la integritat del postpagament però per si sol **no declara UC-014 completada al main**.
