# UC-053 — Resum WEB versionat i dependència UC-047 (18/10/2026)

**IMPLEMENTAT EN BRANCA #918. PARCIAL / NO-GO global.** No integrat a main, ni provat amb BD/entorn real, ni desplegat. Sense DDL, FTP, flags, secrets ni comunicacions.

## Regla i procedència

Llegits AGENTS.md, registre canònic, protocol DEC-GOV-2026-10-11-01, dossier UC-053 00–03, fitxa/UML històrics i PR propietàries. **DEC-UC047-STATE-2026-10-16-01**, acordada i documentada a #946 però encara no integrada a main, estableix que l'estat WEB vigent és una projecció estructurada i versionada; OBSERVACIONS és historial, no estat actual ni font fiscal. SIF continua sent l'autoritat econòmica/fiscal. No hi ha decisió nova ni restauració de writers legacy.

Base d'aquest front #918: 3cc5db9a261bd50de21d6a2da4a9cc72f4d12900. Main consultat: 72f26c10384dd79ba25aebb4b1a819aaa8b26ae0. Dependències contrastades: #946 d83f84739754ddd519076e50da8f9a045b42f675, #992 10faabfb7f7b1ceba3eec88c7a118fe99959545e i #1027 c8828426ed1c123d7c1148c03fa3929b62987431. Les PR continuen sent branques, no codi integrat.

**SUPERADA PER aquest canvi només en el mode detallat amb esquema UC-047 complet:** interpretar OBSERVACIONS com la font de la versió vigent, o exigir una sola nota per UUID per declarar coherència. El contracte històric LEGACY_NOTES i les fixtures FULL/RELATIONS_ONLY es conserven. No esborrem ni reescrivim les notes antigues.

## Recorregut implementat

1. La CLI privada d'UC-053 manté autorització servidor, parelles físiques DEV/PRE i límits. PdoLegacyDivergenceSource exigeix les taules base InnoDB i detecta conjuntament els quatre components UC-047: SIF.sif_legacy_summary_revision, SIF.sif_legacy_summary_projection, WEB.sif_legacy_summary_state i WEB.sif_legacy_summary_history. Cap present = contracte antic; instal·lació parcial o motor no transaccional = conflicte fail-closed.
2. Dues connexions diferents fan lectures READ ONLY / REPEATABLE READ, sense prometre un instant distribuït. WEB ofereix estat vigent i última revisió d'historial per factura/inscripció, amb GROUP BY MAX(VERSION_NO) + JOIN. SIF aporta cursor de revisió i checkpoints de la factura. Consultes limitades a 5.000 resultats i scope explícit.
3. Un resum versionat no necessita llegir OBSERVACIONS. La consulta recupera NULL AS OBSERVACIONS i no porta notes lliures/personal al snapshot. El mode antic continua protegint grandària i descartant text lliure després d'extreure marcadors.
4. LegacyVersionedSummaryEvidence contrasta UUID_FACTURA/SOURCE_TYPE/SOURCE_ID, revisió WEB/historial/SIF, hash SHA-256 de [NUM_VISIBLE,ESTAT_COBRAMENT], PROJECTION_KEY i checkpoint SIF VERIFIED. Hash incorrecte, versió obsoleta, història absent, journal RETRY o fila perduda => codi de revisió, mai RESOLVED.
5. **Protecció de pèrdua total WEB:** el lector consulta el journal SIF també si no hi ha files WEB, no només les claus de les files actuals. Un checkpoint VERIFIED/SUPERSEDED anterior amb estat/història WEB ara absents és STATE_LOST i no es pot confondre amb una primera projecció.
6. SifLegacyReconciliationService només delega RECOVER_SUMMARY al servei propietari #946 si la diferència única és SUMMARY_MARKER_MISSING històrica o SUMMARY_VERSIONED_MISSING nova sense història ni checkpoint verificat anterior. Les dues lectures posteriors i els events REQUESTED/terminal segueixen sent obligatoris. No es crea factura, càrrec, devolució, PDF, correu ni registre AEAT.

## Inventari de fitxers

| Àmbit | Classificació |
| --- | --- |
| sif/src/Service/LegacyVersionedSummaryEvidence.php | NOU, comprovador pur de resum UC-047 |
| sif/src/Service/PdoLegacyDivergenceSource.php | ADAPTAT: esquema/captura, projecció, journal, privacitat i límits |
| sif/src/Service/LegacyDivergenceSnapshotInspector.php | ADAPTAT: mode UC047_VERSIONED_V1 i notes històriques preservades |
| sif/src/Service/SifLegacyReconciliationService.php | ADAPTAT: recuperació acotada |
| sif/src/Service/LegacyDivergenceSummaryRecovery.php | ADAPTAT: delegació sense writer alternatiu |
| sif/tests/run-uc053-versioned-summary-no-db.php | NOU: proves de revisió/corrupció/història |
| sif/tests/run-uc053-versioned-source-no-db.php | NOU: contractes SQL i PDO simulats |
| sif/tests/run-uc053-pdo-boundaries-no-db.php | ADAPTAT: metadades reals del subconjunt de taules |
| #946 — UC-047, SQL i consumidor WEB | PENDENT PROMOCIÓ, altre front; no copiat |
| #992 / #1027 — lots i gate d'evidència | PENDENT PROMOCIÓ, altres fronts; no duplicat |
| original/ i codi-drive/ | REFERÈNCIA HISTÒRICA intacta |

## Proves i resultats

- **PASS executat localment:** PHP 8.4.24, sintaxi del verificador pur i 16 proves sintètiques / 0 FAIL de la seva classificació (present, absent, estat perdut amb journal, versió antiga/futura, historial corrupte, SIF cursor, hash, checkpoint pendent i estranger). El fitxer executat coincideix exactament amb el blob remot bf8b24405ed1d4cf16e9fc09f099b3ab8faf19b9. Aquest test no acredita que s'ha executat el runner integrat d'inspector.
- **REVISIÓ ESTÀTICA:** contracte de camps i hash #946, comprovacions de fail-closed i SQL de només lectura. Les noves regressions del lector i del servei són versionades.
- **NO EXECUTAT:** runners PHP de la font real i inspector integrats sobre aquests nous blobs, MySQL/InnoDB/dues fonts reals, concurrència/GET_LOCK, HTTP, CLI nominal, PRE/PROD, dades reals, suite global/CI funcional, Redsys, AEAT/PDF, SMTP i E2E. GitHub Actions ja ha mostrat failures abans de steps (BlobNotFound) en aquest repositori: no atribuir-les a PHP sense logs.

## Dependències abans de GO

- Integració/validació amb #946 i les seves taules/journal. No executar migracions sense autorització expressa.
- #992/#1027 exigeixen autenticació i vinculació durable dels resultats econòmics: scope/hash/cursor, UUID_OPERATION, UUID_PAYMENT, actualitat temporal i run. El gate actual declara proof_source_authenticated=false; no tancar el sentinel econòmic ni l'incident global.
- La release de PAY necessita incloure els PHP nous UC-053 i UC-047 al manifest. El fitxer sif/config/pay-domain-deployment.json a main no els declara i el front propietari del manifest és #976: no crear canvi competidor; comunicar el deute i provar el packaging quan es reconcilï.
- Rectificatives, múltiples factures, canvis/baixes, devolucions i famílies transformades encara requereixen una comparació autoritativa i revisió supervisada.

**DOCUMENTAT: sí. IMPLEMENTAT: en branca #918. PROVAT: parcial pur. VERIFICAT E2E/ENTORN: no. INTEGRAT MAIN: no. DESPLEGAT: no. UC-053 segueix PARCIAL / NO-GO.**


## Addenda 20/10/2026 — UC053-UC047-JOURNAL-SCHEMA-01: preflight d'esquema complet

**Correcció additiva a la mateixa PR propietària #918; NO integrada a `main`, NO desplegada.** El lector versionat previ comprovava només `sif_legacy_summary_revision` i `sif_legacy_summary_projection` al SIF, més `sif_legacy_summary_state` i `sif_legacy_summary_history` a WEB. Tanmateix la migració UC-047 `2026_10_16_000047_add_legacy_summary_projection_journal.sql` també crea `sif_legacy_summary_projection_item` i `sif_legacy_summary_projection_event`, necessàries per al journal detallat de recuperació. L'existència només de les altres dues taules del SIF no acredita que el journal i les seves postcondicions siguin utilitzables.

**SUPERADA PER aquesta addenda** exclusivament l'afirmació anterior que quatre taules (dues SIF, dues WEB) basten per certificar el *preflight* de l'esquema versionat. Ara el lector exigeix **sis taules InnoDB**, quatre SIF i dues WEB; si falta qualsevol component de l'esquema versionat, falla tancat abans d'obrir les transaccions de lectura. L'estat complet continua sense certificar les migracions aplicades, els permisos reals, la integritat dels registres, ni l'atomicitat entre servidors. Cap `ALTER`, cap backfill, cap canvi del writer UC-047 i cap modificació de les taules en aquest lot.

- **Runtime:** `sif/src/Service/PdoLegacyDivergenceSource.php::versionedSummaryAvailable()`, canvi limitat a la comprovació del catàleg i els seus placeholders preparats.
- **Regressió preparada:** `sif/tests/run-uc053-versioned-source-no-db.php`, dues fixtures negatives addicionals per l'absència separada de `sif_legacy_summary_projection_item` i `sif_legacy_summary_projection_event`, i comprovació que no s'obren transaccions en aquest error. Les comprovacions positives anteriors continuen amb l'inventari de sis taules.
- **Proves d'aquest increment:** revisió estàtica del contracte i dels deltes; **execució de PHP, MySQL real, CI, permisos i entorns NO EXECUTADA en aquesta revisió**. Les xifres de PASS recollides als dossiers anteriors són evidència històrica, no resultats de la present addenda.
- **Dependències:** #946 continua propietària de les migracions i del journal, #992 del lot i #1021 dels seus tests; cap competidor. La decisió DEC-UC047-STATE-2026-10-16-01 segueix al seu front fins a integració. Estat general UC-053: PARCIAL / NO-GO.

## Addenda 20/10/2026 — UC053-UC047-ITEM-PROOF-01: comprovant per matrícula

El preflight de sis taules i la prova de `sif_legacy_summary_projection.STATUS=VERIFIED` encara no certificaven que la **matrícula concreta** del `UUID_ITEM` estigués confirmada en el journal. Una capçalera d'una projecció d'altres fonts podia aparèixer coherent amb un registre WEB del mateix `PROJECTION_KEY` sense contrastar la fila SIF `sif_legacy_summary_projection_item`.

**Correcció selectiva a #918, sense tocar la #946:** el lector `PdoLegacyDivergenceSource` captura en SELECT acotat `PROJECTION_KEY`, `SOURCE_TYPE`, `SOURCE_ID`, `RESULT` i `LAST_ERROR_CODE` de `sif_legacy_summary_projection_item`, amb JOIN al journal de la factura i només les inscripcions incloses en l'abast. `LegacyVersionedSummaryEvidence` exigeix **exactament un** checkpoint de la mateixa matrícula i projecció, `RESULT=UPDATED|ALREADY_SYNCED` i sense error. Falta de fila `SUMMARY_VERSIONED_PROJECTION_ITEM_MISSING`; fila no confirmada `SUMMARY_VERSIONED_PROJECTION_ITEM_NOT_VERIFIED`; duplicat `SUMMARY_VERSIONED_AMBIGUOUS`. Cap d'aquests codis autoritza `RECOVER_SUMMARY` o `RESOLVED`. L'absència de WEB amb journal verificat continua bloquejada, sense reescriure OBSERVACIONS.

**SUPERADA PER aquesta comprovació** l'afirmació que el checkpoint de capçalera SIF, sense detallar la relació INSCRIPCIO individual, bastava per acreditar el resum versionat. Proves sintètiques noves: cinc regressions del classificador pur, dues de l'inspector i dues del lector PDO, a més de les positives actualitzades. **Execució PHP/MySQL/CI d'aquest nou increment NO EXECUTADA**; cross-host atomicity i migracions efectives encara pendents. Dependències #946 (writer), #992 (items) i #1021 (CI) no editades.

### Execució local posterior — 20/10/2026 · evidència exacta de classificador

**PASS verificat en aquest tall (abast pur, sense BD):** `php -l` dels dos fitxers i el runner real `run-uc053-versioned-evidence-pure.php`: **21 PASS / 0 FAIL (exit 0)** amb PHP 8.4.24, fent servir exactament els blobs GitHub `fc7a35ff422aab06a08534b3e345ac21a6103a57` (classificador) i `dad4dd5d2a50e811c75c085235870f8f729cd525` (test), confirmats amb `git hash-object`. Execució en directori temporal aïllat amb un autoload local mínim; no és la suite del repositori íntegre.

[Evidència del procediment i límits](../../05-proves-i-evidencies/UC-053/2026-10-20-versioned-item-proof-offline.txt). **SUPERADA PER aquest resultat** únicament la frase anterior «classificador pur no executat». **Segueix NO EXECUTAT** el lector PDO i els tests de workflow/replay modificats, PHP/CLI del repo sencer, MySQL real, CI efectiva, les dependències #992/#946 i qualsevol E2E/entorn. Cap canvi de dades/flags/desplegament.

### Reexecució exacta del classificador — 22 PASS (20/10/2026)

S'ha afegit la regressió de `RESULT=true` al test pur: només els valors estrictes `UPDATED` i `ALREADY_SYNCED` són vàlids. El classificador ja feia servir `in_array(..., true)`, per tant no s'ha canviat el runtime. Reexecutat en PHP 8.4.24: **22 PASS/0 FAIL**, sintaxi PASS i blobs Git comprovats: font `fc7a35ff...` i test `029b969a...`. **SUPERADA PER aquest resultat** només la xifra històrica de 21 tests, sense augmentar l'abast provat: continua sense MySQL/PDO, integració global i CI.


### UC053-JOURNAL-RETRY-01 — estat WEB absent però journal SIF existent (22/10/2026)

La versió anterior només reconeixia com a antecedents de projecció els journals `VERIFIED/SUPERSEDED`. Ara qualsevol journal de la mateixa factura en `PENDING`, `RETRY` o `REVIEW_REQUIRED` evita la classificació `SUMMARY_VERSIONED_MISSING`. Aquesta restricció preserva la responsabilitat del recuperador UC-047 #946: un intent en curs o pendent de revisió no es substitueix per un segon `RECOVER_SUMMARY` d'UC-053. **SUPERADA PER la correcció de 22/10** la inferència històrica que absència WEB+cap journal VERIFIED equival sempre a mai projectat. Codi `104a6863`, regressions `d70ff1c1`. L'evidència exacta del classificador pur és [25/25 PHP PASS](../../05-proves-i-evidencies/UC-053/2026-10-22-versioned-journal-pending-php84.json); lectura PDO i MySQL reals encara **NO EXECUTATS**.
