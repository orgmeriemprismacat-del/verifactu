> **DOCUMENT HISTÒRIC · SUPERADA PARCIALMENT PER [DEC-UC106-IDENTITAT-AUTOMATICA-2026-10-17-02](../../../00-control/01-governanca/DEC-UC106-IDENTITAT-AUTOMATICA-2026-10-17-02.md)**: el requisit nou de taula/vinculació manual `VERIFIED` amb Moodle.user.id no s'ha aprovat i queda substituït per la **revalidació automàtica de `Moodle.username == WEB.inscripcions.USUARI` dins la transacció WEB**, per a l'ID de matrícula original. Secretaria no fa cap vinculació de comptes. **NO ESTAN SUPERATS** el HMAC de canal, el bloqueig InnoDB de matrícula, els tokens V2, el registre d'auditoria, els permisos propis de Secretaria per lliurar confirmacions i les proves finals. [Dossier i codi UC106/34](../UC-106/34-identificacio-automatica-original-2026-10-17.md). Es manté a continuació la traça antiga, no és un contracte aplicable actualment.

# UC-107 · Comprovant V2 amb titularitat Moodle verificada a WEB

**Data:** 17/10/2026. **Base de codi:** `main@40a7c5cfae8b277d2aa4dbe923025b81388d72bb`, després de #1047 i de la consolidació UC-106 de vinculacions verificades. **Decisions vigents no alterades:**
`DEC-UC107-DUPLICAT-LEGACY-2026-10-16-01` (DNI/CURS/ANY/MES, INSC CURS 0/1 incloent impagats), `DEC-UC107-CONFIRMATION-V2-2026-10-16-02`, `DEC-UC107-RECUPERACIO-V2-PORTAL-SECRETARIA-2026-10-16-03`.
El secret mestre V2 continua exclusivament a WEB, i l'alumne o secretaria poden demanar un nou enllaç sense repetir cap alta, IDPAG, SMTP, Redsys ni factura.

## Defecte efectiu descobert després de la incorporació UC-106

El writer WEB històric desa `inscripcions.USUARI` com a **dígits del document**. L'autenticació Moodle retorna `username` i `user.id`, que no necessàriament corresponen a aquests dígits. El nou `Uc106VerifiedCampusAccess` de main ja exigeix una vinculació individual **acreditada** de `ENROLLMENT_ID`, `IDPAG_SNAPSHOT`, `WEB_OWNER_SNAPSHOT`, `MOODLE_ORIGIN` i `MOODLE_USER_ID`, amb estat `VERIFIED`, verificació documentada i no revocada.

El portal `ajax/cursos/obtenirUrlConfirmacio.php` començava a utilitzar el guard correcte `assertBoundEnrollment`, però tot seguit feia la petició HMAC WEB amb **només el `username`**. L'emissor WEB UC107 encara feia `BINARY CAST(i.USUARI AS CHAR)=BINARY ?` contra aquest username. Així, **una matrícula correctament vinculada a un compte Moodle legítim continuava sense poder generar V2**. Confiar en un username coincident tampoc és una prova d'identitat suficient.

## Implementació selectiva proposada

1. `Uc107RecoveryPrivateClient::portal` ara accepta un principal de servidor `{origin,user_id,username}`. Només la sessió Moodle viva `CampusPaymentSession::principal()` pot produir-lo. La petició HMAC PORTAL cobreix `moodleOrigin`, `moodleUserId`, `username`, `idInsc` i canal. **No** rep un ID Moodle o un origen del navegador.
2. `Uc107RecoverySignedProtocol::verify` exigeix el nou schema de payload PORTAL de manera exacta; rebutja la variant antiga amb només username. Manté l'HMAC separat del canal SECRETARIA, el nonce anti-replay, timestamp, body SHA256 i validació constant-time.
3. `web/ajax/uc107ConfirmationRecoveryInternal.php` reconstrueix un principal exclusivament des del missatge HMAC verificat. Elimina la dependència de `WEB.USUARI=Moodle.username`.
4. `Uc107ConfirmationRecovery::forStudent` ja no reconeix username com a titular. Dins **la mateixa transacció InnoDB** que emet el V2 i insereix el registre d'auditoria, consulta `Uc106VerifiedCampusAccess::assertBoundEnrollment(...,true)`: vinculació individual `VERIFIED` no revocada, origen exactament igual al de Moodle, ID estable, snapshots de propietari i IDPAG vigents i IDPAG no compartida. El `FOR UPDATE` opcional bloqueja el registre vinculat i la matrícula mentre s'emet la capacitat; per defecte els altres usos de la classe UC-106 conserven les lectures existents.
5. Després revalida la matrícula sota `SECRETARY_SQL` també amb `FOR UPDATE`, comprova estat i tipus CURS/USOC/TALLER, emet V2 AEAD amb la clau WEB i registra l'emissió en `uc107_confirmation_reissue_audit` abans de lliurar l'URL PAY fragment. L'actor del portal és un pseudònim derivat de l'origen i l'ID Moodle **estable**, no el username.
6. La via SECRETARIA preserva el control independent de sessió, rol, verificació de la identitat, referència del cas i auditoria. Una matrícula sense vinculació Moodle pot continuar tractant-se **només per secretaria** després de comprovar el titular. No hi ha fallback a DNI, correu o username.

**Fail-closed:** falta de la migració de vinculació, fila absent/PENDING/REVOKED, origen o ID Moodle no concordant, snapshot WEB modificat, IDPAG compartida, matrícula fora 0/1 o canal incompatible = cap token. Errors DB/capçalera/HMAC/commit = no retornar bearer ni repetir matrícula.

## Procedència dels fitxers

| Ruta | Blob main inicial | Classificació |
| --- | --- | --- |
| `web/inc/Uc106VerifiedCampusAccess.php` | `e08f5e5f4c444cc146a4e7ff1b541199698f99db` | **Adaptat mínim**: lectura opcional `FOR UPDATE` per al servei WEB, callers UC-106 intactes |
| `web/inc/Uc107ConfirmationRecovery.php` | `24ca82e551a9666eef37fd9432a860c108a65e7b` | **Adaptat**: comprovació de titularitat per binding verificat, no username |
| `web/inc/Uc107RecoveryPrivateClient.php` | `0b7f3c5a48c94017e855d1ee29a109484ceabf51` | **Adaptat**: principal signat per HMAC |
| `web/inc/Uc107RecoverySignedProtocol.php` | `3f8f7b371c9561cfb437c1799e4b3f09fd1cce1d` | **Adaptat**: schema PORTAL estricte, SECRETARIA preservat |
| `web/ajax/uc107ConfirmationRecoveryInternal.php` | `98ae0878a024dae03d0ebde3fe8eaedf8984e84b` | **Adaptat**: transmet principal acreditat a WEB |
| `intranet-alumne/ajax/cursos/obtenirUrlConfirmacio.php` | `4ea794e34766b462335cdf803f15711f02e0779b` | **Adaptat**: envia el principal real del Moodle, després del preflight vinculant UC106 |
| `web/tests/fixtures/uc107_confirmation_recovery_mysqli_model.php` | `73d21a7d371ec3477ca9303fdf81b4b1f8e9bc8e` | **Adaptat**: model de vinculacions verificades, revocació, instantànies i lectura sota lock |
| `web/tests/uc107_confirmation_recovery_no_db.php` | `121f08a7edd68b56db1ae88310bccc0fe7e57954` | **Adaptat**: username diferent de WEB.USUARI, mateix ID estable, denegacions i replay |
| `intranet-alumne/tests/uc107_confirmation_navigation_contract_test.cjs` | `ceb27f9d3b89e7c483b01d2fe7fbcdc18a1f4a5c` | **Adaptat**: contracte WEB signat, verificació i control de preflight |

`original/`, `codi-drive/`, els escriptors de nova matrícula, `sif/`, `sif/config/pay-domain-deployment.json`, DDL de vinculació UC106, DDL de reemissió UC107, secret mestre, fiscalitat i fronts aparcats REGAL/AMICS **no es modifiquen**. L'alta general continua amb el mateix mutex acadèmic, i aquesta PR només corregeix el límit d'autorització del comprovant privat.

## Gates que continuen necessaris

**Migració UC-106 de vinculació verificada** `web/database/migrations/2026_10_17_uc106_verified_campus_binding.sql` i migració **UC-107 d'auditoria** `web/database/migrations/2026_10_16_uc107_confirmation_reissue_audit.sql`: preparades, no executades. Cap procés d'assignació de comptes real ni evidència personal; els registres verificats es generaran exclusivament mitjançant un procediment controlat d'identificació autoritzat, mai backfill automàtic per DNI o email.

**Proves de desenvolupament preparades i no executades ara** per decisió expressa: model PHP, prova estructural JS, 17 `UC107-FIN-01..17`, MySQL/concurrència amb locks, autentificació Moodle i personal real, cURL/TLS, cookies/browser, SMTP, Redsys, SIF/AEAT i E2E. La presència de l'implementació a Git no acredita desplegament, DDL, flags ni que existeixi cap vinculació real.

**Dependència separada:** les altes des de `Intranet::realitzarCanviCurs_modalCanviCurs` (UC-006) conserven la seva orquestració i no es poden promoure cegament sota el lock WEB sense revalidació de l'antic IDPAG, els canvis d'estat d'origen i el tractament econòmic. Igualment UC-017/018 REGAL i UC-088 AMICS resten expressament aparcats: no s'atribueix a UC107 la seva cobertura funcional.

## Postmerge verificat del 17/10/2026 — complement NO competidor

La **PR #1053 s'ha fusionat a main**, merge
`04f2d65dadc08b91f0449bb32157fe5e251b5dd2`:
la correcció d'identitat descrita en aquest dossier ja està
integrada en el codi canònic, però **NO desplegada**. Les expressions
anteriors «proposta», «candidata» i «fins a fusió» són l'històric del
desenvolupament i queden **SUPERADES PARCIALMENT PER #1053** únicament
quant a la integració de codi. Continuen DDL, alta acreditada dels
bindings i proves d'entorn pendents.

**Límit de transaccionalitat detectat postmerge:** el mètode
`Uc107ConfirmationRecovery::assertInnoDb` del HEAD #1053 comprova
`inscripcions` i `uc107_confirmation_reissue_audit`, però no
`uc106_campus_enrollment_binding`, malgrat que l'emissor PORTAL
confia en `SELECT ... FOR UPDATE` per bloquejar aquest vincle fins
al commit. El DDL canònic defineix InnoDB, però no s'ha executat ni
verificat físicament: si una instal·lació manual utilitza MyISAM, no
hi ha lock real del binding. El complement
`fix/uc107-binding-engine-preflight-post1053-20261017`, basat en
`main@04f2d65dadc08b91f0449bb32157fe5e251b5dd2`, afegeix
un preflight per **als tres engines només en canal PORTAL**;
Secretaria conserva els seus dos preflights i el dret de recuperació
sense Moodle. Una taula absent/no-InnoDB produeix 503 neutre sense
bearer. No es modifiquen l'ID Moodle, la clau HMAC, les consultes
UC106 ni cap altre punt d'escriptura.

**Prova preparada i expressament NO executada:** el fixture
`web/tests/fixtures/uc107_confirmation_recovery_mysqli_model.php`
modela `bindingEngine='MyISAM'` i la regressió
`web/tests/uc107_confirmation_recovery_no_db.php` exigeix denegació
per PORTAL, amb SECRETARIA preservada; el contracte JS afegeix
l'assercció estàtica del preflight. Les proves d'entorn i
`UC107-FIN-01..17` continuen ajornades. No s'ha fet DDL, flag,
FTP, desplegament o merge en aquest complement.

## Dependència frontal NO atribuïble al complement #1055

**Tall comprovat:** `main@04f2d65dadc08b91f0449bb32157fe5e251b5dd2`,
`intranet-alumne/pagaments-cursos.php` (blob
`99c3cca68a0cc47bb1303078a5710a1b5c7ddc0e`, línies 65–68).
Encara exigeix `(string)$course['USUARI'] === $principal['username']`
per mostrar el botó de recuperació. Aquesta visibilitat és anterior al
contracte verificat #1053 i amaga el botó d'un compte Moodle
alfanumèric legítim fins i tot si el POST i WEB autoritzarien V2.

La [PR #1054](https://github.com/orgmeriemprismacat-del/verifactu/pull/1054)
(UC-106, **OBERTA al tall de l'auditoria**) ja és propietària de
`intranet-alumne/pagaments-cursos.php` i de la regressió de pantalla.
**No editar aquest fitxer ni duplicar la seva implementació** en #1055.
La recuperació autogestionada continua **PARCIAL** mentre #1054 no
estigui integrada i validada, i mentre la DDL/identitat/hosting
continuïn NO-GO.
