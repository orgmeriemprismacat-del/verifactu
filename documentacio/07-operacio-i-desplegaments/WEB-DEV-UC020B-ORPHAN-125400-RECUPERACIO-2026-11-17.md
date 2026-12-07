# UC020b · reconciliació controlada del rebut orfe 125400 (WEB-DEV, 17/11/2026)

## Fet comprovat
Resultat de la responsable: `web_dev.idpag_sequence.LAST_IDPAG=3000016`,
`MAX(inscripcions.IDPAG)=3000013`, `MAX(respGrups.IDPAG)=3000013`.
Els tres IDs reservats sense matrícula no són un error: la reserva és durable i
independent del COMMIT del writer. **No tocar `idpag_sequence`.**

`uc020b_pending_enrollment_request.ID_INSC=125400`,
`CREATED_AT=2026-11-17 00:00:27`, sense coincidència en
`inscripcions.ID` (JOIN nul): **rebut orfe WEB**.
Els índexs únics físics comprovats a `web_dev` són
`inscripcions.PRIMARY(ID)`, i en el rebut `PRIMARY(REQUEST_HASH)`,
`uq_uc020b_pending_academic(ACADEMIC_KEY)`,
`uq_uc020b_pending_insc(ID_INSC)`.
El 1062 de les 00:03:09 UTC és **compatible** amb el rebut orfe, però el log
inicial no acreditava la clau concreta. No inventar identitat o duplicat fiscal.

El writer de `main` ja denega `UC020B_PENDING_ACADEMIC_RECEIPT_CONFLICT`
abans de reservar un altre IDPAG. **Aquest 409 no elimina l'orfenesa**:
és necessari un procediment d'operador separat de la matrícula pública.

## Ordre de desplegament, per evitar reusar el token antic

1. Revisar/mergir el canvi del writer i **desplegar per FTP només** `web/app/inc/UC020bPendingEnrollmentWriter.php` a WEB-DEV, respectant l'arrel real. Aquesta classe accepta que la taula d'arxiu encara no existeixi; quan s'hagi creat, impedirà reutilitzar el `REQUEST_HASH` quarantinat.
2. Executar els dos preflights als hosts corresponents. Si SIF o altres ponts contenen cap fila de l'expedient 125400, **aturar** l'operació (no quarantena, no reintent).
3. Amb els dos preflights nets i backup WEB, posar en quarantena 125400 via phpMyAdmin, amb proves del triple recompte 1/1/1, i conservar l'arxiu segons la retenció aplicable.
4. Iniciar una **inscripció nova** des del formulari WEB (token de sol·licitud nou); si apareix 409 per altres motius, tornar al log opac i investigar, no provar diversos tokens en bucle.

Cap d'aquests passos actualitza automàticament PAY, SIF o l'entorn FTP. No presentar la fusió a GitHub com a prova de desplegament.

## Reparació preparada, no executada
1. Executar els dos preflights en **hosts diferents**:
   `web/database/maintenance/2026_11_17_uc020b_125400_web_preflight_readonly.sql`
   a WEB-DEV i
   `web/database/maintenance/2026_11_17_uc020b_125400_sif_preflight_readonly.sql`
   a PAY-DEV. Les consultes WEB han d'acreditar fila 125400 sense matrícula i comptadors
   WEB_PROJECTION / WEB_NOTIFICATIONS / UC107_RECEIPTS / UC106_ATTEMPTS = 0.
   A PAY-DEV / `sif_dev`, les dues consultes d'operació i beneficiari han de
   retornar **zero**. Si hi ha qualsevol dada, STOP: recuperar la matrícula
   original o escalar l'expedient; NO esborrar un rebut signat o una prova.
2. Només en absència provada de dependències, desar un backup de `web_dev`,
   aturar proves simultànies del mateix curs/alumne i executar el SQL
   `web/database/maintenance/2026_11_17_uc020b_125400_quarantine_manual.sql`
   **en una sola execució** de phpMyAdmin. Per defecte
   `@uc020b_sif_verified=0`, `@uc020b_operator=''`: no mou res.
   Canviar a 1 i indicar identificador d'operador després del preflight.
3. L'operació guarda íntegrament l'original en una taula privada InnoDB
   `uc020b_orphan_receipt_quarantine`, conserva el mateix
   REQUEST_HASH / ACADEMIC_KEY / QUOTE_FINGERPRINT / preus / data, registra
   referència `2792cd90ea6dabc0` i responsable, i només llavors retira
   **exactament** la fila 125400 de la taula activa.
   El named lock és el mateix de UC107; l'operació verifica que no existeixen
   inscripció, projecció, notificacions ni intent UC106/UC107.
   **No esborrar l'arxiu durant la reconciliació**: conservar-lo sota la política de retenció autoritzada, sense conservar documentació sensible més enllà del termini aplicable. No s'alteren imports, SIF, IDPAG ni altres files.
4. Verificar `COPIED=1, REMOVED=1, MARKED=1, ORIGINAL_COUNT=0`;
   si la condició no es compleix, STOP (no repetir a cegues).
   Revisar primer l'estat de la petició original del navegador; si el
   `requestToken` corresponia a una matrícula eliminada, cal una sol·licitud
   nova controlada després de la quarantena, sense reutilitzar el rebut orfe.

**Límits:** no hi ha accés autenticat al MySQL real, ni a PAY-DEV, ni
prova d'absència d'operacions SIF en aquesta conversa. No s'ha executat cap
`DELETE`, DDL, FTP, cap factura ni cobrament. L'arxiu manté la traça,
però la quarantena no substitueix la prova fiscal/UC116.

El `CREATE TABLE` de la quarantena s'executa fora de la transacció
per la naturalesa DDL de MySQL; no canvia el registre actiu si els gates
`@uc020b_sif_verified` i `@uc020b_operator` no s'habiliten.
Una interrupció de la consulta pot deixar un snapshot d'auditoria sense
retirar el rebut, però no hi ha supressió sense còpia.

## Control d'idempotència postquarantena

El writer `UC020bPendingEnrollmentWriter` consulta opcionalment la taula privada d'arxiu quan existeix, i **bloqueja la reutilització del `requestToken` original** (`UC020B_PENDING_ARCHIVED_REQUEST_CONFLICT`, 409). El codi funciona en instal·lacions anteriors sense taula d'arxiu; si existeix, exigeix InnoDB. Això evita que el mateix `REQUEST_HASH` de l'operació desapareguda passi a una matrícula diferent. Després d'una quarantena validada, cal una **petició nova controlada** i no reexecutar el POST anterior. No s'emeten pagaments ni factures en aquest control.
