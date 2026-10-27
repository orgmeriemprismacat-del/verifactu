# UC-049 · Reconciliació selectiva amb main i bloquejos d'enviament (26/10/2026)

> **CODI INTEGRAT A LA BRANCA #1188, NO A MAIN.** Aquest tall no declara UC-049 implementada completament ni constitueix GO de desplegament.

## Rebase amb verificació completa d'arbres

`main@46da43261aa29de0360ac4d99bf7830c6a7c5e6a` havia avançat 89 commits respecte de la base de #1188. Els resultats abreujats de GitHub no mostraven totes les rutes; per això s'han comparat tres arbres Git complets, no truncats: base antiga (20.545 blobs), main nou (21.072) i UC-049 anterior (20.608).

Identificades 65 rutes pròpies UC-049 i una col·lisió amb el nou main: `sif/scripts/run-payment-notifications.php`. S'ha preservat el text nou de main sobre PACK/GRUP/REGAL/USOC **i** el comportament de DEV amb correu redirigit que pertany a la UC-049. L'antic HEAD s'ha arxivat a `archive/uc049-before-main-refresh-20261026-baad6644`.

Creat arbre `8b88428816effdb0adf33f276313ed6e2e886265` sobre el main nou i commit de consolidació `c243be64b266b201bd3b4ae88887064d876b7ac1` amb aquest main com a únic pare. Ref actualitzada amb lease contra el SHA antic. GitHub confirma **1 ahead / 0 behind / 65 paths** just després de reconciliar. Sense merge a main, sense FTP ni SMTP.

## Comprovació estructural executada

Tres contractes exactes CJS de la branca, interpretats amb V8 i sistema de lectura `fs/path` en memòria, retornen:
- Frontera documental/preflight: **37 PASS / 0 FAIL**.
- API PREVIEW HMAC: **22 PASS / 0 FAIL**.
- Auditoria fiscal PREVIEW: **27 PASS / 0 FAIL**.

**Total 86 PASS / 0 FAIL** estructurals, no Node natiu. No equivalen a executar la suite PHP/Node sencera ni MySQL/HTTP/SMTP de hosting. [Evidència](../../05-proves-i-evidencies/UC-049/2026-10-26-main-refresh-20261026.json).

## Bloquejos funcionals que no resol el rebase

En el compositor compartit actual `NotificationMailComposer`, la branca GROUP deixa `invoiceIds` buit però el tram compartit torna a afegir un `UUID_FACTURA` no buit de l'outbox. Falta el guard fiscal explícit de #1017. El compositor PACK pot adjuntar factures d'assignacions al correu comercial de matrícula sense acreditar el dret del mateix contacte a **cada PDF fiscal**; guard propietat #976.

Aquests dos blocs són **riscos estructurals**, no evidència d'enviaments incorrectes ja realitzats. No es duplica el compositor a #1188: cal integrar els fixes de les PR propietàries i provar-los de manera conjunta. UC-058 #969/#1020 continua propietària del transport SMTP, outbox i reintents.

El circuit propi UC-049 de comanda manual d'enviament o reenviament de factura encara necessita implementació i criteris de receptor basats en el snapshot fiscal; un dret de consulta FULL i `BILLING_EMAIL` coincident no són prova suficient del dret d'un tercer a rebre el PDF. La regla de DEV acordada és distinta: tots els missatges que *s'arribin a produir* a DEV s'adrecen a la bústia de proves privada, sense enviar als alumnes.

**Sense merge, DDL, FTP, flags ni SMTP real.**
