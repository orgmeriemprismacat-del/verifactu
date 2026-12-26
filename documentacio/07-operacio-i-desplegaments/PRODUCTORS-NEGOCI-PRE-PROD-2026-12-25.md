# Productors de negoci PRE i PROD (mode transitori)

Base #2238. Cap canvi al hosting ni al crontab. Cap activació. Cada prefix `SIF_TRANSITIONAL_<SCOPE>_PRE_ENABLED` o `..._PROD_ENABLED` és independent i val 0 als exemples. Cal que AEAT i QR siguin explícitament 0, i que el runtime i la BD real coincideixin.

| Scope | Productor / contracte | Dependència futura (no activada) |
|---|---|---|
| USOC | /api/usoc/manage.php secretary_validation_*, journal i outbox UC019 | ACL actual apartats de l'entorn; WEB writer restringit, model original, token separat UC019 per PROD |
| NOVICE | /api/novice-promotion/manage.php begin/project i SIF journal | Gate decisió + cutover qualificat, PROD gate addicional, WEB writer dedicat INTRA i notificació posterior al commit |
| DISCOUNT | UC116 custòdia/revisió, ACL INTRA independent | Arrel privada, autoritzacions/revisions, DDL i claus vigents |
| DISCOUNT_INTAKE | UC020b intake i preparació | DISCOUNT + polítiques privades i font WEB transaccional |
| DISCOUNT_PROJECTION | UC020b projecció, reconciliació i outbox | DISCOUNT + escriptor privat, hooks verificats i grant codes; no habilita cobrament |
| DISCOUNT_PAYMENT | Accés PAY amb decisions prèvies durables | Scope DISCOUNT o NOVICE + cutover CURS/Redsys; no crea pagament |
| MANUAL_UC004 | /api/factures/manual-workspace.php: UC004_WORKSPACE_PREVIEW, STATUS, RECENT | Només lectura signada de CURS individual impagat, no terminal |

PRE: pay-pre.prisma.cat, sif_pre/web_pre/intra_pre. PROD: pay.prisma.cat, factures/gestio/intranet_prisma. Cap ús de web PROD futur sense cutover. INTRA i PAY han d'estar configurats coherentment; el runtime privat no s'ha modificat. Els flags de cron segueixen separats de productors i SMTP.

## NO-GO del terminal vinculat

- ManualInvoiceWorkspaceAccess continua exigint sessió DEV i origen DEV; no inventar una sessió ni relaxar l'ACL.
- CONFIRM_WORKSPACE_UC004 al before-payment.php, UC023-first-manual-settlement.php, payments/register.php, altres emissors i TERMINAL_RELEASED segueixen tancats.
- TransitionalProjectionIngress i PendingRefundRegistration encara requereixen sessions DEV; adaptar i verificar tots els escriptors (PAY/WEB/INTRA, Redsys, transferència, recuperació i projecció) en el mateix mutex abans d'obrir writes.
- UC004 lectura no prova emissió. UC023, successius, històrics, imports multi-matrícula PACK/GRUP, TPV, rectificatives, documents i correu vinculat no qualificats. Cap canvi de crons necessaris ara.

## Validació a executar abans de qualsevol GO

- PHP WASM: lint de 33 PHP modificats/nous i 2 dependències PASS; `transitional-business-runtime-no-db.php` PASS (process aïllat, cap BD). Repetir amb PHP natiu i les suites existents.
- MySQL: identitat, privilegis mínims, InnoDB, columnes/migracions i absència de duplicats; verificació no destructiva primer.
- HTTP PRE: gates OFF retornen 503; entorn i host erronis, QR/AEAT 1, HMAC/ACL incorrectes, replays i destí de correu. Amb autorització separada, validar journals, ACK incert, doble clic, worker idempotent i correu PRE natural; mai activar PROD per fer una prova.
- Proves de concurrència i recuperació del terminal i verificació del desplegament FTP. Estat NV; no afirmar acceptació ni desplegament.
