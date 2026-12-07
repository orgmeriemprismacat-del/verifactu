# UC-016/44 · Reconciliació selectiva cap a main (27/10/2026)

## Abast i punts de tall
Perímetre UC-016 base: GRUP ordinari WEB→PAY/SIF→Redsys→CHARGE/assignacions→ledger/outbox→projecció/retorn. Una edició, 3–500 participants, un receptor fiscal per càrrec i fraccionament sense duplicar cobertura fiscal. Es mantenen fora d'aquest tancament UC-016A/B, escola multireceptor, subvencions i activació operativa.

- Base auditada: `85f5205795b3e4051810d6a3d2fc499ae1733cfb`.
- Main abans de preparar la integració: `5520b7068aa463cd9082d84aad70c413f9fd37e2`.
- Candidata completa: `#1372@f08e1d72ec649066f18cc37935db5a17fc0d6e27` apilada sobre #1367 i #1350.
- Les dependències UC-118 i UC-091 ja estaven integrades per #1380 i #1382; per exemple `RedsysGroupPaymentIntentService.php` coincideix byte a byte amb la candidata (Git blob `8cb644edc607170b01aa29549829dbd144534e8b`).
- [Decisió de fusió de codi](../../../00-control/01-governanca/DEC-UC016-INTEGRACIO-MAIN-2026-10-27-01.md) i [QA ajornada #1381](https://github.com/orgmeriemprismacat-del/verifactu/issues/1381).

## Selecció amb arbres Git complets, no truncats
Comparades 375 rutes úniques de les PR #1350/#1367/#1372. D'elles, 78 ja són byte-idèntiques a main i no es dupliquen; **286** tenen el mateix SHA a main que a la base comuna i es poden portar de la candidata sense trepitjar canvis de main; **11** presenten divergència i requereixen preservació de main o reconciliació específica. Cap esborrament de la candidata és promogut sobre main. La nova branca parteix de `main`, no de la història antiga.

## Reconciliació de rutes divergents
- `sif/config/pay-domain-deployment.json`: unió sense pèrdues, **1.291 SIF, 141 WEB i 750 WEB runtime**. Reté els 48 SIF i 27 WEB runtime exclusius de main i afegeix només cinc fonts SIF no declarades, sense duplicacions ni absents físics.
- `sif/config/pay-web-dependencies.json`: mateix conjunt de 94 dependències; es conserva l'ordre i blob de main.
- `sif/scripts/build-pay-dev-overlay.cjs`: conserva el builder UC-091 del main actual i incorpora quatre destinacions exclusives PAY de consulta de retorn GRUP i la prohibició final de publicar-les al WEB públic.
- `sif/src/Service/NotificationMailComposer.php`: conserva els dos handlers UC-049 i la resta de main, però exigeix `GroupReceiptMailPolicy::assertCommittedAllocations` abans d'enviar el correu de rebut GRUP.
- Gates `scripts/uc091-sif-native-gate.cjs` i `scripts/uc118-uc091-native-gate.cjs`: conservar els avenços de main; incorporar al segon el nou contracte acadèmic de UC-016 i evitar duplicar l'execució SIF.
- Les cinc regressions WEB UC-118 amb blobs diferents mantenen les versions més noves de main, sense restaurar oracles antics.
- Les rutes UC-016/015/088 no modificades a main des de la base es recuperen amb Git blob literal, inclosos el ledger estricte, projector, preflight de callback GRUP, privadesa PAY i els tests/CI preparats.

## Qualitat i límits
Aquest inventari és **una revisió de consistència estructural Git**, no una execució nativa de tests ni un veredicte HTTP/BD real. No s'executen PHP/Node, MySQL 8, Redsys TEST, SMTP, AEAT ni el builder complet en aquesta fusió: segons decisió expressa, queda pendent a #1381 després de publicar el codi. El flag `SIF_UC091_GROUP_LOCKED_PREFLIGHT_ENABLED` i la configuració de desplegament continuen inactius; DDL i FTP no executats.

**DESENVOLUPAMENT COMPLET (codi base UC-016)**, amb estat d'**integració a main** subjecte a la confirmació final del merge per GitHub. **NO desplegat / NO validat E2E**.
