# UC-002/UC-023 · Observació signada de l'operació i cobertura SIF (només lectura)

**24/10/2026.** Implementació preparatòria a PAY/SIF per obtenir la identitat econòmica d'una operació `CURS_PAYMENT` sense inventar matrícula, `IDPAG` ni factura des del navegador.

## Implementat
- `Uc023CommercialScopeReadModel`: recupera `commercial_operation` per UUID, rebutja qualsevol `SOURCE_TYPE` diferent de `CURS_PAYMENT` i exigeix font immutable `ID_INSC:n|IDPAG:n|PAID_BEFORE:n` amb EUR, import exacte i coherència del `PRICE_SNAPSHOT_JSON` mitjançant `CourseCommercialReceiptScope` ja canònic.
- Llegeix `commercial_course_invoice_coverage`, `fact_rels`→`factura`, rectificacions i les altres operacions CURS/CURS_PAYMENT d'aquesta matrícula. Rebutja cobertures duplicades/absents, F1 no emesa o rectificada, totals o receptors discordants, UUID històric no conciliar i més d'una factura sense política fiscal de routing separada.
- Retorna `inscription_id`, `idpag`, `uuid_operation`, import, cobertura i estat **observat** d'F1, però sempre `read_only=true`, `consistent_snapshot=false`, `requires_locked_revalidation=true`, `billing_snapshot_confirmed=false`, `payment_authorized=false`, `invoice_issuance_authorized=false`. Cap `command_id` ni identitat de factura es generen al navegador. Aquest és un **preflight**, no el lock i decisió terminal d'UC-023.
- `/api/payments/uc023-frozen-scope.php`: ruta interna HMAC per a `INSPECT_SCOPE`, amb **HTTP 503 incondicional abans de l'autoload**, flags i rols propis, POST JSON estricte i lectura selectiva; sense cap SQL writer, F1, CHARGE, AEAT o correu.
- `SifInternalApiClient::inspectUc023CommercialScope`: reutilitza la signatura HMAC del client canònic i el path de PAY; no reutilitza `registerPayment` per fer consultes.
- `pay-domain-deployment.json`: dues fonts canòniques més (1033→1035 `sifFiles`), sense canviar WEB/runtime ni habilitar el route.
- `run-uc023-commercial-scope-readonly-no-db.php`: proves de contracte pures positives i negatives versionades, **no executades** en aquest tall.

## Pendents necessaris per a un pagament efectiu
La UI d'Intranet ha de triar una matrícula/operació autoritzada i el SIF ha de rellegir el ledger **sota locks dins de la transacció terminal** abans de registrar revisió humana/emetre/assignar imports. També cal el fingerprint del receptor fiscal confirmat pel servidor, especialment quan es tria entitat guardada o dades noves. No convertir una observació read-only o el checkbox en evidència bancària signada, F1 emesa, factura assignada o autorització final.

El portal WEB continua com a canal principal dels cobraments Redsys; `Passar pagaments` és per transferències i incidències supervisades. El 503/410, les flags OFF i l'acceptació conjunta ajornada #1239 continuen intactes. UC-047 projecció postcommit i UC-058 rebut/notificacions s'han de revalidar conjuntament, sense SMTP ni doble CHARGE. Aquesta integració és **codi preparatori segur**, no un GO/desplegament.
