# UC-047 — Fitxa funcional i tècnica viva (tall 2026-10-29)

> **Fotografia de codi:** main @ [6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7](https://github.com/orgmeriemprismacat-del/verifactu/commit/6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7). **Codi a main:** sí (#946 fusionada 26/10 i #1331 fusionada 27/10). **Proves:** offline versionades amb evidència del 26/10; aquesta fitxa no acredita nova execució. **Verificació MySQL8/HTTP/DEV/PRE, DDL aplicada, flags activades, producció:** no acreditada. La integració de codi no autoritza desplegament.

## Identitat, objectiu i límits

UC-047 «Resum postcommit SIF → WEB/llegat». Projecta l'últim estat **confirmat** de cobrament d'una factura SIF cap a les fonts WEB (INSCRIPCIO o REGAL) *després* de la persistència fiscal/econòmica del SIF; preserva revisions, història, resultats per font, incidències i recuperació. L'estat WEB és **consulta operativa**, no font fiscal ni acreditació automàtica de drets acadèmics. No emet F1/R1, no crea CHARGE/REFUND, no calcula impostos, no numera, no genera XML/QR/PDF, no envia AEAT ni SMTP i no modifica el ledger. La venda REGAL continua fora de l'abast activat.

**Actors/sistemes:** productor de cobrament/emissió SIF (Redsys callback/worker o CLI manual autoritzada); SIF i BD fiscal; connector WEB de lectura i escriptor WEB separat; WEB (INSCRIPCIO/REGAL), lector SifLegacySummaryReader; operador tècnic autoritzat per inspecció/reopen/recovery; dependències UC-002, UC-003, UC-015/016, UC-023, UC-053, UC-058 i UC-130. INTRANET pot ser origen d'ordres d'altres UC, però **UC-047 no incorpora una pantalla INTRANET pròpia**.

## Precondicions

1. Factura i, si escau, pagament SIF confirmats i transacció SIF **finalitzada**; UUID i fonts SIF vàlides, sense reutilitzar un ID llegat com a autoritat econòmica.
2. La projecció **versionada ON** està protegida per la comparació literal `SIF_UC047_WEB_WRITE_ENABLED === '1'`; la via de UC-023/UC-002 exigeix també el seu propi gate de postcommit. L'absència del gate conserva la ruta comercial precedent (**OFF**), no autoritza el nou journal.
3. Credencial WEB d'escriptura diferenciada de lectura i credencials fiscals, entorn `development`, `test` o `preproduction` explícit en el connector nou, taules transaccionals i migracions adequades **quan s'autoritzi** l'aplicació física.
4. Identitat de factura, fonts i pertinença del pagament contrastades contra SIF; sessions SIF/WEB independents i fora de transaccions de productor.

## Flux principal implementat (ON)

1. El productor confirma el seu commit SIF; l'adaptador invoca el resum amb l'UUID original. El worker `RedsysLegacySyncingProcessor` controla el preflight i la compatibilitat OFF/ON.
2. `LegacySummaryRecoveryService::project/refresh` serialitza per UUID_FACTURA mitjançant `GET_LOCK` SIF i rellegeix `factura`, `fact_rels` i, per pagament, `payment_allocation` / `payment_transaction` confirmat.
3. `LegacySummaryRevisionRepository::capture` atribueix una revisió operativa monotònica al parell número/estat (NO és revisió fiscal de factura); `LegacySummaryProjectionJournal::beginAttempt` desa petició, ítems i esdeveniment.
4. `LegacySyncPostCommitVerifier::sync` comprova InnoDB, bloqueja les fonts, entra en una **transacció WEB independent**, actualitza marcadors històrics compatibles i escriu estat + historial estructurat amb `VersionedLegacySummaryRepository`; comprova postcondicions i confirma WEB.
5. Després de COMMIT WEB, el servei torna a consultar SIF; `journal::finish` registra `VERIFIED` amb ítems `UPDATED` o `ALREADY_SYNCED`, o reté `RETRY` / `REVIEW_REQUIRED` segons la incidència. Si l'estat ha avançat durant WEB, torna a projectar la revisió nova fins a un límit de tres passades.
6. El lector WEB interpreta la projecció estructurada (inclosa la protecció contra història òrfena); no utilitza una nota antiga `PAID` o `FACT_REL` com a prova del darrer cobrament.

**Postcondició d'èxit:** resum versionat i història WEB coherents; journal SIF `VERIFIED` per clau i per font; dades de factura, pagament, registre fiscal i import SIF intactes. La sincronització és **eventual**, sense transacció distribuïda.

## Alternatives i excepcions

| Situació | Comportament / garantia | Tipus |
| --- | --- | --- |
| Gate OFF | Camí llegat anterior compatible; no s'exigeix writer nou ni es proclama journal nou | Compatibilitat |
| Mateixa observació repetida | Revisió estable, `ALREADY_SYNCED`; no regressió del resum estructurat | Idempotència |
| Pagament parcial, complet, devolució i retorn a un estat anterior | Nova revisió si canvia l'estat confirmat; ni timestamp WEB ni nota històrica defineixen precedència | Negoci |
| Un rebut amb diverses factures | Refrescar totes les factures amb assignació SIF confirmada | Negoci |
| WEB falla abans del seu COMMIT | Rollback WEB; cap `VERIFIED` fals; recuperar sobre el mateix fet SIF | Transitori |
| WEB confirma i es perd l'ACK SIF | Revalidar estat/història i continuar idempotentment; cap nova factura/cobrament | Recuperació |
| Lock o dependència SIF/WEB no disponible | Reintent/503 segons punt de fallada; comprovar que hi hagi petició durable abans d'afirmar `RETRY` | Transitori |
| Història òrfena, revisió incompatible, conflicte de font/factura | Fallar de manera explícita, `REVIEW_REQUIRED` quan hi hagi journal; reobertura auditada actor+motiu | Conflicte |
| Canvi de SIF durant projecció | Relectura i fins a 3 convergències; després error recuperable, mai inventar `VERIFIED` vigent | Concurrència |
| Dades REGAL sense projecció | Fallback antic només dins les regles del consumidor; no activar comercialment REGAL | Compatibilitat |
| CLI en entorn no autoritzat o sense `--apply` | Inspecció read-only o denegació; no execució de canvi | Seguretat |

**Dades d'entrada:** `UUID_FACTURA`, `UUID_PAYMENT` opcional, número visible, estat de cobrament observat, fonts `SOURCE_TYPE/SOURCE_ID/FACTURA_RELACIONADA`, context de connexió/entorn. Les dades fiscals completes romanen al SIF.

**Sortides:** `projection_key`, `status` (inclòs `VERIFIED`), outcomes per font, revisió, error sanititzat o incidència; `Uc047PostcommitInvoiceSummaryRuntime` pot retornar `PENDING` sense repetir cobrament quan un resum postcommit manual falla.

## Estats, persistència i seguretat

- Journal SIF: `PENDING`, `RETRY`, `REVIEW_REQUIRED`, `VERIFIED`, `SUPERSEDED`; les reobertures de conflicte exigeixen actor+motiu. Els ítems mantenen `UPDATED`/`ALREADY_SYNCED` o resultats de fallada; els esdeveniments són append-only.
- SIF: `sif_legacy_summary_projection`, `sif_legacy_summary_projection_item`, `sif_legacy_summary_projection_event`, `sif_legacy_summary_revision`. WEB: `sif_legacy_summary_state`, `sif_legacy_summary_history`, més marcadors compatibles a `inscripcions` / `regal`. No hi ha FK entre servidors.
- Migracions **versionades**, sense acreditar aplicació: `sif/database/migrations/2026_10_16_000047_add_legacy_summary_projection_journal.sql`, `2026_10_16_000048_add_legacy_summary_revisions.sql` i `web/database/migrations/2026_10_16_000047_add_sif_summary_state.sql`.
- Autorització: la CLI `sif/scripts/recover-legacy-summary.php` és privada, només SAPI CLI i amb `--apply`/reopen explícits; connector `Uc047LegacyWebWriterConnection` separa credencials i limita entorns; les excepcions no revelen secrets. No suposar que aquest control substitueix les ACL reals del hosting.
- Observabilitat: inspect/retenció de peticions, esdeveniments i errors sanitaris; registrar el SHA de codi, migracions i verificacions físiques per a qualsevol release.

## Criteris d'acceptació i matriu funcional pendent de verificar a DEV/PRE

| ID | Criteri / prova | Prova automatitzada al repo | Validació física |
| --- | --- | --- | --- |
| A01 | OFF preserva PACK/CURS i no exigeix writer nou | `uc047-pack-cutover-legacy-summary-no-db.php`, worker preflight | PENDENT |
| A02 | ON només després de commit SIF, amb sessions separades | `uc047-worker-writer-preflight-no-db.php`, `run-uc047-postcommit-no-db.php` | PENDENT |
| A03 | Revisió monotònica, state/history en una transacció WEB | `run-uc047-versioned-no-db.php` | PENDENT MySQL8 |
| A04 | Reintent / ACK perdut no reemet factura ni cobra | `run-uc047-recovery-no-db.php` i contracts | PENDENT E2E |
| A05 | Conflict/history orfe dona error, no fals PAID | `uc047-web-orphan-history-no-db.php`, `run-uc047-web-reader-no-db.php` | PENDENT HTTP |
| A06 | Multi-factura i estat parcial→pagat→retorn | `run-uc047-versioned-no-db.php` i shared receipt | PENDENT dades/locks |
| A07 | Operador reobre REVIEW amb motiu sense fiscal replay | `run-uc047-recovery-no-db.php` | PENDENT CLI/ACL |
| A08 | Manifest complet, scripts, migracions, configuració aïllada | `uc047-release-manifest-contract.php`, workflow | PENDENT builder/FTP/DDL |
| A09 | 2 sessions simultànies i crash entre commits | Proves amb dobles només | **ABSENT evidència física** |

Fonts d'execució **històriques**, no reexecutades en aquesta auditoria: [evidència 247 PASS del 26/10](../../05-proves-i-evidencies/UC-047/2026-10-26-main-reconciled-offline.json) i [log](../../05-proves-i-evidencies/UC-047/2026-10-26-main-reconciled-offline.log). El recompte no acredita MySQL8, Redsys TEST, SMTP, servidor WEB ni AEAT.

## Contractes/versionat, governança i UML

- Regla aprovada [DEC-UC047-STATE-2026-10-16-01](../../../00-control/01-governanca/DEC-UC047-STATE-2026-10-16-01.md), comprovada al codi. La frase antiga «només candidata» d'aquesta ADR és **històrica**, no l'estat de merge actual.
- [DEC-UC015-UC047-INTEGRACIO-2026-10-26-01](../../../00-control/01-governanca/DEC-UC015-UC047-INTEGRACIO-2026-10-26-01.md) ja confirma merges #946/#1311. Veure també [UC-047/26](26-main-reconciliat-checkout-complet-2026-10-26.md) (document pre-merge, **històric**).
- API: UC-047 és sobretot servei intern/worker/CLI, **no** s'ha verificat un endpoint HTTP públic nou propi. Contractes per signatures de classes anteriors; evitar inventar una API de UC-047.
- [Seqüència històrica tècnicament útil](04-sequencia-postcommit-i-errors-2026-10-18.md), [UML operatiu revalidat al tall](28-uml-operatiu-vigent-2026-10-29.md), [matriu i auditoria](29-matriu-auditoria-2026-10-29.md). Reutilitzar arquitectura general PAY/WEB i fluxos de UC-002/023/058; no duplicar UML d'AEAT/PDF/QR que no implementa UC-047.

**Documents complementaris de manteniment:** [contractes interns i codis d'error (30)](30-contractes-interns-cli-i-errors-2026-10-29.md), [runbook de migració/recuperació (31)](31-runbook-migracions-i-recuperacio-2026-10-29.md) i [matriu d'acceptació (32)](32-matriu-proves-i-evidencies-2026-10-29.md). La declaració global candidata del SIF existeix a [documentació pendent de validació](../../../documentacio-pendent-validacio/01-compliment-aeat/declaracio-responsable-sif-prisma.md), marcada **BORRADOR / NO SUSCRIBIR**. El seu contingut no és una declaració aprovada ni acredita la versió desplegada.

**Fonts de codi canònic:** `sif/src/Service/{LegacySyncService,LegacySummaryRecoveryService,LegacySyncPostCommitVerifier,RedsysLegacySyncingProcessor,Uc047PostcommitInvoiceSummaryRuntime}.php`, `sif/src/Repository/{LegacySummaryProjectionJournal,LegacySummaryRevisionRepository,VersionedLegacySummaryRepository,LegacySyncRepository}.php`, `web/inc/SifLegacySummaryReader.php`, `sif/src/Database/Uc047LegacyWebWriterConnection.php`. Els noms de classes són referències concretes de codi revisat a main, no API d'accés extern.

## Normativa, impacte i declaració responsable

**Impacte fiscal indirecte**: no es creen registres d'alta/anul·lació, empremtes fiscals ni remeses AEAT en UC-047; la integritat de factura/ledger correspon al SIF compartit. El **RD 1007/2023, art. 13**, atribueix al productor del SIF la declaració responsable visible per cada versió; l'**Ordre HAC/1177/2024, art. 15**, especifica el contingut. La UC-047 només ha de quedar correctament identificada dins de la composició/versionat del producte quan correspongui; no autoritza la signatura d'una versió candidata. **Precisió normativa:** l'article 15.4 de l'Ordre HAC/1177/2024 també preveu declaracions dels diferents productors quan un SIF incorpora components o ampliacions produïts per entitats diferents. Aquest supòsit s'ha d'analitzar al dossier transversal de composició del producte, **no** deduir-ne una declaració separada per cada cas d'ús. No hi ha evidència aportada aquí que UC-047 sigui un component SIF d'un productor extern. El journal i `SNAPSHOT_HASH` de projecció són **operatius**, no la cadena fiscal Veri*Factu. La normativa SIF s'aplica al sistema global i a la seva versió; **no** s'exigeix declaració responsable independent per UC. L'evidència de la declaració global, versió desplegada i correspondència amb el component encara s'ha de verificar a la revisió transversal del SIF.

Fonts normatives consultades: [RD 1007/2023 consolidat](https://www.boe.es/buscar/act.php?id=BOE-A-2023-24840), [Ordre HAC/1177/2024](https://www.boe.es/buscar/act.php?id=BOE-A-2024-22138), [AEAT modalitats VERI*FACTU i NO VERI*FACTU](https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/cuestiones-generales/modalidades-cumplimiento-obligaciones.html), [declaració responsable general](https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/cuestiones-generales/certificacion-sistemas-informaticos_.html). Distingir obligacions fiscals globals de les decisions d'enginyeria (journal, locks, checkpoint, UML). No inferir compliment fiscal global a partir de proves UC-047.
