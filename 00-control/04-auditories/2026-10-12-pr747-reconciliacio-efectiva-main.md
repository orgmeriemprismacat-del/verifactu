# PR #747 — reconciliació efectiva amb main, 12/10/2026

Estat: reconciliació d'historial i continguts EN BRANCA; PR oberta DRAFT. No és fusió a main, activació ni desplegament.

## Identitats
- Ancestre comú: 2e4692eab6ffa1f18413680ad3f682183f3ab997.
- Main incorporat: b70bad733553e75cd5426c71c8853b09d164412d (220 commits des de l'ancestre).
- Head original preservat: c8a9bbad629d2cce6eb67a7f33fbfcb64ae52c9d (189 commits des de l'ancestre).
- Commit de reconciliació: primer pare = head original, segon pare = main incorporat. Actualització fast-forward de la branca de #747 amb expected_sha; sense force ni rebase.

La base indicada pel snapshot REST de la PR era c5d34bd i era antiga. S'ha consultat la ref heads/main independentment; la comparació vàlida és contra b70bad7.

## Resolució de continguts
Arbre construït sobre l'arbre complet de main, incorporant els 62 fitxers de la PR identificats contra l'ancestre. Això conserva totes les addicions i modificacions exclusives de main i totes les de #747. Cap original/ ni codi-drive/ modificat.

Vuit solapaments contrastats de nou amb tres versions:
- intranet/SifInternalApiClient.php
- sif/config/pay-domain-deployment.json
- sif/config/pay-web-dependencies.json
- sif/config/pay-web-routes.php
- sif/src/Service/PrismaStudentCourseCheckoutService.php
- sif/src/Service/RedsysCoursePaymentIntentService.php
- web/PagamentCursAutomatic.php
- web/pagina_efectuar_pagament_automatic.php

Cinc merges textuals resulten idèntics al head de #747. Els dos JSON tenen conflictes textuals de reformatació però totes les claus, valors i entrades de main són presents al head: s'ha conservat el head reconciliat. La pàgina efectuar pagament conté exactament main més el guard de revocació ID_INSC/IDPAG: POST validat, assertUsable, requireConfirmed amb nonce, create intent, paràmetres Redsys. No s'ha descartat la confirmació fiscal.

L'auditoria anterior pr747-reconciliacio-main-8-fitxers.md és evidència HISTÒRICA anterior a aquesta incorporació d'historial. La seva indicació de main antic i mergeable=false no descriu l'estat posterior d'aquesta actualització.

## Evidència local d'aquest torn
- node web/tests/uc014_billing_checkout_wiring_test.cjs: PASS, sobre combinació dels blobs exactes de main i #747.
- node web/tests/uc014_group_billing_wiring_test.cjs: PASS, mateixa combinació.
- node --check intranet/js/sif-payment-link-admin.js: PASS.
- JSON parse dels manifests i altres JSON recuperats: PASS.
- Absència de marcadors de conflicte als fitxers recuperats: PASS.
- Comprovació de subconjunt dels manifests de main respecte del head reconciliat: PASS, cap clau/valor/entrada perduda.
- PHP CLI no disponible; php-l i runner PHP NO executats. El repositori privat no s'ha pogut clonar per manca de credencials de git; recuperació per connector GitHub amb SHA fix, sense presentar la còpia parcial com a checkout complet.

## Límits i barreres mantinguts
No s'han canviat flags, configuració operativa, migracions ni entorns. Tots els flags de revocació/deute de baixa continuen desactivats per defecte. PHP/MySQL 8, dues sessions concurrents, rollback, callback signat/tardà Redsys TEST, tokens/sessió, projecció WEB i FTP/E2E pendents. NO-GO PRE/PROD. La fusió a main queda fora de l'acció autoritzada.

Decisions aplicables: DEC-UC006-BAIXA-DEUTE-CURS-2026-10-12-01, DEC-UC006-BAIXA-DEUTE-ENLLAC-2026-10-12-01 i DEC-PAY-BILLING-CONFIRM-2026-10-12-01. Cap nova decisió fiscal/comercial.

Traçabilitat: PR #747; #743 confirmació fiscal; #742 cobraments compartits; issues #741/#702.
