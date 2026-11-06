# UC-020b · WEB-DEV: selector documental i error UNAVAILABLE (06/11/2026)

**Evidència aportada:** a la inscripció d'un curs, en seleccionar el descompte documental 5, el text del camp se superposa al selector natiu de fitxer. En confirmar, `enviarInscripcio.php` deriva al camí `requestSensitiveDiscountPendingEnrollment.php` i la resposta observable és `{"ok":false,"status":"UNAVAILABLE",...}`. **No s'ha demostrat que la matrícula hagi estat confirmada, ni que s'hagi custodiat cap document.**

## Diagnòstic de codi

- `web/public/css1619773569/inscripcio.min.css` situa tots els `label` dins `.prisma-container` en `position:absolute`, inclosa l'etiqueta d'un `input[type=file]` que no és un camp de text flotant. Això explica la superposició reproduïble per inspecció de CSS/HTML.
- `requestSensitiveDiscountPendingEnrollment.php` converteix en `UNAVAILABLE` les excepcions excepte el 409 (`REVIEW_REQUIRED`). El writer `UC020bPendingEnrollmentWriter` s'executa **abans** del transport opcional WEB→SIF. Per tant, l'error reportat correspon al tram d'admissió/persistència WEB, però el seu origen exacte no queda acreditat sense el nou codi de diagnòstic o el log.
- La visualització del camp amb fitxer prova que el formulari ha entrat en la branca dels tres flags WEB d'alta, stage i upload. **No** prova la preparació de l'esquema ni els permisos/HMAC/custòdia SIF.

## Correcció acotada candidata

1. CSS específic de `#cnt_input_carnet[data-uc020b-evidence-upload="1"]`: etiqueta en flux normal i selector a amplada limitada. Renovar només la versió del CSS de la pàgina.
2. Al catch del POST, codi d'error allowlisted `UC020B_*` o `UC087_*` i referència opaca de 16 dígits hexadecimals. El servidor registra **només** codi, categoria, estat HTTP i referència; no l'excepció crua, SQL, requestToken, DNI, nom o bytes. El text genèric i el bloqueig del pagament no canvien.
3. Test PHP pur, sense BD, per refusar els missatges arbitraris i validar les referències.

**No canvia** DDL, flags, catàleg, matrícula, idempotència, reserva IDPAG, pagament, documents SIF ni rols de Secretaria. Cap GO operatiu implícit.

## Per a l'acceptació DEV

- Verificar visualment selector i etiqueta amb un PDF/JPG/PNG fictici i amplada mòbil.
- Abans de repetir cap POST, comprovar la persistència de l'intent i executar el preflight de només lectura `web/database/diagnostics/web_dev_uc020b_preflight_readonly_2026_11_03.sql` sobre `web_dev`; les taules `inscripcions` i `uc020b_pending_enrollment_request` han de ser InnoDB i l'esquema de document acadèmic ha de coincidir.
- Si el POST torna a fallar, registrar el `code` i `reference` del JSON i cercar `UC020B_PENDING_FAILURE ref=<reference>` al log privat. No retornar a fer l'alta amb un token diferent ni compartir fitxers sensibles.
- Després de resoldre WEB, validar el preflight SIF separat `sif/database/diagnostics/sif_dev_uc020b_preflight_readonly_2026_11_03.sql` i l'upload amb un cas sintètic abans d'habilitar altres entorns.

**Estat:** codi proposat en branca; HTML/CSS, HTTP, MySQL, PHP-FPM, custòdia privada i E2E en hosting **NO PROVATS**. PR #1593 toca el mateix `pagina_inscripcions.php` i cal reconciliar el canvi de versió de JS/CSS, preservant-los tots dos abans de fusionar.
