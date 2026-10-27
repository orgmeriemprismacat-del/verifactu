# UC-090 — Descompte validat després de la compra

## Estat del tall 27/10/2026

**DESENVOLUPAMENT PENDENT global · PR #1295 DRAFT · no integrada a main ni desplegada.** L'ordre de completar el desenvolupament no es converteix en certificat de completitud mentre faltin vies de codi. Els flags continuen OFF.

El [dossier 26 — circuit fiscal canònic i recuperació](26-circuit-fiscal-canonic-recuperable-2026-10-27.md) connecta una concessió comercial UC-090 existent amb un esdeveniment humà UC-074 real i el comandament UC-005. Inclou pantalla de Secretaria, sessió/CSRF/rol fiscal independent, client HMAC, endpoint DEV, previsualització vinculada, confirmació amb import exacte i recuperació del resultat canònic sense reemetre després d'un ACK perdut.

L'[addenda 27 — contracte complet i factura parcial](27-contrast-preu-contracte-i-fraccions-2026-10-27.md) precisa i protegeix l'abast: **una F1 original d'una sola línia que cobreix el preu complet congelat del curs**, contrastat amb la materialització comercial i el `CourseCommercialReceiptScope` canònic. Una F1 d'una fracció no es considera el preu complet, encara que sigui l'única factura emesa. El pla fiscal/econòmic multifracció continua pendent.

S'ha corregit el guard compartit que descartava el fingerprint d'origen aprovat en normalitzar la classificació, abans de la comprovació estricta sota lock d'UC-005. No s'ha creat un altre classificador ni un altre emissor fiscal, ni s'ha decidit automàticament cap R1/R3/R4.

**Última regressió local: 7 runners / 319 afirmacions / 0 errors**, que substitueixen les 306 del primer lot, sense sumar-les. Els 19 PHP del delta inicial i el JS havien passat sintaxi; els 3 PHP de l'addenda i la nova dependència intacta també s'han comprovat. Són contractes amb dobles PDO/serveis i HTTP loopback de rutes desactivades, no MySQL/E2E. El test del guard ha requerit un substitut local de `mb_strlen` perquè el contenidor no té mbstring; no es publica aquest substitut ni s'acredita l'extensió nativa. [Evidència inicial i 21 blobs](../../05-proves-i-evidencies/UC-090/2026-10-27-fiscal-workflow-local.json) · [Evidència final i 3 blobs substituïts](../../05-proves-i-evidencies/UC-090/2026-10-27-full-contract-fiscal-guard.json).

## Mancances de codi que continuen obertes

| Bloc | Estat real |
|---|---|
| Concessió comercial | Existeix el circuit F1 simple; històric no acumulable i abast multifactura/compartit pendents. |
| P0-B, enllaços WEB/PAY | Falta consolidar i comprovar tots els productors CURS/PACK/GRUP amb els guards canònics actuals. |
| P0-C, dret econòmic | Falta la conciliació liquidable després de la correcció, per lots/pagador i N:M, sense atribuir el preu complet d'un curs a una factura parcial. |
| P0-D, fiscalitat | Nou recorregut executable F1 simple i contracte complet; classificació sempre humana UC-074. Multifactura/compartit, validació fiscal i integració amb dependències actuals continuen pendents. |
| P0-E, client i diners | Falta el canal autenticat del pagador/representant, font privada del consentiment, executors canònics connectats i recuperació integral. |
| Notificacions | Outbox i control d'intent/ACK existents; no equivalen a un dispatcher SMTP amb fonts operatives de destinatari i proveïdor. |

Les proves MySQL, concurrència real, HTTP autenticat al hosting, desplegament, configuració i activació es gestionen separadament de les mancances de codi. No substituir aquestes mancances per un estat «pendent només de proves».

## Fonts i històric

La [decisió acordada DEC-UC090-POSTPAY-CUSTOMER-CHOICE-2026-10-24-01](../../../00-control/01-governanca/DEC-UC090-POSTPAY-CUSTOMER-CHOICE-2026-10-24-01.md) continua vigent: preguntar al pagador legítim entre devolució i saldo només quan hi ha superàvit real; cap elecció per defecte ni REFUND sense sortida externa confirmada.

- [Dossier 27: preu complet del contracte i F1 parcial](27-contrast-preu-contracte-i-fraccions-2026-10-27.md).
- [Dossier 26: connexió fiscal, pantalla i recuperació](26-circuit-fiscal-canonic-recuperable-2026-10-27.md).
- [Dossier 25: intent únic i ACK de notificació](25-notificacio-unic-intent-ack-2026-10-27.md).
- [Dossier 24: outbox i coordinació atòmica](24-outbox-transaccional-eleccio-i-resultat-2026-10-27.md).
- [README anterior íntegre, amb tots els dossiers i estats històrics](README-historic-2026-10-27.md). Conservat byte-a-byte, blob `ab1e8d33036896343197ad727c0eeac4ba1f1463`; les seves afirmacions de vies absents són fotografies dels talls antics, no l'estat d'aquest tall.
