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

## Continuació del 27/10 · devolució confirmada externament

Nou [dossier 31 — evidència bancària Ed25519 i liquidació UC028](31-refund-extern-signat-liquidacio-2026-10-27.md). Aquest tram **no dona ordres al banc**: únicament importa un comprovant de sortida real signat per un col·lector independent, amb consentiment REFUND previ i mateixa matrícula, import, factura i pagador. Un CLI privat DEV importa l'ACK, i l'API interna HMAC + pantalla de Secretaria poden previsualitzar i confirmar el registre UC028, REFUND_EXIT, procedència, certificat terminal i notificació dins una transacció. La recuperació usa el mateix UUID de la confirmació externa, sense tornar a registrar moviment.

S'ha incorporat sense modificar-lo el `CreditCreationSourceResolver.php` canònic de main (blob `73031e6845221656d0966ed57c1bf6110f6c7249`) perquè la branca el cridava però no el contenia. El nou codi conserva l'àmbit **F1 únic del preu complet i titular directe**. La migració 000103, la nova acció de grant `UC090_SETTLE_REFUND`, els flags i la clau pública es troben preparats però no aplicats ni activats. El banc/col·lector extern encara requereix la seva font operativa i custòdia real.

Els tres nous tests de firma Ed25519, política HTTP i client HMAC estan **versionats però no executats** en aquesta sessió, ni es disposa de proves de registre/rollback amb MySQL8. No sumar-los als 35 PASS simulats de notificacions d'un tall anterior ni declarar verificació global.

## Continuació del 27/10 · regressió executable, hora bancària i identitat SMTP

La via de devolució ja converteix l'hora UTC del justificant bancari signat a `SIF_BUSINESS_TIMEZONE` abans del registre UC028, i la relectura verifica data/hora exacta, mètode i banc. `LateDiscountBankSettlementClock` està coberta per proves d'hivern/estiu, canvi d'hora i dates invàlides. `LateDiscountExternalRefundAttestation::locked()` s'ha contrastat amb PDO simulat incloent modificacions de signatura, capçalera, hash i cas.

S'ha eliminat un bloqueig d'execució SMTP: el lector canònic UC102 `ExternalDocumentPrincipalResolver` prohibeix la consulta dins la transacció. S'ha incorporat **sense canvis** des de main (SHA blob `3a44bec808bc626f5431b60bb4517d0bd47fe630`), s'identifica el principal fora de `BEGIN` i s'exigeix la mateixa identitat real **sota bloqueig abans del mandat**. El worker comprova el mandat actual abans de reclamar enviament; cap confiança en el resultat del preflight no bloquejat. La regressió inclou revocació/substitució i ordenació dels locks.

**Proves locals executades (6 runners, 117 PASS / 0 FAIL, PHP 8.4.24):** Ed25519 22, política HTTP refund 16, HMAC Intranet 16, zona horària 15, font bancària bloquejada 22, worker SMTP corregit 26. En cada test s'han fet coincidir els hashes locals amb els fitxers de la PR; sintaxi PHP comprovada dels fitxers recuperats. PDO i SMTP simulats en els seus contractes; **cap prova real MySQL8, HTTP interhost, banca ni SMTP de proveïdor**. No sumar aquest recompte als tests històrics de la mateixa UC com si fos una suite global única. Vegeu [dossier 31](31-refund-extern-signat-liquidacio-2026-10-27.md) i [dossier 30](30-notificacio-worker-2026-10-27.md).

## Continuació del 27/10 · tancament dels bypass genèrics de pagament

La [fitxa 32 — intents Redsys i enllaços genèrics](32-barrera-impagament-reintents-intents-enllacos-2026-10-27.md) integra el guard de revisió de descompte sobre els dos camins que abans el podien esquivar: `RedsysPaymentIntentService::create` quan es cridava directament amb `CURS` o `USOC_ALUMNE` (també sobre replays DS_ORDER) i `PaymentLinkService::issue/resolve` amb una revisió antiga de matrícula lligada a una altra operació. S'ha corregit l'ordre de bloquejos `FLOW → OPERATION → REVIEW → LINK`; un canvi de font de matrícula o d'identitat del token exigeix revisió.

Proves locals del nou codi amb PDO simulada: **19 + 22 = 41 PASS / 0 FAIL** dels dos helpers, amb font PHP i test **SHA idèntics a GitHub**. El runner d'integració de `PaymentLinkService` amb fake de repositoris s'ha publicat però **no executat**; no extrapolar les 41 comprovacions a una E2E. Sense MySQL 8, concurrència física, WEB HTTP ni Redsys real. Els guards no certifiquen el flux complet WEB/PAY, preus aprovats/denegats ni fraccionaments i grups fiscals.

## Mancances de codi que continuen obertes

| Bloc | Estat real |
|---|---|
| Concessió comercial | Existeix el circuit F1 simple; històric no acumulable i abast multifactura/compartit pendents. |
| P0-B, enllaços WEB/PAY | S’han incorporat fences al creador genèric CURS/USOC i a l’emissió/ús dels enllaços SIF; els guards especialitzats PACK/GRUP ja existeixen en branca. Encara cal conciliar els productors WEB/PAY i el `main` vigent, així com el preu congelat i l’acceptació quan un descompte és denegat. |
| P0-C, dret econòmic | Falta la conciliació liquidable després de la correcció, per lots/pagador i N:M, sense atribuir el preu complet d'un curs a una factura parcial. |
| P0-D, fiscalitat | Nou recorregut executable F1 simple i contracte complet; classificació sempre humana UC-074. Multifactura/compartit, validació fiscal i integració amb dependències actuals continuen pendents. |
| P0-E, client i diners | La tria autenticada, el saldo UC029 i el registre UC028 d’una devolució **ja confirmada externament amb firma independent** existeixen per al cas F1 directe; falten el col·lector bancari operatiu, altres fonts de pagador i els casos multiorigen/multipagador. |
| Notificacions | Worker SMTP, comprovació de mandat, plantilla, lot privat i ACK disponibles en branca amb flags OFF; cal completar reconciliació manual de resultats incerts, desplegament i proves amb proveïdor. |

Les proves MySQL, concurrència real, HTTP autenticat al hosting, desplegament, configuració i activació es gestionen separadament de les mancances de codi. No substituir aquestes mancances per un estat «pendent només de proves».

## Fonts i històric

La [decisió acordada DEC-UC090-POSTPAY-CUSTOMER-CHOICE-2026-10-24-01](../../../00-control/01-governanca/DEC-UC090-POSTPAY-CUSTOMER-CHOICE-2026-10-24-01.md) continua vigent: preguntar al pagador legítim entre devolució i saldo només quan hi ha superàvit real; cap elecció per defecte ni REFUND sense sortida externa confirmada.

- [Dossier 27: preu complet del contracte i F1 parcial](27-contrast-preu-contracte-i-fraccions-2026-10-27.md).
- [Dossier 26: connexió fiscal, pantalla i recuperació](26-circuit-fiscal-canonic-recuperable-2026-10-27.md).
- [Dossier 25: intent únic i ACK de notificació](25-notificacio-unic-intent-ack-2026-10-27.md).
- [Dossier 24: outbox i coordinació atòmica](24-outbox-transaccional-eleccio-i-resultat-2026-10-27.md).
- [README anterior íntegre, amb tots els dossiers i estats històrics](README-historic-2026-10-27.md). Conservat byte-a-byte, blob `ab1e8d33036896343197ad727c0eeac4ba1f1463`; les seves afirmacions de vies absents són fotografies dels talls antics, no l'estat d'aquest tall.
