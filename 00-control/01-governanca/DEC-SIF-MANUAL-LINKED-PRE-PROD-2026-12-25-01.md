# Terminal vinculat factura manual PRE/PROD — preparació sense activació

**Decisió expressa (25/12/2026):** «doncs acaba la implementació de tot el que queda pendent del terminal vinculat de factura manual per a PRE i PROD i integra-ho amb el main, mantenint el mode transitori i sense activar cap flag.»

Abast: adaptació del workspace vinculat, no emissor independent, no escriptura de configuració efectiva, migració física, cron, SMTP, prova amb diners, desplegament o canvi de mode. Els crons de consum preparats anteriorment no impliquen GO. Les autoritats fiscals i econòmiques originals continuen essent les úniques.

## Dependències i barreres
- PRE: pay-pre.prisma.cat / intranet-pre.prisma.cat; sif_pre / web_pre / intra_pre.
- PROD: pay.prisma.cat / intranet.prisma.cat; factures / gestio / intranet_prisma.
- Mestre SIF_TRANSITIONAL_MANUAL_WORKSPACE_{PRE|PROD}_ENABLED i flags específics per UC004_WRITE, UC023, LATER, COLLECTION, SHARED_COLLECTION, SHARED_FISCAL, HISTORICAL_RECEIPT, HISTORICAL_FISCAL, TPV, RECTIFICATION, MAIL, RECOVERY; tots 0 a les plantilles.
- L'escriptura requereix també PAYMENT_PROJECTION_FENCE i PAYMENT_PROJECTION_FENCE_QUALIFIED específics d'entorn, tots dos 0. La qualificació no és automàtica: revisar tots els escriptors WEB/INTRA/PAY, canvis/baixes/devolucions, Redsys i workers, i validar contenció de locks, rotació de connexions, transaccions, rollback i recuperació postcommit. La barrera de projecció conserva SIF.CURS i FLOW.
- HMAC, persona i rols vigents, ACL exacta del workspace, CSRF, origen, base física, UUID, evidències i permisos específics canònics. El gate de lectura anterior UC004 no equival al nou terminal d'escriptura. Sense alliberar els endpoints genèrics antics.
- PDF i reserva correu amb snapshot original sense QR/AEAT, consumidor amb gates SMTP/drenatge existents. No es pot reconstruir una factura o un cobrament a partir d'un estat desconegut.

## NO-GO operacional
Cal aplicar les migracions ja existents, verificar comptes SIF/WEB/intranet de lectura i escriptors separats, HMAC i ACL, entorn i configuració efectiva. Els permisos normalitzats que no coincideixen amb els rols actuals de la fila legacy no són acceptats per la nova frontera PAY: qualificar la sincronització RBAC abans de l'activació. Verificar E2E PRE amb MySQL 8 i dades aïllades, tots els casos originals, duplicats i concurrència, PDF sense QR, previsualització/enviament, recuperació i absència de remissió AEAT; després repetir preflight PROD sense executar operacions reals. L'activació de flags necessita decisió posterior.

La llista de claus privades d’Intranet canvia i, per tant, també canvia el digest de `IntranetIdentityEnvironment::sourceDigest()`. Cal recalcular-lo des de l'artefacte desplegat i aprovar-lo explícitament juntament amb els pins de sessió; no substituir automàticament cap pin existent. PROD amb fitxer privat requereix `SIF_ENV=production` ja fixat al procés.

## Validació local
- `php -l` de tots els PHP modificats i la prova matricial (PHP WASM; sense extensions MySQL/HTTP reals).
- `sif/tests/manual-linked-runtime-gates.php`: PRE, PROD, aïllament de scopes, mode transitori, lectura UC004 antiga, absència de context autenticat i DEV no promogut. PASS.
- Sense MySQL, servidor HTTP, Comvive, Redsys, SMTP o CI real: no constitueix acceptació funcional.
