# UC-019 · Integració selectiva del guard d'intenció genèrica Redsys (17/10/2026)

**Origen:** PR #968 (UC-051), head fixat `5f945b65533d678fa00fb73125e1f5aeb5f6cde7`. **Base canònica:** main `252cb7514c709f800c64b14638e5df1cfabff8e3`.

La creació genèrica d'intenció de Redsys no és el checkout comercial d'USOC, CURS, REGAL ni GRUP. Un client HMAC autoritzat no pot enviar `source_type=USOC_ALUMNE` o `ENTITY_FINANCING` al POST genèric per evitar la verificació dels dos pagadors, la quote WEB i els controls d'identitat. Aquesta integració conserva només el guard de font, la seva crida al POST i la prova sense BD; les modificacions de callback/revisió i incidències UC-051 continuen essent propietat de #968.

- `sif/src/Service/RedsysGenericIntentSourceGuard.php`: només `PACK` i `WITHDRAWN_COURSE_DEBT` s'accepten al contracte de la ruta genèrica. USOC es rebutja 422, sense intenció ni deute.
- `sif/public/api/redsys/intents/create.php`: validació de `source_type` després d'autenticació HMAC i rol, abans de crear cap intenció; resposta d'error segura.
- `sif/tests/run-uc051-generic-intent-source-no-db.php`: contracte pur de 10 assercions, incloent ordre del guard al POST. Prova a reexecutar després d'integrar; **no es declara PASS d'aquesta sessió** fins a execució real.
- `sif/config/pay-domain-deployment.json`: afegeix exactament el nou servei al paquet de codi, sense eliminar dependències existents.

**Compatibilitat:** ni el model monetari USOC ni la factura/fiscalitat canvien; cap API de cobrament s'activa aquí. La ruta PACK existent i el tractament tipificat de deute de curs retirat conserven la ruta específica publicada.

**Proves d'entorn:** MySQL, sessió/rols/HMAC real, Redsys sandbox, cua i callback, PDF/AEAT i E2E no executats. Les comprovacions CLI només acrediten la barrera sintàctica/contractual. **No s'han fet migracions, FTP, desplegament, activació de flags, cobrament ni merge d'altres PR.** La integració del guard no equival a declarar UC-019 completa.

**SUPERADA PARCIALMENT PER aquesta integració:** la part de #968 relativa a la protecció de font d'intents USOC deixa d'estar només en branca. **No supera** els pendents de callback/recuperació UC-051 de la PR original.
