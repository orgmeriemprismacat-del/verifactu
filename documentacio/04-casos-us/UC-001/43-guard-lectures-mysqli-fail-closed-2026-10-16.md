# UC-001/007 · Validació de resultat MySQLi en les relacions llegades

> **AMPLIACIÓ ACORDADA · 18/10/2026 — [DEC-UC001-FACTREL-COMPARTIDA-2026-10-18-02](../../../00-control/01-governanca/DEC-UC001-FACTREL-COMPARTIDA-2026-10-18-02.md):** tant `factures.factura_relacionada` com `inscripcions.FACTURA_RELACIONADA` comparteixen **el mateix contracte**. `NULL`, `''` i `0` són absència legítima de factura relacionada i de pagament al registre legacy; `abc`, `-7`, desbordaments i altres valors invàlids són **error 503**. **SUPERADES PER la nova decisió** les notes històriques que deixaven la columna de factures o el tractament de malformats pendents; el diagnòstic de dades i les proves d'entorn continuen ajornats. La primera consulta SIF per origen es manté obligatòria.


> **Actualització funcional aprovada 18/10/2026 — [DEC-UC001-INSC-FACTREL-2026-10-18-01](../../../00-control/01-governanca/DEC-UC001-INSC-FACTREL-2026-10-18-01.md):** SQL `NULL`, `0` (numèric/textual) o `''` a `inscripcions.FACTURA_RELACIONADA` indiquen **absència legítima de factura relacionada i de pagament al legacy**; NO són errors i NO han de provocar 503. **SUPERADA PER aquesta decisió, només en aquest subcas**, qualsevol afirmació posterior d'aquest dossier que el significat de `NULL`/0/buit a la columna d'inscripcions fos pendent. Les dades realment malformades i `factures.factura_relacionada` continuen sota #444. La primera comprovació SIF per INSCRIPCIO no s'omet.


**Data:** 2026-10-16 · **base canònica revisada:** `main@d86dbe48e24dc3156296b071f99cc0354ad4f418`. **Estat:** correcció executable en branca separada, sense merge, flags ni desplegament. Aquesta nota no revalida els PASS de dossiers anteriors ni el desplegament real.

## Perímetre i regla aplicada

`SifLegacyInvoiceMutationGuard::legacyRelation()` és un lector de cobertura fiscal compartit amb UC-007. Després de la primera cerca SIF per origen, consulta amb `SELECT ... WHERE ID = ? LIMIT 1` `WEB.factures.factura_relacionada` o `WEB.inscripcions.FACTURA_RELACIONADA`; una relació positiva comporta una **segona cerca SIF**, que pot bloquejar el writer llegat amb 409. **Una fallada de lectura no és una absència de relació**: la seguretat de la frontera exigeix error 503 abans d'autoritzar la mutació antiga.

Al `main` revisat, `bind_param`, `execute`, `store_result` i `bind_result` no comprovaven el valor `false` de MySQLi. Quan el driver retorna `false` sense excepció i `num_rows` és zero (o no s'ha omplert el binding), el guard pot retornar `null`, ometre la segona consulta SIF i autoritzar una mutació. Això és reproduïble lògicament a partir del codi i s'ha afegit una fixture de retorns falsos; **no s'ha explotat cap base real ni fet cap emissió**.

El canvi requereix `=== true` en les quatre operacions, valida `num_rows` en el rang 0..1, conserva `fetch() === true` (#443/#575) i tanca l'statement en `finally` per èxit o fallada. El resultat sense files vàlid continua sent `null`. Els errors de consulta es mantenen com a **503**, la cobertura SIF provada com a **409** i la relació positiva vàlida conserva la segona cerca. No afecta `InvoiceService`, el ledger, el PDF, les rectificatives, la cua AEAT ni la política dels canals comercials.

**DECISIÓ NO PRESA · #444:** `NULL`, cadena buida, zero, valors malformats i desbordaments conserven provisionalment la semàntica anterior, malgrat el risc documentat per valors no positius presents. Cal perfil agregat de lectura DEV/TEST de les dues columnes, tipus físic, mostres sintetitzades i aprovació del criteri d'absència legítima abans de canviar aquesta regla. No es dóna per resolta la issue #444.

## Recorregut, consumidors, fonts i procedència

| Element | Estat i tractament |
|---|---|
| `intranet/SifLegacyInvoiceMutationGuard.php` | **ADAPTAT** des del blob canònic `68c64f84143596c4e4514c678c11c3b5a84c9ec5`; comprovacions bool i `finally`. No substituir-lo per la versió `codi-drive`. |
| `intranet/tests/test-uc007-legacy-relation-mysqli.php` | **ADAPTAT** des de `36b29c3519c5c588f38d514fc679666c16f45c59`; fake MySQLi coherent amb retorn bool, dues taules, error 503, tancament i cerca única. |
| `intranet/tests/run-uc007-legacy-relation-mysqli.sh` | **JA CONSOLIDAT**; runner existent reutilitzat sense canviar-lo. |
| `intranet/ConnexioWeb.php` i `InvoiceReadDatabaseConnection.php` | **JA CONSOLIDATS/ADAPTATS**: lector amb entorns DEV/TEST delimitats, sense escriptura; no es modifica. |
| `codi-drive/intranet-actual/SifLegacyInvoiceMutationGuard.php` | **SUBSTITUÏT com a font executable**: té guard menys estricte, no importar el bypass per flag; només procedència. |
| `original/intranet/SifLegacyInvoiceMutationGuard.php` | **ABSENT A LA RUTA**: no hi ha cap equivalent a restaurar; `original/intranet/Intranet.php` es conserva. |
| `sif/public/api/factures/issue.php`, `InvoiceService`, `InvoiceRepository` | **JA CONSOLIDATS al nucli** pel que fa a aquesta correcció; sense promocions noves. La política d'entrada rectificativa és propietat de #879/#939. |
| Consulta, documents i pantalla | **PENDENTS DE PROMOCIÓ/RECONCILIACIÓ** des de #876/#936/#939/#999, no integrats pel fet d'existir en PR. |
| `original/`, `codi-drive/`, `sif/` | **SENSE MODIFICACIONS**; cap writer antic, secret ni configuració real introduïts. |

**Dependències:** DEC-GOV-2026-10-11-01 (registre i protocol), DEC-FRAC-2026-10-11-01..06 per cobertura i diners, UC-001 emissió/reutilització, UC-007 consulta, UC-005/074 rectificació, UC-008/080 cua/document, i les PR #575 (integrada), #879, #876, #936, #939, #999 (obertes). Les decisions fiscals noves no es decideixen en aquest lot.

## Comprovacions i portes

- **Revisió estàtica:** diffs de `main` contra `codi-drive` i `original`; verificació de la seqüència origen → lectura relació → cerca SIF; constatat que el codi principal no rebutjava explícitament `false`. Canvi tècnic acotat.
- **Prova de regressió afegida:** vuit `false` per `bind_param/execute/store_result/bind_result` als dos orígens, recompte de `closeStmt`, dues anomalies de `num_rows`, i dos camins públics sense segona cerca SIF després del falliment. Les proves ja existents de 409, 503, absència i `fetch(false)` es conserven.
- **Runner disponible:** `bash intranet/tests/run-uc007-legacy-relation-mysqli.sh` (lint i test no-DB); també `bash intranet/tests/run-uc001-boundary.sh`. **Execució del runner canònic amb checkout del nou HEAD: NO EXECUTADA**: la connexió de GitHub dóna accés als fitxers i commits, però no a un checkout local complet. Cal executar-lo abans de fusionar.
- **Prova PHP aïllada sobre el comportament del mètode (NO el runner del repositori):** PHP 8.4.24, `php -l` PASS i **19 comprovacions PASS / 0 FAIL**, reproduint primer la fallada `false -> null` de la lògica anterior. És un harness scratch de reproducció, no executa els bytes complets de la classe publicada, cap BD ni HTTP, i no certifica la suite.
- **CI consultada del commit inicial `266d8b4f3818dcb1830c2996e6f242e9728a8b1a`:** runs `38914317993`, `38914317701` i `38914317938`, tots en `failure` amb jobs `steps=null`. **FAIL d'orquestració/estat CI sense passes observables**; no es pot atribuir a proves PHP ni afirmar PASS remot.
- **MySQL8 real, dues connexions, HTTP amb sessió/rol, revisió de dades #444, DEV/TEST, PRE/PROD, PDF/QR, SMTP, AEAT i E2E:** **NO EXECUTATS**. Tests ajornats formalment en altres UC no es reprenen per inferència.
- **Configuració:** flags `SIF_BLOCK_LEGACY_INVOICE_MUTATIONS` i `SIF_UC007_QUERY_ENABLED` ja existents; cap activació. Connexions i credencials independents segons entorn. Per aplicar aquest lot caldrà contrastar permisos de consulta, dades i consumidors abans del cutover.

**No-GO:** fins a integrar i provar aquest delta, reconciliar els fronts oberts sense solapament i acreditar les verificacions d'entorn. UC-001 continua oberta; documentar aquesta correcció no la tanca.


---

## Continuació 17/10/2026 — IDs sense saturació, proves locals i rebase

**SUPERADA PER aquest annex només la fotografia antiga de HEAD, retard i estat de proves locals.** El dossier i els commits del 16/10 es preserven com a antecedents: `266d8b4f3818dcb1830c2996e6f242e9728a8b1a` i `a89318018ce030fe5006986e638381da0d98ddd7`. Nova base `main@907d07c1ca3dad0d71f5679bde8fe27ccdd70424`, reconstruïda amb **un pare, sense merge**; els altres fronts queden intactes.

**Defecte reproduït:** les entrades `assertLegacyMutationAllowed`, `assertLegacyEnrollmentAllowed` i `assertLegacyRelationAllowed` acceptaven strings decimals superiors a `PHP_INT_MAX` i els convertien silenciosament al màxim enter. Prova local contra el blob antic de la branca `8e63e8ff620067a181d14e91499559902f8230a0`: **43 PASS / 6 FAIL** esperats, dos desbordaments per tres mètodes. No són factures ni consultes de dades reals.

**Canvi de codi:** `positiveLegacyId` accepta únicament string/int, dígits, positiu i rang complet validat abans del cast. Admet zeros inicials (00012 → 12), rebutja booleans, arrays, floats i desbordaments (422) abans de SIF/MySQL. El guard conserva els 503 de lectures MySQLi fallides, 409 de cobertura comprovada i els valors almacenats sota la política pendent de l'[issue #444](https://github.com/orgmeriemprismacat-del/verifactu/issues/444). **No** canvia el criteri funcional del valor històric 0/NULL/buit/malformat.

**Evidència PHP 8.4.24 executada localment:**
- `intranet/SifLegacyInvoiceMutationGuard.php` complet amb blob Git `1c9d2f008928fd939f38f0cd8c1369e6f6b9e7db` (comparat byte a byte), amb actor original `74f5970bf8bb12ff68cf00cce93b71d19b10f4b7` i fixtures sense BD: **49 PASS / 0 FAIL**; `php -l` PASS.
- Nou `intranet/tests/test-uc001-legacy-id-range.php`, blob exacte `19118c293bfc43a2cce2522618de80c932aac2e6`, executat amb la classe completa: **60 PASS / 0 FAIL**; `php -l` PASS. Inclou 8 valors invàlids per cadascun dels 3 mètodes (422 i cap cerca SIF) i límit màxim/zeros (409 i valor normalitzat).
- `intranet/tests/run-uc007-legacy-relation-mysqli.sh` actualitzat per cridar el test nou. **El runner complet de checkout i el CI del nou HEAD no estan executats**; no sumar aquestes proves amb evidències d'entorn.

Font d'evidència: `documentacio/05-proves-i-evidencies/uc001-2026-10-17/legacy-guard-checks.json`. Segueixen **NO EXECUTATS** MySQL8 real/concurrència, HTTP/sessió, PDF, AEAT, SMTP, Redsys, E2E i hosting. Cap merge, migració, flag, original ni codi-drive alterat. Pendent d'integració dels fronts #879/#936/#876/#939/#999 i decisió de dades #444.
