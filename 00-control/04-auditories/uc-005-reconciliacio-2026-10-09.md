# Auditoria UC-005 · tall 2026-10-09

> **Revisió posterior del 09/10/2026 — rectificatives òrfenes:** [#389](https://github.com/orgmeriemprismacat-del/verifactu/pull/389) **fusionada** a `main` (`a4a2492fcf00f3126b57cf5bb10e2a6f8dd6f2e5`): `RectificationSourceAeatSendGuard` impedeix el bypass si falta `factura_rectificacio` per a R1–R5, factura absent o tipus desconegut; factures F1–F3 no vinculades mantenen la via ordinària. Codi de la classe byte-idèntic a GitHub verificat en PHP 8.4.24: **13/13 comprovacions locals de la branca òrfena PASS**, `php -l` PASS; la classe FakePDO versionada té **19 tests definits** però no executats com a suite completa. [#381](https://github.com/orgmeriemprismacat-del/verifactu/pull/381) **DRAFT/NO-MERGE**: worker UC-009/UC-005 actualitzat sobre main amb prova MySQL definida per R1 òrfena → REVIEW, incidència i zero HTTP; aquesta prova no executada. [#366](https://github.com/orgmeriemprismacat-del/verifactu/pull/366) **DRAFT/NO-MERGE**: productor UC-074 amb constructor estricte (policy+entorn obligatoris) i **14 proves FakePDO definides**; només les 12 anteriors s'havien executat amb shim ASCII. **MySQL 8, CI, E2E, concurrència, regressió UC-009, AEAT TEST/PRE i desplegament encara NO-GO.**


> **Estat consolidat 09/10/2026 (revisió més recent):** PR [#357](https://github.com/orgmeriemprismacat-del/verifactu/pull/357) **fusionada**: política i guard d'origen AEAT, sense connectar al worker; [#378](https://github.com/orgmeriemprismacat-del/verifactu/pull/378) **fusionada** (`16b939ae686c1cfbcce3b229d5804c3828bc9a19`): **13/13 proves FakePDO del guard PASS** en PHP 8.4.24 amb codi SHA idèntic. PR [#366](https://github.com/orgmeriemprismacat-del/verifactu/pull/366) **DRAFT NO-MERGE**: productor UC-074 i revalidació UC-005, reconciliada amb main, **12/12 proves FakePDO del resolver PASS** amb shim mbstring ASCII extern; [#381](https://github.com/orgmeriemprismacat-del/verifactu/pull/381) **DRAFT NO-MERGE**: connexió del worker AEAT amb REVIEW, substitueix #362 tancada. La #348 també és tancada/suplantada. **MySQL 8, transaccions/concurrència, HTTP signat, CI real, regressió UC-009, AEAT TEST/PRE i desplegament no verificats: PRODUCCIÓ NO-GO.**


> **Arxiu del tall anterior (09/10/2026; no és l'estat actual de les PR):** [PR #334](https://github.com/orgmeriemprismacat-del/verifactu/pull/334) fusionada a `main` (`c87108f8420071bd2427594c2cd5c130f2c3378e`): `InternalFiscalCorrectionScopeResolver` separat del rol UC-005, 7/7 proves ASCII locals amb shim temporal de mbstring (no substitueix CI). [PR #348](https://github.com/orgmeriemprismacat-del/verifactu/pull/348) és **DRAFT NO MERGE**: productor UC-074, endpoint HMAC desactivat, binding estricte de font/política/entorn al resolver i guard transaccional `FOR UPDATE` abans del commit. 18 + 17 verificacions **estàtiques** en diferents talls, **cap** test PHP/MySQL/HTTP/E2E real del productor; CI continua sense evidència d'execució (`failure`, `steps=[]`). #218 encara oberta com a procedència, **no fusionar en bloc**. Producció NO-GO.


> **Actualització posterior al tall original (09/10/2026):** la PR [#329](https://github.com/orgmeriemprismacat-del/verifactu/pull/329) s'ha fusionat a `main` (merge `10c2e42ec0089e4acffe1a8b24fa1a18a5ccbd09`). Els guards purs `FiscalRectificationTypeCompatibility`, `FiscalCorrectionSourceGuard` i `FiscalCorrectionSourceFingerprint` i els seus tests ja existeixen a `sif/`. **No estan cablejats** al classificador UC-074, al resolver transaccional ni al worker AEAT. Runner unitari amb fitxers byte-idèntics: **19/19 PASS local** (PHP 8.4.24); CI GitHub **NO VERIFICADA** (`failure`, `steps=[]`), MySQL/E2E/PRE i producció NO VERIFICATS. El contingut històric de sota descriu el tall anterior de `main`, no un estat de producció posterior. Evidència: [lot fiscal 1](../../documentacio/04-casos-us/UC-005/04-lot-guards-fiscals-2026-10-09.md).


**Branca exclusiva:** `audit/uc-005-reconciliacio-2026-10-09` (base `main@21aca531d32c93044fe031e9efe6ccf58bcc6b9e`).  
**Documentació verificable:** `documentacio/04-casos-us/UC-005/`.

## Fonts contrastades
- Codi immutable de `original/intranet/ajax/alumnes/anularFactura_Factures.php` (GET legacy) i `original/intranet/js/alumnes-factura.js`.
- Còpia de contrast `codi-drive/intranet-actual` (pantalla, panell i proxy rectificatiu).
- Codi de `sif/src/Service`, `sif/src/Repository`, endpoint SIF i runner `sif/tests/run-uc005-tests.php` de main.
- PR #131, #189, #191 ja fusionades; PR #218 oberta i conflictuada, amb canvis UC-074, guard AEAT i documents que no s'han integrat.
- Infraestructura CI: el head `e6d16eb4383e01e738e0bd1897eab4c500f4e022` de #218 registra workflow UC-005 amb conclusion=failure; steps=[] i log inaccesible (404). Causa exacta NO VERIFICADA.

## Evidència d'aquest tall
- **13/13 comprovacions estàtiques** de text/SHA sobre les fonts GitHub enumerades a `documentacio/04-casos-us/UC-005/03-reconciliacio-pr218-i-proves.md`.
- **0** proves PHP, MySQL, HTTP o E2E executades per aquest lot.
- El codi de `main` no s'ha alterat, `original/` i `codi-drive/` no s'han modificat, no hi ha alteració de flags ni desplegament.
- **Producció:** NO VERIFICADA. **Acceptació final:** NO-GO.

## Decisions de control de concurrència entre UC
1. Preservar tota la implementació SIF existent sense duplicar-la.
2. Reutilitzar `intranet/SifInternalApiClient.php` SHA `56ce9a61d20d6f667bad7fd7fc286db792379cc4` (idèntic al `codi-drive/` examinat); no fer un segon client.
3. No portar `alumnes-factura.js` sencer de `codi-drive`, perquè comparteix consumidors UC-001/007.
4. No integrar la PR #218 globalment: migra fitxers de còpies històriques i de documentació a ubicacions ja reconvertides, i no té CI verda en l'últim head.
5. Extreure per lots separats UC-074 productor i source fingerprint, control d'enviament AEAT, worker documents, adaptador UI.
6. Revisar el `main` vigent i els caps de PR actives just abans de cada patch i merge.

## Bloquejos reals
- CI fallida sense diagnòstic recuperable; no confondre error infraestructura amb regressió de codi.
- `main` **sí incorpora els guards purs** de font fiscal i l'allowlist de rols de UC-074; **no** incorpora el productor ni la validació completa de policy/entorn i `source_fingerprint` cablejada als endpoints (proposta DRAFT #348).
- SENSE evidència d'execució de la suite UC-005 sobre la versió exacta que es pretengui entregar.
- SENSE prova MySQL real de concurrència/rollback ni HTTP intranet completa.
- SENSE AEAT TEST/PRE ACCEPTED i PDF/XML/QR READY amb storage SHA, certificat i traça.
- SENSE constància de desplegament.
- SENSE regla fiscal acreditada per perfils complexos, total zero o rectificar una R.

**Seguiment:** consultar el dossier canònic actualitzat de `documentacio/04-casos-us/UC-005/` per fitxa detallada, UML i traçabilitat; aquest document és el resum global, no una segona fitxa.
