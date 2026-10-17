# UC-117 — Traça immutable de l'emissió GIFT (UC-017)

**Tall de treball: 17/10/2026. Estat:** implementat **EN BRANCA #1092**, sense merge, desplegament, migració o canvi de flags. El cicle transversal UC-117 continua **PARCIAL / NO-GO** fins a les integracions/decisions pendents. Aquesta actuació no crea un gestor genèric de drets ni inventa una restitució.

## 1. Procedència i defecte corregit

- Base selectiva de #1092: `main@eedccad53b4b5a67bbdd7dc786590c71ec746fcd`; revalidat un main posterior `8d903b28153c158827b72cdb220baea7fa833452` abans dels canvis. `AGENTS.md`, protocol del 11/10 i fitxa funcional UC117 consultats.
- La via real `GiftEntitlementIssuerService::issue()` obria transacció, bloquejava `commercial_operation` i `commercial_entitlement`, comparava la compra original, i en el camí nou feia `INSERT` de dret + `appendEvent(ISSUE)`. Però si el dret existia, `assertExistingEntitlement()` no exigia l'event `ISSUE/SUCCESS` original abans de retornar `idempotency_reused=true`. Era una inconsistència possible del contracte de replay, **no una incidència comprovada al hosting**.
- Aquesta correcció complementa, sense substituir, els replays GIFT CLAIM/RESERVE/CONSUME/RELEASE i les proves de #943 portades selectivament a #1092.

## 2. Runtime nou i criteri exacte

**`CommercialEntitlementReplayEvidence::assertIssued()` (pur).** Exigeix que el dret actual sigui GIFT amb UUID i `CODE_HASH` SHA-256 coherent, origen i `IDEMPOTENCY_KEY` iguals a la compra original, i data d'emissió registrada. L'event original ha de ser `ISSUE / SUCCESS`, `FROM_STATUS=NULL`, `TO_STATUS=ACTIVE`, `UUID_OPERATION` d'origen, actor SYSTEM, `CAUSATION_ID` idèntic, `REASON_CODE=UC017_GIFT_PURCHASE` i `OCCURRED_AT=ISSUED_AT`. El `CHANGESET_JSON` ha de contenir `holder_state=UNCLAIMED` i el mateix `code_hash`. No exigeix que el dret continuï ACTIVE: el dret pot haver avançat legítimament a CONSUMED.

**`CommercialEntitlementRepository::assertIssuedGiftEvent()`.** Requereix transacció activa, llegeix amb `SELECT ... WHERE UUID_ENTITLEMENT=? AND ACTION='ISSUE' ORDER BY RECORDED_AT DESC LIMIT 2 FOR UPDATE` i denega si hi ha zero o més d'un event. Invoca el comprovador pur sobre l'única fila. Cap escriptura ni reconstrucció històrica.

**`GiftEntitlementIssuerService::issue()`.** A la branca de dret existent, primer revalida les dades de compra i després invoca `assertIssuedGiftEvent()` **abans del commit**. Si la traça falta o és contradictòria, la transacció es reverteix i no es comunica un èxit de reutilització. El camí d'emissió nou no ha canviat.

**Diagnòstic read-only:** `CommercialEntitlementLifecycleAudit` amplia el pla a **12 SELECT**: `gift_missing_matching_issue_event` i `gift_duplicate_issue_events`. Són només recomptes estructurals sense codis, imports, documents o UUID visibles; mai generen events retroactius ni apliquen migracions.

## 3. Proves i estat verificable

- **PHP 8.4.24 local:** la implementació exacta de `assertIssued()` (FNV-1a32 `1893202174` igual al bloc font de GitHub) ha passat **25/25** casos purs. `sif/tests/run-uc117-gift-issue-pure-no-db.php` és la prova publicada amb blob Git exactament verificat; l'execució local usa un alias de la classe reduïda amb aquest mètode literal i una `SifException` compatible, no el checkout natiu complet.
- **PHP 8.4.24 local:** el mètode exacte `assertIssuedGiftEvent()` (FNV-1a32 `1756597971`, idèntic al text de GitHub) passa **19 comprovacions** amb PDO doble sintètic i comprovador pur, incloent event absent/duplicat, dades discordants, causa, data i transacció requerida. Les dues classes PHP i la prova pura passen `php -l` localment.
- **4/4 PASS** contractes estructurals en JavaScript executats sobre el codi GitHub de repositori, validador i emissor; han quedat incorporats al test CJS versionat.
- **12 consultes SQL SELECT** i els nous dos camps de diagnòstic contrastats amb la versió de GitHub (revisió estructural), però **MySQL no executat**.
- Publicat `sif/tests/run-uc117-gift-issue-replay-no-db.php` amb repo real i PDO simulat; **la seva execució íntegra al checkout complet continua NO EXECUTADA**. El workflow offline incorpora els dos tests, però un job sense passos verificables no acredita PASS ni FAIL funcional.
- **NO EXECUTAT:** MySQL/InnoDB real, bloqueig de dues sessions, emissió REDSYS, navegador/HTTP, correu SMTP, PDF/QR, AEAT, PRE/PROD ni backfill sobre dades històriques.

## 4. Contractes i dependències pendents

- **#1052** continua propietari de UNIQUE/MEETING i **#978** de temporal/ACUM i snapshot fiscal. No s'han tocat els seus escriptors WEB ni el manifest de desplegament de base, i l'overlay PAY additiu de #1092 s'ha de conciliar amb el manifest final abans d'integrar.
- La fitxa `documentacio-pendent-validacio/06-fitxes-funcionals/uc-117.md` manté pendent l'aprovació específica per cancel·lació, restitució i transferència; no es pot deduir que un `USED=1` de llegat sigui consum irreversible, ni restaurar-lo automàticament després d'un KO bancari.
- La decisió confirmada d'UC106 conserva l'alta impagada persistent: no caduca automàticament la matrícula ni allibera el dret sense una transició de negoci autoritzada.
- **Estat:** IMPLEMENTAT EN BRANCA / PROVAT PHP ACOTAT / FULL CHECKOUT I ENTORN PENDENTS / NO FUSIONAT / NO DESPLEGAT. El cas UC117 global no està tancat.

[Evidència exacta de SHA, tests i límits](../../05-proves-i-evidencies/UC-117/2026-10-17-original-gift-issue-evidence.json).
