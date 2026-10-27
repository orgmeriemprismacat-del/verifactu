# UC-090 — Descompte validat després de la compra

## Estat del tall 27/10/2026

**DESENVOLUPAMENT PENDENT global · PR #1295 DRAFT · no integrada a main ni desplegada.** L'ordre de completar el desenvolupament no es converteix en certificat de completitud mentre faltin vies de codi. Els flags continuen OFF.

El [dossier 26 — circuit fiscal canònic i recuperació](26-circuit-fiscal-canonic-recuperable-2026-10-27.md) connecta una concessió comercial UC-090 existent amb un esdeveniment humà UC-074 real i el comandament UC-005. Inclou pantalla de Secretaria, sessió/CSRF/rol fiscal independent, client HMAC, endpoint DEV, previsualització vinculada, confirmació amb import exacte i recuperació del resultat canònic sense reemetre després d'un ACK perdut.

L'[addenda 27 — contracte complet i factura parcial](27-contrast-preu-contracte-i-fraccions-2026-10-27.md) precisa i protegeix l'abast: **una F1 original d'una sola línia que cobreix el preu complet congelat del curs**, contrastat amb la materialització comercial i el `CourseCommercialReceiptScope` canònic. Una F1 d'una fracció no es considera el preu complet, encara que sigui l'única factura emesa. El pla fiscal/econòmic multifracció continua pendent.

S'ha corregit el guard compartit que descartava el fingerprint d'origen aprovat en normalitzar la classificació, abans de la comprovació estricta sota lock d'UC-005. No s'ha creat un altre classificador ni un altre emissor fiscal, ni s'ha decidit automàticament cap R1/R3/R4.

**Última regressió local: 7 runners / 319 afirmacions / 0 errors**, que substitueixen les 306 del primer lot, sense sumar-les. Els 19 PHP del delta inicial i el JS havien passat sintaxi; els 3 PHP de l'addenda i la nova dependència intacta també s'han comprovat. Són contractes amb dobles PDO/serveis i HTTP loopback de rutes desactivades, no MySQL/E2E. El test del guard ha requerit un substitut local de `mb_strlen` perquè el contenidor no té mbstring; no es publica aquest substitut ni s'acredita l'extensió nativa. [Evidència inicial i 21 blobs](../../05-proves-i-evidencies/UC-090/2026-10-27-fiscal-workflow-local.json) · [Evidència final i 3 blobs substituïts](../../05-proves-i-evidencies/UC-090/2026-10-27-full-contract-fiscal-guard.json).

## Continuació del 27/10 · pagador, saldo i notificacions reals en DEV

La branca conté ja la resposta del pagador/representant autenticat a través del campus, consentiment privat vinculat a l'expedient, un executor UC-029 de saldo amb idempotència i certificat/outbox, i la nova ruta SMTP privada, documentalment separada de l'elecció. **No atribuir aquestes vies a main fins a merge.**

[Expedient de resposta del pagador i outbox](29-tria-pagador-i-outbox-2026-10-27.md) · [Worker SMTP i CLI privat](30-notificacio-worker-2026-10-27.md).

El worker SMTP exigeix prova privada, mandat i titularitat actuals; commita SENDING abans de SMTP i una acceptació confirmada abans de SENT. Si la resposta del proveïdor és ambigua, **no hi ha reenviament automàtic**. CLI `sif/scripts/process-uc090-notifications.php` exclusivament a DEV, amb dos flags explícits per a l'enviament, i redirecció de tots els destinataris a la bústia de proves.

**Evidència nova del sublot SMTP**: PHP CLI 8.4.24, 24 comprovacions del worker + 11 del batch = **35 PASS / 0 FAIL**, amb PDO i transport simulats. 6 fitxers PHP nous o canviats passen sintaxi; blobs de GitHub contrastats. Aquest recompte no s'afegeix a proves antigues com si fos una única suite E2E. MySQL8, SMTP real, concurrència, banc i hosting segueixen ajornats.

**Encara queden mancances de codi reals**, no sols proves: REFUND canònic amb banc confirmat i expedient de retorn, casos de fraccions/multifactura/multipagador, conciliació de dependències UC074/UC005 i totes les portes WEB/PAY al main vigent. No hi ha autorització de cutover ni fusió a main.

## Mancances de codi que continuen obertes

| Bloc | Estat real |
|---|---|
| Concessió comercial | Existeix el circuit F1 simple; històric no acumulable i abast multifactura/compartit pendents. |
| P0-B, enllaços WEB/PAY | Falta consolidar i comprovar tots els productors CURS/PACK/GRUP amb els guards canònics actuals. |
| P0-C, dret econòmic | Falta la conciliació liquidable després de la correcció, per lots/pagador i N:M, sense atribuir el preu complet d'un curs a una factura parcial. |
| P0-D, fiscalitat | Nou recorregut executable F1 simple i contracte complet; classificació sempre humana UC-074. Multifactura/compartit, validació fiscal i integració amb dependències actuals continuen pendents. |
| P0-E, client i diners | La tria autenticada i el saldo UC-029 per al cas directe F1 estan en branca; falta completar la devolució bancària confirmada i els casos multiorigen/multipagador. |
| Notificacions | Worker SMTP, comprovació de mandat, plantilla, lot privat i ACK disponibles en branca amb flags OFF; cal completar reconciliació manual de resultats incerts, desplegament i proves amb proveïdor. |

Les proves MySQL, concurrència real, HTTP autenticat al hosting, desplegament, configuració i activació es gestionen separadament de les mancances de codi. No substituir aquestes mancances per un estat «pendent només de proves».

## Fonts i històric

La [decisió acordada DEC-UC090-POSTPAY-CUSTOMER-CHOICE-2026-10-24-01](../../../00-control/01-governanca/DEC-UC090-POSTPAY-CUSTOMER-CHOICE-2026-10-24-01.md) continua vigent: preguntar al pagador legítim entre devolució i saldo només quan hi ha superàvit real; cap elecció per defecte ni REFUND sense sortida externa confirmada.

- [Dossier 27: preu complet del contracte i F1 parcial](27-contrast-preu-contracte-i-fraccions-2026-10-27.md).
- [Dossier 26: connexió fiscal, pantalla i recuperació](26-circuit-fiscal-canonic-recuperable-2026-10-27.md).
- [Dossier 25: intent únic i ACK de notificació](25-notificacio-unic-intent-ack-2026-10-27.md).
- [Dossier 24: outbox i coordinació atòmica](24-outbox-transaccional-eleccio-i-resultat-2026-10-27.md).
- [README anterior íntegre, amb tots els dossiers i estats històrics](README-historic-2026-10-27.md). Conservat byte-a-byte, blob `ab1e8d33036896343197ad727c0eeac4ba1f1463`; les seves afirmacions de vies absents són fotografies dels talls antics, no l'estat d'aquest tall.
