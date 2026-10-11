# Recuperació de documentació històrica de PR antigues — 11/10/2026

**AVÍS:** els 13 fitxers són còpies exactes de branques antigues. Les afirmacions implementat, verificat, CI PASS o tancament són **històriques, referides als commits originals**: no certifiquen el main actual ni el desplegament a WEB-DEV, PAY-DEV, TEST, PRE o producció. No s'han reexecutat les proves citades.

## Origen i situació actual

| Àrea | PR original | Fitxers | Situació |
| --- | --- | ---: | --- |
| UC-012 Morositat | #140 | 4 | #630 només incorpora política pura; lifecycle, notificacions, API i migració pendents amb #224 |
| UC-019 USOC | #143 | 3 | #632 recupera hash exacte; finançament, serialització i outbox continuen pendents |
| UC-021 Pagament d'empresa | #144 | 2 | #633 DRAFT per locks; no executar migració sense MySQL concurrent |
| UC-016A/B Canvis de participants | #147 | 4 | Postemissió no és checkout GRUP; faltan política fiscal, diners i gateway acadèmic |

## Regles de reconciliació

1. La font executable vigent és el main actual, no l'arbre codi-drive ni els PHP antics.
2. Comparar cada delta funcional amb signatures, blobs i esquema SQL actuals; no regressar PaymentService, RedsysCallbackWorker, InvoiceService ni PaymentRepository.
3. Una evidència històrica no equival a una prova sobre el SHA actual; els moviments econòmics exigeixen MySQL amb connexions concurrents.
4. Conservar les branques originals i no declarar GO fiscal/operatiu a partir d'aquestes fitxes.

**Objectiu:** preservar context i traçabilitat sense importar comportament obsolet, duplicar migracions o confondre documentació amb verificació.
