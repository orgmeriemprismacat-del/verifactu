# PAY-DEV · UC-014 · Segona fracció Redsys 837771993415 (16/11/2026)

## Fets de l'incident

- Matrícula 125374; IDPAG 2000074; primera ordre 437501748788, 10,00 EUR: Redsys VALIDATED, cua PROCESSED, CHARGE 1509b412-bf9a-4c09-8b7b-93c5bea642a0 CONFIRMED i F1 A2026/2942 (2772e5bc-0bc4-42e1-8875-70dbab67a38d).
- Segona ordre 837771993415, 10,00 EUR: Redsys VALIDATED/0000, signatura 1; cua ID 23 INCIDENT al primer intent, cap UUID_PAYMENT ni UUID_FACTURA associats en el SELECT aportat.
- L'error correspon al guard de cobertura històrica `CommercialCourseInvoiceCoverageRepository`. La consulta read-only posterior confirma `COVERED_AMOUNT=10.00`, `factura.TOTAL=10.00`, `FACTURA_ANTERIOR_COHERENT=SI` i `MATEIX_RECEPTOR=NO`.
- La primera factura és internament coherent, però el destinatari de la segona fracció és diferent. No és un error bancari. La situació del registre AEAT i la qualificació fiscal han de revisar-se separadament.

## DEC-UC014-CONTINUITAT-DESTINATARI-FRACCIONS-2026-11-16-01

Per a una mateixa matrícula individual CURS, les fraccions successives conserven el destinatari fiscal del servei. Només canviar el titular de la targeta o qui fa la transferència no és un canvi de destinatari.

**Abans de Redsys:** la confirmació de dades fiscals consulta el SIF mitjançant un endpoint HMAC autenticat que no retorna dades de tercers. Si existeix F1 anterior, compara identificador fiscal (NIF/IDOtro), nom/raó social i dades de domicili fiscal. Si les dades són diferents, mostra avís i no genera review nonce; l'usuari pot corregir-les o demanar revisió a Secretaria. El correu de notificació s'exclou de la identitat fiscal, sense alterar factures històriques. Si la consulta falla, no permet continuar.

**Revalidació al servidor:** `RedsysCoursePaymentIntentService` comprova el mateix abans de crear qualsevol intent `DS_ORDER`; `RedsysCourseSettlementHandler` torna a fer-ho quan liquida un callback signat, de manera que un POST directe o un desplegament descoordinat no permeten evitar la regla.

**Abast limitat:** una matrícula individual CURS; no modifica l'acord que permet separar per receptor compres diferents d'un PACK/GRUP (DEC-UC088). Tampoc afirma que un canvi formal justificat de destinatari legal sigui impossible: exigeix revisió fiscal de Secretaria sense canviar directament factures segellades. El finançament fraccionat no es converteix automàticament en un contracte de crèdit regulat.

## Fonts i fitxers de la PR

- SIF: `src/Service/CourseInstallmentBillingContinuityGuard.php` i `src/Service/CourseReceiptFiscalRecipientGuard.php`, `src/Service/RedsysCoursePaymentIntentService.php`, `src/Service/RedsysCourseSettlementHandler.php`, `src/Repository/CommercialCourseInvoiceCoverageRepository.php`.
- API nova, només control fiscal sense intenció bancària: `sif/public/api/redsys/course-billing-check.php`, autenticació `InternalApiAuthenticator` amb rol PAYMENT_CHANNEL i sessió HMAC replay. Nota: el servei d'autenticació pot guardar auditoria de la petició, però **no escriu factures, CHARGE ni DS_ORDER**.
- PAY: `SifCourseBillingContinuityClient.php` a `web/app` i `sif/private/checkout-release`, `inc/CourseBillingConfirmation.php` i `pagina_confirmar_facturacio_automatic.php` als dos miralls. SHA-256 del manifest privat actualitzats.
- Inventari `sif/config/pay-domain-deployment.json` revisat per incloure el nou servei, API i client.
- Proves: `sif/tests/run-uc014-billing-continuity-no-db.php`, `sif/tests/run-uc014-pay-billing-check-no-db.php` i tests previs; executar PHP lint, Node/manifest, MySQL8 i HTTP sobre el checkout real abans de qualsevol GO.

## Recuperació de l'operació bancària ja aprovada

L'ordre **837771993415** ha de continuar vinculada a la mateixa evidència bancària; un nou checkout amb dades corregides podria carregar 10 EUR addicionals. **No executar cap nou pagament ni modificar els registres directament en SQL.**

La cua `INCIDENT` no la reclama el cron ordinari (`QUEUED/RETRY`), i aquesta PR **no implementa** cap reexecució automàtica. Secretaria/Informàtica han de qualificar el destinatari fiscal correcte i decidir una via auditada: conciliació/subsanació autoritzada del mateix rebut, o devolució bancària si no es pot imputar fiscalment. No canviar `UUID_FACTURA`, NIF, sèries, hash o registres AEAT emesos manualment.

Diagnòstic auxiliar sense escriptures: `sif/database/diagnostics/2026_11_16_uc014_second_fraction_incident_readonly.sql`.

## GO / NO-GO

- DOCUMENTAT: decisió, registre i aquest runbook.
- IMPLEMENTAT: **fusionat a main en PR #1883** (commit `e083c7dd5dd3eeb10a767205b3273bc8e7176ba5`). La integració de font no actualitza el FTP de Comvive ni la cua existent.
- PROVAT: **38/38 proves PHP natives** sobre fixtures aïllades i els blobs exactes dels serveis/tests nous; cap MySQL/HTTP real. [Evidència](../../05-proves-i-evidencies/UC-014/2026-11-16-fiscal-continuity-38-php-tests.json). Les proves inclouen el guard complet amb PDO simulat i client HMAC; falta HTTP Comvive, full checkout i MySQL8.
- VERIFICAT EN HOST/FTP: NO. No declarar res recuperat ni un nou cobrament.
- PRE/PROD: NO-GO fins a validació fiscal i tècnica.

La comprovació de continuïtat del destinatari és una política de contracte de PrisMa prudent, no una prohibició explícita per a tot fraccionament de VERI*FACTU.
