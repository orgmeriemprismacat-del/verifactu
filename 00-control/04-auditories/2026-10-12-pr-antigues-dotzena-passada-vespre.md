# Dotzena passada — actualització del vespre, 12/10/2026

DEC-PR-HYGIENE-2026-10-12-01. Main observat `a6a4c993795cb7982d479092e357bd1bc27542f6`; recompte directe paginat: **27 PR obertes**. Hi ha integracions i tancaments d'altres tasques des del tall de 34; no atribuir aquesta reducció als 41 tancaments històrics d'aquesta auditoria.

[Manifest de 208 rutes font](historic/PR543-541-475-393-761-767-fonts-vespre-2026-10-12.json). Scope: patches originals abans de retarget; heads immutables, paths intranet mapats només per contrast. Absència de path no prova manca funcional global; documents poden haver-se traslladat. No es retiren PRs per antiguitat o recompte.

| PR | Rutes | Idèntiques | Absents | Diferents | Dictamen |
|---|---:|---:|---:|---:|---|
| #543 | 39 | 6 | 21 | 12 | Conservar: workspace/serveis/proves pendents |
| #541 | 23 | 1 | 10 | 12 | Conservar: productor UC074 encara absent |
| #475 | 43 | 15 | 12 | 16 | Conservar: integració INTRA/replay pendent |
| #393 | 53 | 5 | 40 | 8 | Conservar: lifecycle i esquema de reclamacions pendents |
| #761 | 27 | 0 | 10 | 17 | Conservar; base main, sense rebase funcional |
| #767 | 23 | 0 | 10 | 13 | Conservar; base main, sense rebase funcional |

## Blocs residuals

- **#543:** quatre fitxers del workspace i dos scripts d'evidència/preflight absents de main; serveis InstallmentEnrollmentFundAllocationService i PaymentEnrollmentFundAllocationService amb proves pròpies també absents. Els PaymentRepository/Service actuals són diferents i més recents: no transplantar els antics. Seguiment existent obert #738/#751; preservar deltes i reconciliar només el connector compatible.
- **#541:** classify-correction.php, FiscalCorrectionClassifier i proves de productor/UC074→UC005 són absents. La integració del guard AEAT a main no equival a integrar el productor. Seguiment #734 i fonts #366/#218. No activar F3/R5 o altres perfils fiscals implícitament; conservar decisions actuals i l'abast propi de #541.
- **#475:** Intranet.php i endpoints/JS del canvi de curs absents a la carpeta canònica; documentació també pendent de mapatge. 15 blobs exactes no cobreixen l'adaptador llegat ni tot el replay post-COMPLETED. Contrastar marcador d'origen, fingerprint, target i guard USOC contra main actual, sense tornar a liquidar. Seguiment #746; no recuperar Intranet.php antiga en bloc.
- **#393:** lifecycle, repository, endpoints/preflight, dues migracions i gran part d'intranet absents. El deute del curs i la revocació PAY no són el mateix que un expedient de reclamació; respectar decisions noves de baixa/canvi a escola i #747. Esquemes #140/#174 pendents a #705/#717; no executar dos DDL incompatibles ni declarar el saldo universal implementat.

## REGAL: #761 i #767 no són redundants demostrades

Comparació Git #761→#767: **diverged, ahead=61, behind=31**. Cap cap és avantpassat complet de l'altre. Paths de client i de proves són diferents (web/SifRedsysGiftIntentClient vs web/inc/SifRedsysGiftIntentClient; tests uc017 vs uc014). #761 inclou GiftPurchaseCommercialStager, dues proves d'integració i template TEST al patch; #767 no enumera aquests deltes en el seu patch. Això és evidència de diferència, no prova de superioritat d'una candidata.

Base #743 consta MERGED, commit `06c6e5a0d84b4109af810c2a9bf0f7e6716358a3`; comparació cap al main observat: ahead=15, behind=0. Reorientar les dues bases a main amb mateix head és **operació administrativa**, no rebase, resolució de conflictes ni GO. Mantenir ambas candidates fins decidir i implementar la reconciliació selectiva de client, binding fiscal/pagador/regal, templates/rutes/manifest i proves. Conservar confirmació fiscal editable abans de Redsys segons decisió aprovada; no fusionar una sobre l'altra en bloc ni perdre callbacks/drenatge o canal declarat de pagador.

## Verificació i límits

Rellegir caps, estats i base després del retarget; totes sis PR continuen obertes, branch/head originals preservats. Seguiment existent reutilitzat, sense crear duplicats d'issues. No s'han executat PHP/Node/MySQL/HTTP/navegador/Redsys/AEAT; no DDL, imports, secrets, flags o desplegament. Els pendents de validació es mantenen diferenciats dels bloquejos de codi. Cap tancament nou en aquesta passada.
