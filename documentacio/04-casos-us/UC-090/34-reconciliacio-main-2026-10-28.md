# UC-090 — reconciliació de main dins la branca, 28/10/2026

## Integració de codi, no desplegament ni fusió UC090 a main

Base UC090 revisada: `798ac240132ee73ae7972e16ae85cdf4835c66a7`. Main incorporat: `ebc252d5fbe687741405b14262c1feddb821b272`. La PR inversa #1385 integra main a `integrate/uc090-main-20261028`; el merge GitHub `7f3051eee724a1d8fe7d382512c622063691cb2b` conserva els dos historials. El destí NO és main.

S'han resolt selectivament els solapaments:
- `CreditBalancePayloadBuilder`: implementació canònica actual de main, amb import decimal exacte, identificador propi de cada compensació, verificació de moneda/identificadors i context revisat. `ManualCliMoneyAmount` és el mateix blob de main, sense un segon càlcul de diners.
- `CreditBalanceService`: conversions exactes `StrictMoneyCents` i format enter de main; es conserva `DecimalAmount::normalize` sobre el saldo d'un replay, que rebutja precisió invàlida. També queden incorporats els controls nous de compensació, factura vigent i revisió.
- `RedsysPaymentIntentService`: es preserven íntegrament el productor UC088 per receptor, la qualificació de snapshot i `SensitiveDiscountPaymentFence` de main. Dins la mateixa transacció s'hi manté el guard UC090 per CURS/USOC, abans de crear o reutilitzar DS_ORDER. El blob combinat revisat és `532f9e0805fc9380c01532799cf82865d0941701`.
- Es mantenen els guards UC090 específics de curs/PACK/GRUP, els bloquejos de `PaymentLinkService`, el fingerprint de `FiscalCorrectionDecisionGuard` i l'entrada del registre de decisions; no s'aplica una preferència global ours/theirs.

Durant la preparació, només la branca temporal va contenir el blob Redsys de main sense l'addició UC090; el blob combinat es restaura ABANS d'avançar la branca funcional. La branca UC090 s'actualitza per fast-forward amb expected_sha, mai force.

## Límits i verificació

La fusió de codi incorpora els desenvolupaments concurrents que faltaven, però NO certifica per si mateixa tots els recorreguts funcionals UC090. Es conserva la separació entre desenvolupament, proves locals, validació al hosting i desplegament. No s'han activat flags, aplicat DDL, enviat SMTP, cridat banc/AEAT ni creat moviments econòmics.

No atribuir els recomptes de PASS històrics a aquest arbre combinat sense reexecució. La QA d'entorn continua ajornada per instrucció de la responsable. Abans de declarar DESENVOLUPAMENT COMPLET cal contrastar els consumidors UC090 amb els nous serveis canònics i acabar els recorreguts encara limitats a F1 única.
