# UC-020b · Diagnòstic segur de l'HTTP 503 en pujar un justificant (09/11/2026)

**Origen:** prova de WEB-DEV a `/ajax/uc020b-submeter-justificant.php` amb mètode `POST`, `Origin: https://web-dev.prisma.cat`, petició multipart de 298649 bytes i resposta HTTP 503 `UC020B_EVIDENCE_NOT_CONFIRMED`. Les capçaleres no identifiquen la causa interna. No s'ha confirmat la custòdia del justificant. No incorporar cookies, identificadors de sessió, bytes, noms de fitxer ni dades d'identitat als rebuts.

**Decisions que es mantenen:** `DEC-UC020B-PROVA-DOCUMENTAL-MATRICULA-2026-11-03-01`, `DEC-UC020B-CATALEG-UNIFICAT-CUSTODIA-2026-11-02-01`, `DEC-UC020B-VALIDACIO-SENSE-REACCEPTACIO-2026-10-26-03`. És instrumentació de diagnosi; no aprova o activa el descompte, l'emmagatzematge, cap rol ni cap pagament.

## Diagnòstic de codi

- La mida total de la petició és inferior a 2400000 bytes; tanmateix, la mida real i el MIME del fitxer només queden verificats al PHP receptor.
- El JavaScript invoca `uc020b-submeter-justificant.php` només quan el rebut d'inscripció retorna `SIF_OPERATION_STAGED`. El PHP **torna a validar** el mateix staging amb el rebut WEB original, sense permetre un document amb staging incert.
- El `catch` de la ruta retornava qualsevol error, inclosos errors de configuració o de PAY, amb el mateix JSON. Amb la informació observada no es pot atribuir unívocament el 503 a WEB, a SIF, a UC116 o a l'arrel privada.

## Canvi de codi

- Marcadors fixos de fase: `ORIGIN`, `DEV_GATE`, `MULTIPART`, `CAPABILITY`, `FILE_VALIDATION`, `WEB_DATABASE`, `WEB_RECEIPT`, `FILE_READ`, `SIF_STAGE`, `UC116_CLIENT`, `UC116_CASE`, `UC116_CUSTODY`.
- El `catch` conserva l'HTTP i el codi públic `UC020B_EVIDENCE_NOT_CONFIRMED`; afegeix `reference` opaca de 16 dígits hexadecimals i capçalera `X-Prisma-UC020B-Evidence-Reference`.
- **Només després** de validar token 256 bits + rebut WEB pendent pot retornar `phase` i `diagnostic`, amb codis UC020B/UC116 estrictament allowlisted o classes genèriques (`DATABASE_FAILURE`, `PHP_RUNTIME_FAILURE`, `UNCLASSIFIED_FAILURE`).
- Al log privat DEV, `UC020B_EVIDENCE_FAILURE ref=... phase=... reason=... http=...`, sense SQL, excepcions lliures, HTTP body, identificadors de matrícula, `REQUEST_HASH`, document, DNI, correu ni claus HMAC.
- Cap comportament comercial, fiscal o de custòdia canviat; els ACK `PENDING_REVIEW`, `STORAGE_STATUS=READY` i comparació SHA-256 romanen obligatoris.

## Lectura del resultat de la següent prova

- `phase=SIF_STAGE`: comprovar URL exacta de stage, HMAC, flags i el registre intern PAY.
- `phase=UC116_CLIENT`: comprovar només presència i concordança **privada** de `WEB_UC116_SIF_KEY_ID`, `WEB_UC116_SIF_SECRET`, `WEB_UC116_SIF_ACTOR`, `WEB_UC116_SIF_ROLE`. No enviar-ne els valors.
- `phase=UC116_CASE`: a PAY verificar `SIF_UC116_ENROLLMENT_ACTOR/ROLE`, `SIF_UC116_SUBMIT_GRANT_TTL`, `SIF_UC116_ROLES_BY_ACTION_JSON`, `SIF_UC020B_INTAKE_DEV_ENABLED`, `SIF_UC020B_ENROLLMENT_EVIDENCE_DEV_ENABLED`, `SIF_UC020B_INTAKE_*_JSON`, grants i operació existent. No assumir que el 503 és només de credencials.
- `phase=UC116_CUSTODY`: comprovar la custòdia `SIF_UC116_PRIVATE_ROOT` fora de `public`, permisos del procés PHP i estat `discount_evidence.STORAGE_STATUS` amb consulta privada autoritzada. Un error aquí pot deixar un expedient `PENDING`; no crear-ne un segon.
- Si `phase` no apareix, la validació del rebut original no s'ha completat o ha fallat abans de l'autorització; consultar només el registre privat per la `reference`.

**No fer noves matrícules:** abans d'una nova petició de prova, reconciliar les anteriors per `ID_INSC`, `REQUEST_HASH` existent, `commercial_operation`, `discount_validation` i `discount_evidence`. Conservar el token original en sessió segura. L'endpoint limita el rebut de WEB a 86400 segons des de `CREATED_AT`; les pujades fora de termini requereixen flux autoritzat de recuperació, no canviar aquest límit a cegues.

## Estat

- **IMPLEMENTAT** en branca GitHub: observabilitat segura de la ruta actual, test estàtic `web/tests/uc020b_evidence_upload_diagnostic_contract.test.cjs`.
- **COMPROVAT:** 27 condicions estàtiques sobre els blobs de GitHub; l'execució nativa `node`, `php -l` i proves HTTP/DB/FTP encara no estan acreditades.
- **PENDENT DE VERIFICACIÓ:** desplegar fitxer revisat a WEB-DEV, reproduir **amb la mateixa matrícula i capacitat original**, obtenir `reference` + `phase` i verificar custòdia real. Sense GO a PRE/PROD, pagaments ni emissió fiscal.
