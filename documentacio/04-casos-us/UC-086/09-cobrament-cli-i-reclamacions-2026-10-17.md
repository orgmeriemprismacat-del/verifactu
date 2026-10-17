# UC-086 · Cobrament manual CLI i reclamacions: traça tipificada — 17/10/2026

**Estat:** dos adaptadors executable preparats a la mateixa PR #927, però no fusionats, verificats a MySQL ni desplegats. No es modifica original, codi-drive, secretes, flags ni migracions.

## Fonts i vigència

Main contrastat: eedccad53b4b5a67bbdd7dc786590c71ec746fcd. Head #927 de partida: 06404b1a137cdc5186c39e6e9ed6f7b10a2a1cbf. Fonts canòniques prèvies: process-manual-payment.php blob 42e261aba1aef7db24b3219e9d9956af23a0909e i process-claim-payment.php blob 3ee775d8b0101ac3940caeb2e6462a749885fe65. ManualPaymentService blob 361c45076ea80342b94e284cfd5c642227279aaa i ClaimPaymentService blob fde1f5a894b1570c70d4d1e07376a925b9f5ea33, amb els mètodes InTransaction existents. Governança: AGENTS, registre, protocol DEC-GOV-2026-10-11-01 i dossiers UC-086 00–08; cap aprovació fiscal/comercial nova.

**SUPERADA PER aquest increment** l'afirmació que aquestes dues vies CLI existents no tenien productor payment_action_event. Les altres vies CLI, portals i serveis conserven els seus pendents.

## Recorreguts i errors

- **Pagament manual**: l'script process-manual-payment.php manté parser monetari exacte, selectors i veto de SIF_ENV=production. Construeix context auditat CREATE, actor PROCESS sif-cli-manual-payment, rol SYSTEM, canal CLI i audit_scope CLI_MANUAL_PAYMENT. PaymentActionGateway::run escriu REQUESTED durable, executa ManualPaymentService::registerByUuidInTransaction o registerByNumVisibleInTransaction sobre la mateixa connexió i incorpora SUCCEEDED/REUSED al commit.
- **Reclamacions**: process-claim-payment.php preserva el contracte de ClaimPaymentService i les regles de reclamació. Construeix LINK_CLAIM_PAYMENT, actor PROCESS sif-cli-claim-payment, rol SYSTEM i audit_scope CLI_CLAIM_PAYMENT. La mateixa transacció inclou PaymentService::registerPaymentInTransaction i el terminal UC-086.
- **Identitat i privacitat**: actor, rol i canal són imposats pel procés, mai per bank reference, notes o created_by. El normalitzador PaymentAuditContextFactory vigent transforma etiquetes desconegudes a SIF_API; la font CLI explícita corregeix source_channel a CLI abans del registre. El changeset només inclou audit_scope i invoice_selector_type; no hi copia imports, notes ni payloads bancaris.
- **Fallades**: REQUESTED no persistent impedeix començar el pagament; error abans del commit produeix rollback més FAILED best effort; COMMIT físicament indeterminat preserva la incertesa sense nou CHARGE; error després del COMMIT confirmat no desfa el cobrament. Es mantenen sortides JSON i codis exit actuals.
- **Límit**: errors de parsing i usage() abans de la connexió no generen un event econòmic. No s'atribueix cobertura universal de denegacions anònimes, ni es canvia l'autenticació operativa de CLI.

## Classificació

| Ruta | Estat i procedència |
|---|---|
| sif/scripts/process-manual-payment.php | ADAPTAT des de main a #927; pendent integració |
| sif/scripts/process-claim-payment.php | ADAPTAT des de main a #927; pendent integració |
| sif/tests/run-uc086-cli-audit-boundary-static.php | NOU, contracte estructural, no prova de negoci |
| PaymentActionGateway / EventRepository / ContextFactory / TransactionRunner | Reutilitzats segons branca i main; no forks |
| original/ i codi-drive/ | INALTERATS; escriptures antigues no recuperades |

Els dos scripts i les dependències preexistents ja són a sif/config/pay-domain-deployment.json de main/#976. Continua NO-GO pels cinc fitxers UC-086 absents del manifest, propietat #976, segons dossier 07.

## Comprovacions

**Revisió estàtica executada contra els dos blobs de GitHub:** 10 PASS / 0 FAIL (gateway, dues vies InTransaction, actor i canal servidor, action i changeset acotats, protecció PROD). Es lliura runner PHP separat com a regressió estàtica, encara NO EXECUTAT. Sense php -l dels fitxers CLI complets, MySQL 8, transaccions reals, HTTP/HMAC, banca, E2E ni hosting; no presentar el recompte estàtic com a execució funcional.

Les comprovacions locals del gate transaccional (12 PASS aïllats i 4 PASS del runner) del dossier 08 són d'un increment diferent i se solapen funcionalment. No sumar-les com a proves E2E.

## Deutes de codi i recuperació

Altres CLI de refund/compensació/sync/migració tenen contracts propis i poden tenir fases o commits múltiples; no inserir wrappers sense contrast de locks, garanties de devolució i propietat de l'altra PR. Receptor Redsys #968, causalitat fraccions #929, baixes #908, USOC #1004, TPV #916 i release #976 continuen dependències de cobertura real. REQUESTED orfes exigeixen diagnòstic read-only i conciliació de pagaments, fons i evidència externa abans de qualsevol reintent.

**IMPLEMENTAT EN BRANCA / STATIC PASS / INTEGRACIÓ I ENTORN PENDENTS / UC-086 GLOBAL PARCIAL.** Sense merge, FTP, DDL, flags ni operacions bancàries.
