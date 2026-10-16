# UC-107/18 · Vinculació Moodle acreditada dins de l'emissor V2 WEB

**Data:** 17/10/2026. **SHA main de partida:** `40a7c5cfae8b277d2aa4dbe923025b81388d72bb`
(després del primer tall `1d8538ad50af6da47e3db4f64a36acf041528d50`).
**Branca:** `fix/uc107-portal-verified-binding-20261017`.
**Estat:** codi i documentació CANDIDATS / NO-GO fins a revisió i merge autoritzats.
No s'ha fet cap desplegament ni s'han executat DDL, flags o proves finals.

## Fallada concreta acreditada per inspecció del circuit real

El writer `web/ajax/enviarInscripcio.php` desa `inscripcions.USUARI`
derivat dels dígits del document, no de Moodle. Els accessos UC-106
actuals al portal exigeixen binding per matrícula `VERIFIED` del compte
Moodle (`MOODLE_ORIGIN + MOODLE_USER_ID`) i les instantànies originals WEB.
No obstant, `intranet-alumne/ajax/cursos/obtenirUrlConfirmacio.php`
encara només enviava `username` al broker. El seu emissor a WEB
`Uc107ConfirmationRecovery::OWNED_SQL` rebutjava l'alumne si aquest nom
alfanumèric era diferent d'`inscripcions.USUARI`.
És una incompatibilitat real del contracte, no s'assumeix cap
correspondència per DNI, correu o conversió de Moodle ID.

## Recorregut després de la correcció proposada

1. **Navegador → Moodle.** La petició POST de recuperació requereix sessió
   Moodle viva i `confirm_sesskey`; `CampusPaymentSession::principal()`
   retorna `origin`, `user_id` estable i `username` de servidor.
   El preflight `Uc106VerifiedCampusAccess::assertBoundEnrollment`
   comprova la matrícula WEB i el binding acreditat.
2. **Portal → WEB privat.** `Uc107RecoveryPrivateClient::portal` passa
   `idInsc`, `origin`, `userId`, `username` dintre del cos JSON
   autenticat amb HMAC SHA-256 exclusiu PORTAL, nonce i timestamp.
   `Uc107RecoverySignedProtocol` rebutja claus inesperades, principals
   invàlids, HMAC inexacte i peticions caducades. El username no es fa servir
   per determinar la propietat.
3. **WEB autoritatiu.** `uc107ConfirmationRecoveryInternal.php` verifica
   HTTPS, host fix, content-type i cos signat abans de BD; usa exclusivament
   WEB.params.keyEncriptar per al V2. `Uc107ConfirmationRecovery` exigeix
   `inscripcions`, `uc107_confirmation_reissue_audit` i, en PORTAL,
   `uc106_campus_enrollment_binding` amb engine InnoDB; inicia transacció.
   Reexecuta `Uc106VerifiedCampusAccess::assertBoundEnrollment` contra
   `CONFIRMATION_SQL LIMIT 2 FOR UPDATE` amb el **mateix mysqli**:
   `VERIFIED`, origen/ID, prova/actor, snapshots WEB, matrícula 0/1,
   tipologia individual, IDPAG no compartit ni amb baixes, no revocat.
4. **Confirmació durable.** WEB torna a consultar la matrícula original
   sota `FOR UPDATE`, verifica scope COURSE/TALLER i IDPAG, emet token AEAD V2
   i persisteix hash de bearer, actor pseudònim i `REQUEST_HASH UNIQUE`
   abans de COMMIT; retorna URL PAY del mateix entorn amb bearer només en
   fragment. No crea nova matrícula ni reserva IDPAG; no hi ha SMTP,
   Redsys, CHARGE, factura ni AEAT.
5. **Secretaria.** Manté autenticació staff, rol independent, CSRF,
   atestació d'identitat i referència d'incidència. Reemet un V2 original
   sense compte Moodle, mai accedeix a la clau mestra WEB.

**Errors i recuperació:** HMAC/forma invàlids/caducats → 403/422;
binding absent, pendent, revocat, snapshots discrepants, altre compte,
IDPAG compartit o estat/tipus no admesos → 409;
BD/engine/auditoria/commit incerts → 503 i resposta neutra sense bearer.
El reús de nonce és bloquejat per índex únic; no s'intenta una alta o un
cobrament de nou. Revocar el binding talla **noves** reemissions, però
no revoca automàticament un V2 ja lliurat: limitació explícita.

## Comparació canònica / codi-drive / original

| Ruta | Tractament i procedència |
| --- | --- |
| `web/inc/Uc107ConfirmationRecovery.php` | **ADAPTAT**: elimina `OWNED_SQL`, revalida binding dins de la transacció V2; sense homòleg V2 en origen |
| `web/inc/Uc106VerifiedCampusAccess.php` | **ADAPTAT**: `CONFIRMATION_SQL` bloquejant, preserva `COURSES_SQL` i `PAYABLE_SQL` |
| `web/inc/Uc107RecoveryPrivateClient.php`, `web/inc/Uc107RecoverySignedProtocol.php` | **ADAPTATS**: principal de sessió al cos HMAC; credencials independents per canal |
| `web/ajax/uc107ConfirmationRecoveryInternal.php` i `intranet-alumne/ajax/cursos/obtenirUrlConfirmacio.php` | **ADAPTATS**: emissor WEB rep account ID acreditat, no username aïllat |
| `web/tests/fixtures/uc107_confirmation_recovery_mysqli_model.php`, `web/tests/uc107_confirmation_recovery_no_db.php`, `intranet-alumne/tests/uc107_confirmation_navigation_contract_test.cjs` | **ADAPTATS**: regressions sintètiques preparades; NO EXECUTADES |
| `intranet-alumne/config/uc107-confirmation-recovery.json`, decisió 03, README UC107, dossier 18 | **ADAPTATS / NOUS**: contracte i gates actualitzats |
| `web/database/migrations/2026_10_17_uc106_verified_campus_binding.sql` i `2026_10_16_uc107_confirmation_reissue_audit.sql` | **JA VERSIONATS**, DDL NO EXECUTADA, verificació física pendent |
| `sif/config/pay-domain-deployment.json` | **JA CONSOLIDAT**: endpoint WEB, clients UC107 i lector UC106 disponibles al manifest de codi, no al hosting |
| `original/web/ajax/inscripcioDuplicada.php` (blob `1fc459fbbf84cafddfe81165a1bd26c3f5256dc2`) | **SUBSTITUÏT**: consulta pública antiga revelava matrícula |
| `codi-drive/web-actual/ajax/inscripcioDuplicada.php` (blob `b023109f45ee7306273371e72f4312716e768fbd`) | **SUBSTITUÏT**; `web/ajax/inscripcioDuplicada.php` blob `80b150b268cef3d26e1016974269a54f7d82be3c` retorna 410 |
| `codi-drive/web-actual/ajax/mostrar_confirmacio_inscripcio_automatic.php` (`86f6b39c855ea275095418c1ef9b597831f0b6c5`) | **SUBSTITUÏT/ADAPTAT** per `web/ajax/mostrar_confirmacio_inscripcio_automatic.php` (`0a75d588f2210a0ccc218775f455d0524020993a`), lector V2 |
| `web/ajax/enviarInscripcio.php` | **JA CONSOLIDAT a main**, però delta concurrent en #978/#1000/#973; NO TOCAT |

Els components RECUPERACIO V2 no tenen homòleg canònic recuperable a
`original/` o `codi-drive/`. No restaurar V1, consultes públiques, escriptures
fiscals, secrets ni cap fitxer des de les carpetes històriques.
Tampoc competir amb #976 (GRUP), #1035 (UC-116) ni REGAL/AMICS aparcats.

## Proves preparades, límits i gates finals

**Revisió estàtica:** traça de callers, payload exacte, preflight transaccional,
`FOR UPDATE`, reemissió V2 i diff sobre blobs publicats. No equival a
prova d'execució PHP, Node, MySQL, navegador o hosting.

**NO EXECUTATS intencionadament:** `php -n web/tests/uc107_confirmation_recovery_no_db.php`,
`node intranet-alumne/tests/uc107_confirmation_navigation_contract_test.cjs`,
lint PHP i paquet final `UC107-FIN-01..17` (inclosa concurrència MySQL,
HTTP, SMTP, Redsys, PAY/SIF, AEAT i E2E). Vegeu
`documentacio/05-proves-i-evidencies/UC-107/PROVES-DIFERIDES-FINAL-DESENVOLUPAMENT.md`.

**Pendents d'entorn i dades:** vhosts WEB/portal/INTRANET/PAY HTTPS amb
`SIF_ENV` coherent, cURL i HMAC separats mínim 32 bytes, flag
`UC107_CONFIRMATION_RECOVERY_ENABLED` OFF fins autorització, DDL UC106 i
UC107 aplicada només després de preflight, permisos restringits, procés
humà de verificació i revocació de comptes Moodle, cobertura de comptes
alfanumèrics, IDPAG compartides i migració de registre històric.
Cap binding real s'ha acreditat i no hi ha backfill ni inferència automàtica.
La verificació en MySQL de locks entre lectura i reemissió roman
pendent. La configuració real i la validació funcional són gates separats.
