# UC-044 — Reauditoria final de la candidata de codi · 24/10/2026

> **ESTAT:** implementació del manteniment **documental WEB** present als fitxers propis de #930. **CAP fusió a main, CAP desplegament i CAP GO d'entorn/funcional global.** Aquest document no converteix les proves versionades però no executades en PASS, ni aprova cap política fiscal nova. **SUPERADA PER aquesta reauditoria:** qualsevol fotografia anterior del head de main, dels estats #876/#946/#918/#992, del nombre de paths o de la suite PHP V2. Els dossiers 00–06 i les evidències queden com a històric.

## 1. SHAs i fonts de veritat

- Repositori: `orgmeriemprismacat-del/verifactu`.
- PR propietària [#930](https://github.com/orgmeriemprismacat-del/verifactu/pull/930), branca `audit/uc044-fact-rels-readonly-20261015`, head **abans d'aquesta actualització documental** `6c7a87bc9dcb249602f418ece93af8d72d4d649f`. Estat: **OPEN/DRAFT**, no integrada; base ancestral `ac7ca979e6e9019bf425f60054038c9f60a8b6d4`.
- Main fixat: `62755589d449ea8ba2ce49a43f37bf2987e4bd74` (24/10, 05:16 UTC). L'arbre recursiu de main no té **cap dels 37 paths propis** de #930; tots els 37 paths es troben a l'arbre de la candidata amb blob conegut; `original/`, `codi-drive/` i secrets no estan afectats.
- `AGENTS.md` de main, registre canònic de decisions i `PROTOCOL-DECISIONS-2026-10-11.md` consultats; regla DEC-GOV-2026-10-11-01. Contracte WEB grup↔UUID SIF `documentacio/05-bases-de-dades/CONTRACTE-WEB-FACT-RELS-GRUP-FACTURA-SIF-2026-10-11.md` blob `70acd2c83f01c71502e7bf79c6e4b9082e73fef8`. La migració inicial de WEB.fact_rels fou comunicada efectuada el 13/10; **això no acredita** el DDL de les dues taules de manteniment noves de #930, que no s'ha aplicat.
- Dependències canòniques `InvoiceReadRepository` (`f6760847ad4fbcb918afe56bae35c1cf2f7c91e1`), `WebSifInvoiceBridgePlanner` (`f2fbf7f8abc49144b42f2d922f33ee16c8b11666`) i `WebInvoiceRelationWriter` (`a4ab7ac4f00ad2caf1fa4a15f59306298d207fbf`) comprovades a main; no sobreescriure les versions noves de `InvoiceRepository` ni `InternalApiAuthenticator`.
- #838 **MERGED**. #946 (UC-047), #997 (worker), #918 i #992 (UC-053/082) **OPEN/DRAFT**; #876 **CLOSED, NOT MERGED**. Les interseccions de rutes modificades d'aquestes PR amb #930 són buides. No assimilar contingut en PR obertes a main.

## 2. Contracte i recorregut executables dins del lot

1. `intranet/facturacio-relacions.php` obre sessió, refresca rols i aplica ACL d'operador. JS protegeix el comandament pendent a sessionStorage sota scope de l'actor + PAY i denega una confirmació nova si l'emmagatzematge falla.
2. `intranet/ajax/sif/sifFactRelations.php` exigeix Same Origin i CSRF, envia actor/rol servidor a `SifInternalIncidentClient` (HMAC, path i host de PAY del mateix entorn).
3. `sif/public/api/fact-relations/manage.php` revalida identitat, flags, rols independents, credencials WEB i SIF. `FactRelationMaintenanceService` suporta `view`, `preview`, `confirm` i `history`; la política V2 només autoritza `MARK_REVIEW`, `VERIFY_LINK` i `REPAIR_GROUP` del vincle documental existent.
4. El store prepara una comanda SIF amb `UUID_RUN`, `UUID_ITEM`, hash material, motiu, autor i audit durable; revalida la factura i l'origen, blocs WEB i `ANY/ENTITAT` (amb control de grups reutilitzats) i executa `UPDATE` acotat `WEB.fact_rels.FACTURA_RELACIONADA/SYNC_STATE` + rebut immutable dins d'una transacció WEB.
5. La finalització SIF posterior és recuperable amb **la mateixa clau** davant commit/resposta ambigua: comprova identitat i contingut de `RESULT_JSON`/snapshots abans de reutilitzar el rebut; no inventa transacció distribuïda. Replay terminal és històric; la pantalla demana reconsulta per acreditar estat actual.
6. No s'editen `SIF.factura/factura_linia/fact_rels`, diners, cobrament, AEAT, cadena fiscal, documents ni drets individuals de PDF. Grup↔factura no acredita propietat individual. Cap SMTP no pertany a aquest mantenidor. Origen fiscal/històric real, vincle WEB absent o desquadrament econòmic continuen als UC propietaris.

## 3. Inventari i promoció

- **JA CONSOLIDAT A MAIN:** lectura SIF/directa i rectificada, writer/outbox WEB-SIF #838, planner, ACL i transport canònic, audit i guard de credencials. Conservar bytes de main.
- **EN BRANCA, PREPARAT PER A REVISIÓ DE CODI:** 37 fitxers de #930: servei/política/contracte/store PDO, API, inspector DEV read-only, pàgina/proxy/JS/ACL, dues migracions preparades, proves, evidències, workflow i dossiers. L'abast documental WEB està codificat; no s'han identificat altres fitxers propis necessaris encara per promocionar.
- **HISTÒRIC/SUBSTITUÏT:** codi-drive/intranet-actual i original/intranet/alumnes-factura; la pantalla canònica no restaura els mutadors legacy; fitxa/UML antics a documentacio-pendent-validacio, mai promocionar sense revisió.
- **ALTRES FRONTS:** #946, #997, #918/#992 no es modifiquen des d'UC-044. La correcció fiscal es deriva a UC-074 i l'històric a UC-011.

## 4. Defecte de dependència separat (sense writer competidor)

[Issue #1293 — WEB.fact_rels no verificar evidència SIF de grup NULL i conegut](https://github.com/orgmeriemprismacat-del/verifactu/issues/1293): el `WebSifInvoiceBridgePlanner` main no conserva l'evidència d'un grup NULL si la mateixa `SOURCE_ID` té també grup positiu; així, el writer automàtic #838 podria crear `VERIFIED` quan el diagnòstic UC-044 dona `MIXED_SIF_GROUP_EVIDENCE`. La política **manual** UC-044 ja rebutja l'origen NULL, de manera que **no es relaxa aquest guard** ni es canvia el planner des de #930. L'issue inclou reproducció, prova pendent i propietat coordinada writer/worker #997. **NO prova de MySQL real** ni autorització de canvis de dades.

## 5. Matriu d'evidència reproduïble

| Comprovació | Estat contrastat |
|---|---|
| Comparació estructural de 37 paths i blobs contra main `62755589` | **PASS 37/37**, 0 coincidències de ruta a main, 0 original/codi-drive. No és una prova de merge, runtime ni dependències dinàmiques. |
| Política `UC044-WEB-MAPPING-V2` amb 11 escenaris | **11 PASS PHP 8.4.24 natiu**, evidència de 21/10, amb blobs exactes d'aquell tall. |
| Frontera intranet/rols/CSRF/URL (ACL acadèmica simulada) | **12 PASS PHP 8.4.24 natiu**, evidència de 21/10. |
| UI JavaScript real amb dobles DOM/fetch/sessionStorage | **10 PASS V8**, no navegador real. |
| Manteniment PDO sintètic `sif/tests/run-uc044-maintenance-no-db.php` (43 casos) | **NO EXECUTAT complet en aquest lot**. No deduir-ne PASS dels 11/12/10. |
| Diagnòstic CLI, gates d'entrada, writer i lint de tot el HEAD | Logs anteriors amb cobertura parcial; **NO REEXECUTATS** al SHA final d'aquest lot. |
| GitHub Actions HEAD `6c7a87bc` | Workflow `39571608752`, job `119126910831`: **failure / 0 steps**, runner buit. No demostrar FAIL de PHP/Node, ni PASS de cap suite. |
| MySQL amb permisos de columna/DDL, índexs, triggers, dos clients, concurrència i commits amb caiguda; HTTP/CSRF/HMAC/rols, navegador real, DEV/PRE | **NO EXECUTAT** (proves d'entorn expressament diferides i subjectes a autorització). |
| FTP, PRE/PROD, migracions aplicades, flags activats, AEAT, Redsys, PDF i SMTP | **NO EXECUTAT**; expressament prohibit sense GO. |

### Notes sobre l'execució no disponible

El runner local d'aquesta sessió té PHP CLI, però no té un checkout autoritzat i accessible de GitHub: `git ls-remote` falla per resolució DNS i `curl --resolve` no connecta. Les consultes a GitHub i els canvis d'aquesta auditoria s'han fet amb el connector autenticat. És incorrecte marcar **PASS** de les 43 proves PDO si no s'han executat els seus fitxers exactes. L'execució de MySQL i les proves de hosting també romanen diferides.

## 6. Criteri de tancament

**Codi documental propi de #930:** IMPLEMENTAT EN BRANCA, amb API, UI, política, store, migracions preparades, controls i tests versionats; compatible estructuralment amb el main fixat, sense sobreescriptures. **UC GLOBAL:** NO ACABADA; les correccions d'origen fiscal/històric i la disponibilitat del writer tenen altres propietaris.

**NO-GO OPERATIU i DE MERGE FINS A AUTORITZACIÓ:** revalidar el darrer main abans de fusionar; executar 43 proves PDO i la resta de suites amb worktree complet; revisar issue #1293 al front propietari; verificar privilegis/triggers/índexs realment aplicables i repetir E2E amb sessions/locks. L'aprovació d'integració de codi, la de migracions i la d'activació són independents.

**Sense merge, desplegament, FTP, migracions, flags, secrets o dades reals en aquesta auditoria.**

## 7. Composició additiva del lot sobre main — verificada

**Candidata per a una revisió d'integració futura, no PR competidora ni merge:**
[`audit/uc044-main-candidate-20261024-62755589`](https://github.com/orgmeriemprismacat-del/verifactu/tree/audit/uc044-main-candidate-20261024-62755589), commit **`fd213fa5a8c3c636ce9a9d110716fe09a7fd18de`**.

- Pare únic: `main@62755589d449ea8ba2ce49a43f37bf2987e4bd74`, tree `afe6797798249234698bcf44f61077af77222dbc`.
- Font dels blobs: **#930@`589818e5eedadba082170ccf9008fb7086d460d5`** (incloent aquest dossier i README), **38 paths propis exactes**, cap absent, cap col·lisió a main i cap canvi a original/codi-drive.
- Tree candidat: `a0f449d2e4aebb60ddfcba66ca22a24c46cbd7d6`. Comparació publicada main→candidat: **1 commit ahead, 0 behind, 38 fitxers `added`, cap `modified`**. Això preserva les millores alienes del main fixat sense cherry-pick de serveis compartits.
- **No s'ha modificat el ref de main ni reescrit la branca propietària #930**, que continua DRAFT. Aquesta composició només prova integrabilitat estructural per a aquell SHA, no un PASS de compilació, connexió o merge autoritzat.
