# Onzena passada de PR — rectificatives, UC-004 i històric

DEC-PR-HYGIENE-2026-10-12-01; main observat `224deb379e2ea9a8d875b4b00de2e3340392a385`. Fonts antigues amb deltes pendents. Branques, heads i **286 rutes font** preservades, incloent la candidata #320 que continua oberta.

| PR | Tractament | Continuació |
|---|---|---|
| #218 | Arxiu administratiu, issue #734 | #541 productor UC074; main guard AEAT via #677; #723 fiscal/documents |
| #221 | Arxiu administratiu, issue #736 | #703 P06; main lock/guard #681; #709 font UC004 àmplia; #724 UC021 |
| #222 | Arxiu administratiu, issue #737 | #474 identitat/preflight històric; main migrador actual |
| #320 | CONSERVADA OBERTA | UC010 governança de versions; 12 migracions i codi pendent |

[Manifest de fonts](historic/PR218-221-222-320-fonts-2026-10-12.json).

## Comparació de blobs

| Font | Rutes | Idèntiques | Absents | Diferents |
|---|---:|---:|---:|---:|
| #218 | 84 | 6 | 31 | 47 |
| #221 | 88 | 0 | 50 | 38 |
| #222 | 62 | 0 | 38 | 24 |
| #320 | 52 | 0 | 25 | 27 |

codi-drive/intranet-actual mapat a intranet només per comparació. Absència de ruta no prova absència funcional; la documentació pot estar reorganitzada. Les candidates de continuació tenen abast parcial, no absorció íntegra dels antics lots.

## Fonts i deltes

### #218 → #734

84 rutes: 6 blobs exactes, 31 absents al path canònic i 47 diferents. Les absències de documentació poden ser trasllats; no són prova de manca funcional global.

- classify-correction.php/FiscalCorrectionClassifier i tests d'endpoint/productor/E2E són absents als paths main inspeccionats. #541 conserva una candidata de productor UC074; no presentar-la com integrada ni donar per implementat tot UC074 per la sola presència dels guards.
- Source fingerprint/source guard/scopes UC074 són blobs exactes, però decision resolver/compatibility/readmodel/confirm i worker difereixen. Reconciliar aprovació humana, scopes separats, policy/environment/fingerprints, decisió stale i bind de factura R/tipus/mode abans de confirmar.
- Guard actual AEAT de #677 comprova originals; no restaurar FiscalQueueProcessor antic. Preservar immutabilitat, rectificació atòmica i refús de perfils no acreditats, sense aprovar fiscalment F2/R5/F3 o rectificar una R de forma implícita.
- UI SifRectificationInput, endpoint classificació i preflight intranet absents; completar sessió/rol/CSRF/HMAC/actor i contractes canònics a intranet, no codi-drive.
- Els antics renderers FiscalDocument/Xml/Qr i verify-uc005-preproduction són absents: mapar funcionalitat amb pipeline PDF/QR/XML actual, job transaccional, custòdia/hash/bytes i QR del PDF final. No crear renderer paral·lel.
- Comparar proves F1→R1-R4, originals AEAT acceptats/fingerprint mutat, zero/no-verifactu/historical, UC074→preview→confirm→R→documents. Baselines històriques no proven nou SHA. MySQL, concurrència, AEAT TEST i PDF/XML/QR d'entorn pendents.

### #221 → #736

88 rutes: 0 idèntiques, 50 absents al path main i 38 diferents. #703 concentra 32 blobs de #317/#343, no les 88 rutes d'aquesta font; continua oberta i parcial. No declarar UC004 completament integrada.

- P06 endpoint/document projection/client intranet/JS i proves E2E són absents de main: continuar recuperació via #703 sense sobreescriure serveis/cobertura actuals. Runtime intranet, sessió, ACL invoice_scope, polling/download i mateix UUID pendents.
- CrossChannelCoverageRepository/Classifier/Audit, CourseFiscalOriginCoverageContextResolver i proves/diagnòstics absents: preservar requisits CLEAR/SAME_OPERATION/NEEDS_REVIEW, read-only coverage/capacity, claim compartit EXCLUSIVE/ALLOCATED i anti-doble cobertura. Mapar al ledger fiscal complet i als locks actuals.
- El disseny observability-only i claim_model_ready=false era un tall antic, no aprovació de bloqueig o suport universal actual. No donar per resolt claim transversal perquè #681 aporta lock bilateral UC021/Redsys; els models no són equivalents automàticament.
- Conservar ordre transaccional idempotency lookup→claim/lock→seqüència→cadena, fingerprint preview/confirm, HMAC/actor/rol/replay i retirada 410 del mutador antic, amb revisió dels camins actuals.
- Recuperar auditories de salut documental/capacitat/backfill i procediment compatible amb FTP; no executar backfill/DDL ni preparar dades reals per aquesta auditoria.
- PDF/QR, cobrament posterior sobre UUID, concurrency/intercanal, panell→SIF→document, issuer/secrets/storage i evidència del SHA final pendents. No heretar PASS o arquitectura completa de la descripció antiga.

### #222 → #737

62 rutes: 0 idèntiques, 38 absents, 24 diferents a main. #474 conserva identitat/claims/preflight, però no acredita gates/material/custòdia de tota #222.

- HistoricalInvoiceLegacyCoverageRepository i DDL guard_uc011_legacy_invoice_identity són absents al path original: mapar amb el claim únic actual/#474 abans de recuperar migració; no afegir taula/constraint rival ni executar DDL.
- CandidatePreflightService, PayloadBuilderFactory, ProductionGate/CustodyGate, MaterialEvidenceVerifier, PreflightEvidenceVerifier i ReconciliationEvidenceVerifier són absents al path inspeccionat. Extreure requisits de payload hash exacte, revisió/aprovació, release/batch/issuer/actor/expiració, original custodiat i invalidació material.
- Separar E_FACT (electrònica) d'EMESA_ABANS_COBRAMENT segons contracte actual; no ressuscitar la inferència antiga que bloquejaria/claimaria cobertures per E_FACT sol. HISTORICAL/NO_VERIFACTU no crea nous registres AEAT retroactius.
- Single issuer, Builder/MigrationPreflight/process congruents, idempotency divergència→409 i fingerprint de capçalera/línies/relacions/discount/DS_ORDER han de reconciliar-se amb model actual.
- Confirmar línies/relacions canòniques/casing/col·lacions i duplicats amb #474, a MySQL real; no equiparar el gate simulat de #474 amb imports operatius.
- Custòdia originals, lot real, preflight append-only/sif_pre, fiscal material, cutover, gate productiu, autenticació/roles/secrets/release i fully_reconciled pendents. No crear/aprovar un production gate ni importar factures reals per aquest arxiu.

## #320 es conserva

Candidata canònica UC010 amb 52 rutes i **12 migracions** encara absents al mateix path a main. Uc010MigrationReadinessInspector/SafetyGuard, ReleaseManifestBuilder, preflights, proves i E2E propis també tenen deltes. No hi ha cobertura íntegra demostrada ni candidata més nova que la substitueixi en aquesta auditoria; es manté oberta i NO-GO d'entorn. Revisar estat/esquema de migracions, maker-checker, immutabilitat declaració/activació/journal, build/release/procedència, backup i concurrència abans de qualsevol recuperació/merge. No aplicar DDL.

## Verificació i límits

Les fonts #218/#221/#222 s'arxiven administrativament després de manifest/issues, preservant branch/head. #541/#703/#474 continuen obertes. Comprovar CLOSED/no-MERGED, mateix head, branch existent i issues oberts després. No executar suite funcional, migracions, imports, secrets, activació, enviament AEAT o desplegament en aquesta passada. Tancar font no implica UC resolta ni decisió fiscal nova.
