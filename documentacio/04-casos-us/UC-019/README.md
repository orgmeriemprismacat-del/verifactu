# UC-019 / UC-019a / UC-019b · USOC

**Document canònic de seguiment en branca, 16/10/2026.** Les fonts històriques i les fitxes/UML originals es conserven; aquest índex no prova que el hosting estigui desplegat.

## Contracte funcional vigent

- **Afiliació ordinària:** `USOC_PAYMENT_MODEL=AFFILIATE_DISCOUNT`. USOC acredita l'afiliació, secretaria aprova/denega `VALID_DESC`, l'alumne paga el 100% del preu reduït, sense deute de l'entitat.
- **Curs personalitzat finançat:** `ENTITY_FINANCING`. USOC també acredita l'afiliació i secretaria aprova/denega; WEB congela preu base, descompte contractual i net de `descomptes`, amb 10 € d'alumne i la resta USOC. No inferir import d'entitat a partir de `TIPUS_DESC=4`.
- **UC019a/UC019b (potes tècniques):** comercial `USOC_ALUMNE` i `USOC_ENTITAT` del mateix cas; comprovar les definicions de les fitxes històriques per no confondre la numeració amb els dos models d'alta.

## Documents vigents per problema

- [Continuació implementada de secretaria, comunicació i accés segur](2026-10-16-secretaria-implementacio-comunicacio.md): cua paginada, revalidació pre-SMTP, token xifrat de 24 h, receptor PAY i regeneració sense diners. Resultats i pendents diferenciats.
- [Integració coordinada #900/#937/#938 (16/10)](2026-10-16-integracio-coordinada-938.md): separació comercial, lector PAY/SIF, cèntims exactes i límits E2E.
- [Tarifa USOC a descomptes #985](2026-10-16-tarifa-conveni-descomptes.md): preu contractual i cotització immutable a WEB, DDL i administració de tarifes.
- [Secretaria DEV — nova integració protegida](2026-10-16-secretaria-dev-segura.md): sessió, CSRF, HMAC, journal, CAS WEB, reintents i NO-GO de desplegament.
- [Reauditoria operativa prèvia](2026-10-16-reauditoria-operativitat-no-go.md): tall anterior; les frases «#900/#938 només en branca» queden **SUPERADES PER** els merges documentats, però la manca de cutover secretaria i E2E continua correcta a main.
- [Decisió de preus](../../../00-control/01-governanca/DEC-USOC-TARIFA-DESCOMPTES-2026-10-16-01.md) i [proposta de cutover secretaria](../../../00-control/01-governanca/DEC-UC019-SECRETARIA-DEV-2026-10-16-01.md).

## Estat per capa

| Capa | Estat |
| --- | --- |
| Classificació WEB, tarifa finançada, quota immutable i lector PAY | Integrat a main (#900/#938/#985). DDL real/hosting encara no acreditats |
| Validació de secretaria | Port segur implementat en branca amb flag DEV OFF; no està integrat ni activat |
| Reintents i persistència SIF | Journal en main; API + CAS i sessió/web preparats en aquesta branca |
| Notificacions postdecisió | Outbox idempotent i consumidor QA-only DEV implementats en branca; cap SMTP executat, sense correu llegat |
| Accés a matrícula abans del pagament | Implementat en branca: token xifrat de 24 h, emissió al worker QA i regeneració per secretaria; receptor PAY rellegeix WEB. No és autorització bancària ni PaymentLink comercial |
| Denegació i oferta alternativa documental | Denegació/avís implementats; repricing AP/ordinari i confirmació són pendents compartits UC-020/116. #963 no implementa els tipus 4–8 |
| Factures/payments USOC, denegacions, refunds | Segueixen les UCs fiscals/econòmiques respectives |
| Proves d'entorn, MYSQL HTTP, navegació i E2E | Pendents per al final del desenvolupament |

**NO-GO funcional PRE/PROD.** Cap activació amb simplement eliminar el 503 o amb la fusió del codi.
