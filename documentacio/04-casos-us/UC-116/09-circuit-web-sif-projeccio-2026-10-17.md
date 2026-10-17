# UC-116 · WEB–SIF, upload i projecció comercial (17/10/2026)

**Baseline inicial main:** 89859625f94629c56d83649cf7c62358a962f22d. **Base apilada:** #972 @ 841bcd9bf7923a3eed8013f639de32a73ccf649d, que depèn de #958. **Estat: en branca, PARCIAL, NO-GO.** No merge, FTP, migracions executades, grants reals, flags ni cron.

## Regles i procedència

Consultats AGENTS.md, registre/protocol DEC-GOV, la fitxa històrica v2.2 UC-116 (blob e4eb68a90be247b28f7b685fa12cc44a227b6c1d), README i PR #950/#958/#972/#996. DEC116-01…05 històriques: Secretaria revisa manualment; permisos diferenciats per acció/rol/expedient; retenció tres mesos des de resolució, final de mes pendent; no cobrar pendent; mantenir matrícula després de denegació i oferir AP/ordinària. La reconciliació al registre canònic i matriu efectiva segueixen pendents. No convertir error tècnic o estat pendent en denegació. Original i codi-drive no s'han modificat.

## Flux executable d'aquesta candidata

1. **Alta UC107:** WEB manté el writer actual i el rebut de confirmació V2; el navegador conserva també el requestToken privat generat per uc107-request.js. No es modifica web/ajax/enviarInscripcio.php.
2. **Pujada nova:** web/ajax/uc116-submeter-justificant.php exigeix POST mateix origen, XMLHttpRequest, 2 testimonis de la mateixa alta COMMITTED, token V2 AES-GCM, màxim 24 h, fitxer PDF/JPEG/PNG fins a 2 MiB i matrícula documental TIPUS_DESC 5–8 pendent i no cobrada. L'ID, curs, document i import no s'agafen d'un camp del navegador. No desa fitxers a web/ajax/carnets ni envia SMTP.
3. **Client WEB → PAY:** web/inc/Uc116SifDocumentClient.php signa HMAC amb nonce nou, TLS, host del mateix entorn, cap redirecció. Dos POST: /api/discount-evidence/enrollment.php per vincle de matrícula i /api/discount-evidence/manage.php submit per bytes/custòdia. No torna UUID, PII ni URL als usuaris. web/js1619773569/uc116-upload.js és el mòdul preparat per al JS compartit propietari #950/#963.
4. **Alta SIF:** DiscountEvidenceEnrollmentStager exigeix InnoDB/locks WEB, comprova IDPAG únic, crea/reutilitza comercial_operation SOURCE_TYPE=UC116_DOC, NON_BILLABLE, import zero, participant pseudonimitzat, discount_validation PENDING. Grant SUBMIT_EVIDENCE exclusiu de l'actor servidor explícit, TTL configurat, sense READ/DECIDE ni renovació implícita de revocacions. Sense mutació fiscal ni cobrament.
5. **Revisió:** API manage de #972 registra decisió manual i feina durable REVIEW/PENDING_PROJECTION; no equival a aplicar tarifa ni enviar correu. La pantalla i grants de Secretaria continuen sota els fronts de UC019/111.
6. **Projector:** DiscountEvidenceCommercialProjectionService revisa work, evidència READY única, subjecte, pagaments/factures, WEB i preus vigents. APPROVED: journal WEB i VALID_DESC 0→1 només si el preu segueix sent exacte. REJECTED: journal d'oferta AP/ordinària AWAITING_RECONFIRMATION però deixa TIPUS_DESC, VALID_DESC i A_PAGAR intactes, mantenint el pagament bloquejat fins acceptació nova. Es confirma primer WEB, després ACK de work SIF; en crash es reusa journal idempotent. Cap mail, càrrec ni factura.
7. **Operació:** sif/scripts/project-discount-evidence.php és CLI dry-run per defecte; --apply exigeix flag explícit i entorn no productiu. web/database/migrations/2026_10_17_000116_discount_documentary_projection.sql és DDL additiu NO EXECUTAT. #1029 aporta diagnòstic read-only; #972 retenció amb journal.

## Proves i límits

**PASS locals:** 22 policy matrícula, 37 stager PDO simulat, 14 HMAC WEB, 25 policy comercial, 42 projector PDO simulat; lints PHP i sintaxi JS. Els 37/42 de dobles PDO són proves locals: no pressuposen MySQL/ACID ni CI verd; cal comprovar el runner i SHA publicats abans de comptar-los com a proves CI.

**NO EXECUTAT:** migració i FK, HTTP HMAC amb BD real, navegació i CSRF/sessió, TLS real entre WEB i PAY, locks MySQL multiserver, SMTP, Redsys/AEAT, E2E, purga física i backups. Les proves d'entorn continuen ajornades.

**Dependències que impedeixen tancar:**
- #950/#963: incorporar crida al nou mòdul d'upload al JS compartit, conservar contingència i retirar ruta pública legacy.
- #996: doble gate de pagament WEB+SIF de descomptes documentals 5–8, incloent POST forjat.
- #906/#915/#1004: pantalla i handler de Secretaria, permisos per cas, consulta/descàrrega/decisió i notificació sense causa personal; no duplicar UI ni donar grants USOC per defecte.
- Denegació: nova pantalla d'oferta AP/ordinària amb acceptació autenticada, preu revalidat al clic i enllaç de pagament recuperable; l'oferta registrada no habilita automàticament pagament.
- Decisions i dades: matriu de rols, prova mínima per categoria, final de mes, pendents sense resolució, versions múltiples, root privat, antics fitxers/aliases públics i política de còpies.

**Configuració posterior:** secrets HMAC fora de Git, SIF_ENV, SIF_LEGACY_DB_DSN, WEB_UC116_SIF_KEY_ID/SECRET/ACTOR/ROLE, SIF_UC116_ENROLLMENT_ACTOR/ROLE, SIF_UC116_SUBMIT_GRANT_TTL, SIF_UC116_ROLES_BY_ACTION_JSON, root privat, InnoDB i SIF_UC116_PROJECTION_ENABLED (OFF). No s'autoritza activació per haver publicat aquests fitxers.

**Resultat:** implementació de fronts no compartits i documentació versionable, sense suposar UC completada, integrada o desplegada.

## Addenda 17/10 — compte WEB de projecció segregat

La revisió del runtime ha confirmat que `ConnectionFactory::makeLegacy` s'alimenta del compte `SIF_LEGACY_DB`, definit com a lector. **SUPERADA PER aquesta addenda** qualsevol instrucció anterior que el fes servir per INSERT/UPDATE de projecció. El CLI fa servir `DiscountEvidenceWebWriterConnection` amb credencials independents `SIF_UC116_WEB_WRITE_DSN`, `SIF_UC116_WEB_WRITE_USER`, `SIF_UC116_WEB_WRITE_PASSWORD`, `SIF_UC116_PROJECTION_ENABLED=1` i SIF_ENV DEV/TEST/PRE; cap valor predeterminat, activació o secret. El compte s'ha de provisionar amb privilegis mínims de SELECT de fonts comercials, INSERT/SELECT de `discount_documentary_projection` i UPDATE estrictament de `inscripcions.VALID_DESC`, després de revisar SQL real i proves. No reutilitzar el compte d'UC-019 ni ampliar el lector. Sense proves de BD o permisos provisionats, la projecció roman NO-GO.

## Addenda 17/10/2026 · Ordre dels bloquejos entre matrícula i projector

**SUPERADA PARCIALMENT** la lectura anterior que donava per demostrada la serialització amb la sola existència de transaccions `FOR UPDATE`. `DiscountEvidenceEnrollmentStager` començava bloquejant `WEB.inscripcions` i després SIF, mentre el projector `DiscountEvidenceCommercialProjectionService` bloqueja primer SIF i després WEB: en concurrència això pot crear una espera circular.

**Correcció al front propietari #1049:** `sif/src/Service/DiscountEvidenceEnrollmentStager.php` adquireix ara transacció SIF i bloqueig `FOR UPDATE` de la clau única d'idempotència `UC116|DOC|INSCRIPCIO:<ID_INSC>` abans de bloquejar la matrícula WEB. Conserva el preflight InnoDB, la unicitat IDPAG, la relectura de subjecte i tarifa, les transaccions i la recuperació amb rollback. Després d'aquest lock es pot establir el snapshot WEB i fer INSERT/REPLAY al SIF sense invertir l'ordre respecte del projector. No s'han afegit writes fiscals ni intents Redsys.

**Prova:** `sif/tests/run-uc116-enrollment-stager-fakepdo.php` registra l'ordre de les consultes i exigeix `SIF:SIF_IDEMPOTENCY` abans de `WEB:WEB_ENROLLMENT`, preservant totes les comprovacions d'idempotència, canvi d'identitat, TTL i grants existents. El runner ampliat encara **NO EXECUTAT** en aquest torn; cal provar MySQL real/ACID/concurrència abans de GO. No hi ha cap intent de pagament, publicació, DDL o desplegament.
