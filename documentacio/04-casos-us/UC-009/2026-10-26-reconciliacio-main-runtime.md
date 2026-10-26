# UC-009 — Conciliació incremental PAY amb main (26/10/2026)

**Main immobilitzat:** `c9cea28632b15d041b5e1bd3fd20cf9daa1f6a45`; **candidata:** PR #1297 (DRAFT, sense merge). Àmbit exclusiu de runtime PAY declarat, no reimplementació funcional d'UC-130.

El main té **1.071 SIF, 128 WEB i 678 WEB-runtime**, i la candidata anterior **1.064/128/676**. El main incorpora 11 fonts SIF que mancaven físicament a la candidata, i dues declaracions WEB-runtime per fitxers WEB ja presents. La candidata conté quatre classes AEAT que no són a main.

**Criteri:** utilitzar main com a base del manifest, annexar només les quatre classes AEAT de UC-009, i recuperar de main els onze blobs SIF idèntics. Estat resultant: **1.075 SIF / 128 WEB / 678 WEB-runtime**, 0 duplicats i 0 intersecció WEB/WEB-runtime.

## Onze fonts importades exactament de main

- `sif/public/uc130-checkout.php` · `978b99aa6b45f62bc2dc94c40155e18fe328b4f1`
- `sif/src/Service/Uc130BillingConsentService.php` · `4215ac52ba3a769fe1b30bb3ff26c6213c9fcd28`
- `sif/src/Service/Uc130CheckoutLaunch.php` · `fe2abb82a23ee07300f9de34c6341a859ff84deb`
- `sif/src/Service/Uc130CourseCheckoutConsumer.php` · `da3ef62deccf3d19acbabaf65bac6cc542fb2764`
- `sif/src/Service/Uc130CourseCheckoutContext.php` · `3631df5c97f2efabf6d027597ea9d38a937e2b92`
- `sif/src/Service/Uc130CourseReceiptScope.php` · `993405094b52efcbc8ba77cfd45efc6f28ef9d45`
- `sif/src/Service/Uc130LegacyCheckoutOwnershipGuard.php` · `8a41b2a03922076969a29fb3f5e61ad1c4b33f6c`
- `sif/src/Database/WebInvoiceRelationOutboxMigrationGuard.php` · `df53c9f2fd957c41245f03df56e6ac2f7c4d235a`
- `sif/src/Service/Uc130CheckoutWaitLimits.php` · `97dae0a5a2f11cd09bb25d6c91b44abdaaad31be`
- `sif/database/migrations/2026_10_14_000000_prepare_web_invoice_relation_uuid_compat.sql` · `27b6d659da4ffdfa100603f678e84d847da9d134`
- `sif/src/Service/Uc130ReceiptFence.php` · `79e1ff43d8d82154d0dcd5a9ee3cf132d0e5e036`

Les dues dependències `web/inc/PayPackReturnContext.php` i `web/inc/PayPackStatusClient.php` no s'han copiat ni reimplementat: ja existeixen a la candidata i només es declaren també a la secció WEB-runtime segons main. Els quatre guards/rutines AEAT existents a la candidata no s'han sobreescrit.

## Límits de la revisió

PASS d'inspecció Git (objectes immutables, inventaris exactes, conservació de sources). **No executats** PHP/Node de checkout complet, build PAY, MySQL8, DDL, Redsys, HTTP, AEAT TEST, FTP o desplegament. Les entrades AEAT d'Intranet segueixen HTTP 503; PROD continua OFF. No fusionar, no rebase forçat, no executar la migració afegida sense revisió de l'entorn. Fonts `original/` i `codi-drive/` intactes.

El manifest de procedència del 24/10 es conserva com a història; el checker canònic fa servir el snapshot nou de 26/10. La resta de fitxers de main que no són manifest de runtime es conservaran en una futura fusió normal, mai copiant-los en bloc a la candidata. Validacions: issue #1309, E2E #712, requisits fiscals #723/#732 i política UC-054 pendent.

## Tancament físic auditable i gate del checkout (26/10)

L'arbre Git complet del HEAD candidat anterior al gate (`9e2efcc3562d267931530624248827ec820ed921`) conté **21.642 entrades**, `truncated=false`. Inspecció independent de totes les rutes declarades: **1.075/1.075 SIF, 128/128 WEB, 678/678 WEB-runtime presents**; 0 rutes absents, 0 intersecció WEB, **0 fitxers de runtime no declarats** a `sif/src/**/*.php`, `sif/public/api/**/*.php` i `sif/database/migrations/**/*.sql`. Recomptes físics: **695 PHP src + 53 PHP API + 109 SQL migracions = 857/857**. Procedència: **73 fonts + 87 auxiliars, 160/160 SHA exactes**.

Per evitar que el problema de les 15 fonts que anteriorment no figuraven al manifest es repeteixi, el verificador local `check-integrated-manifest.php` ara recorre també aquests tres arbres del checkout i exigeix que **tots** els PHP/SQL físics hi estiguin declarats; detecta enllaços simbòlics i desviacions del recompte immobilitzat de 857. No executa aquests fitxers ni cap BD. La regla, provada separadament amb un petit directori sintètic i PHP CLI 8.4.24, dona PASS amb 3/3 rutes declarades i FAIL després d'afegir una quarta font no declarada (amb prova de sintaxi PASS). **El verificador complet del HEAD del repositori encara NO s'ha executat localment**; la inspecció Git remota i la prova aïllada no equivalen a un checkout real o validació d'entorn.
