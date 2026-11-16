# DEC-WEB-GRUP-UC107-PENDING-ERROR-2026-11-16-01
## Inscripció GRUP: error públic específic per un intent UC107 pendent de conciliació

- **Data:** 16/11/2026.
- **Origen:** la responsable sol·licita un error definit quan existeix un intent reservat que no s'ha pogut conciliar i que impedeix repetir l'alta.
- **Estat funcional:** acordada per objectiu; implementació en branca candidata, sense desplegament acreditat.
- **Abast:** POST de confirmació de GRUP UC015/UC118, visualització WEB i observabilitat. Ni DDL, ni reintents automàtics, ni mutació del journal.

## Evidència real de WEB-DEV

POST de les 13:36:57 Europe/Madrid, traça `3ef2052ab997`: `UC107_ATTEMPT_REVIEW_REQUIRED`, fase `ENROLLMENT`, originat a `Uc107EnrollmentReceipt.php:215`. La consulta del repositori prova que `assertStartAllowed()` rebutja un `ACADEMIC_KEY` amb un rebut en estat diferent de `COMMITTED` o `RECONCILED_ABORTED`; evita una segona matrícula.

A `web_dev` hi ha **3 rebuts de GRUP** amb `IDPAG=2000067`, creats el 16/11/2026 00:19:46, tots `ID_RESERVED`, tres claus acadèmiques diferents, un sol hash de composició, sense `ID_INSC`, sense `RETURN_TOKEN`, sense files vinculades a `inscripcions` ni `respGrups` per aquest IDPAG, sense `group_enrollment_attempts` i sense `uc091_group_quote_snapshot`. Això prova un lot pendent, però **NO** acredita que l'intent inicial no produís altres efectes externs o que sigui segur retirar-lo sense conciliació.

## Contracte d'error

- **Codi públic estable:** `UC107_GROUP_PENDING_RECONCILIATION`.
- **Causa estricta:** etapa `ENROLLMENT` i raó interna classificada `UC107_ATTEMPT_REVIEW_REQUIRED`. No equiparar genèricament altres `RuntimeException` o un `409` d'oferta caducada amb aquest cas.
- **HTTP:** mantenir `503` fins a la reconciliació. Un `409` és interpretat pels clients existents com un motiu per revisar el resum; no s'ha de transformar un intent UC107 incert en autorització implícita de segon POST.
- **Capçaleres:** `X-Prisma-Group-Error: UC107_GROUP_PENDING_RECONCILIATION`, `X-Prisma-Group-Trace` amb valor aleatori; les capçaleres detallades de fase/raó continuen limitades a DEV.
- **Cos:** error de text pla diferenciable i sense dades personals; no incloure DNI, nom, correu, `IDPAG`, hash acadèmic, tokens, SQL ni secrets.
- **Interfície:** explicar que hi ha un intent anterior pendent de conciliació tècnica, mostrar només una traça opaca verificada, impedir segons POST en la mateixa pestanya i conservar exclusivament l'opció explícita de recuperar una alta ja confirmada en lectura.
- **Altres errors:** 403/405/409/422, 503 desconegut, i SMTP postcommit no canvien de contracte.

## Límit de la correcció

És **tipificació i presentació de l'error**, NO reparació automàtica ni identificació de l'excepció original de les 00:19:46. Els rebuts `STARTED`/`ID_RESERVED` són evidència durable; no aplicar `DELETE`, reset de `IDPAG`, canvi de `REQUEST_HASH` ni `UPDATE RECONCILED_ABORTED` sense una conciliació específica del lot complet, cobrament, matrícula, correu i quotes. L'operador de reconciliació UC107 individual no autoritza retirar components PACK/GRUP. Si la conciliació autoritzada posteriorment declara `RECONCILED_ABORTED`, és una operació diferent i auditable.

## Proves i desplegament

- Contracte de diagnosi PHP: `web/tests/uc118_group_503_diagnostics_main_contract.cjs`.
- Model de navegador amb single-flight: `web/tests/uc118_group_submission_singleflight_contract.cjs`, incloent el 503 tipificat i la prohibició del segon POST.
- Fitxers WEB que cal sincronitzar: `web/public/ajax/enviaDades_DescompteGrup.php`, `web/public/js1619773569/mostrarDescompteGrup.min.js`, `web/public/pagina_descompte_grup.php` (versió de caché).
- Pendent: `php -l`, proves natives Node i verificació HTTP amb `WEB-DEV` sense repetir cap alta incerta. Aquesta PR **no fa FTP, SQL, SMTP, SIF, Redsys ni AEAT**.

[Runbook WEB-DEV](../../../documentacio/07-operacio-i-desplegaments/WEB-DEV-GRUP-503-2026-11-14.md).
