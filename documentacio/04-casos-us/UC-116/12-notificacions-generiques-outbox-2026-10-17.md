# UC-116 · Encua i lliurament privat de notificacions (17/10/2026)

**Estat: DRAFT / NO-GO, només en branca.** Apilat sobre #1049 (dependent de #972 i #958). Main inicial d'aquesta continuació e3d5c96187f775ad2e154fab5a8975ff9ccbfcda. No s'ha executat SMTP, migració, flags, cron, FTP o desplegament.

## Regla i decisió

AGENTS.md, protocol i registre DEC-GOV, fitxa UC-116 v2.2 i dossiers 07/09/11 revisats; la resolució és MANUAL, no cobrar descompte pendent i conservar matrícula després de denegació. Un correu **mai** pot contenir justificant, diagnòstic, categoria sensible de descompte, rutes privades ni un enllaç bearer. Aquesta implementació **SUPERÀ el pendent de codi de preparació de notificació genèrica** dels dossiers anteriors, però no constitueix prova SMTP en hosting ni lliurament a alumnat. No afecta fiscalitat, dret, imports o retenció.

## Recorregut executable

1. DiscountEvidenceDecisionNotificationPlan genera intenció estable per matrícula, no per nou requestId, amb plantilla UC116_DECISION_APPROVED_ALUMNE o UC116_DECISION_REJECTED_ALUMNE. Només desa en notification_outbox SHA-256 del destinatari, ID_INSC/IDPAG, decisió i hint genèric del portal. No desa email en clar, fitxers, causes, URL o contrasenyes. El payload és immutable fins i tot si la persona accepta l'oferta posteriorment.
2. DiscountEvidenceDecisionNotificationService::enqueueCommitted inspecciona sota transacció SIF el work REVIEW projectat i WEB.inscripcions i discount_documentary_projection. Revalida inscripció, subjecte pseudonimitzat, categoria, curs/edició, actor de revisió emès a la traça i estat coherent; només llavors escriu una notificació PENDING mitjançant el NotificationOutboxRepository canònic, amb comparació estricta en replays.
3. CLI sif/scripts/queue-uc116-decision-notifications.php, dry-run per defecte. L'aplicació requereix --apply, SIF_ENV development/test/preproduction i SIF_UC116_NOTICE_QUEUE_ENABLED=1 (no activat). WEB s'obre amb el lector habitual per SELECT. El resultat informa només recomptes agregats, sense IDs personals en logs.
4. DiscountEvidenceDecisionNotificationSource torna a revisar la fila notification_outbox i les fonts WEB/SIF abans de qualsevol SMTP; comprova hashes, IDs, estat/decisió, contingut exactament igual al pla i cap camp extra. Si l'adreça WEB ha canviat, el SHA deixa de coincidir i es bloqueja.
5. CLI sif/scripts/process-uc116-decision-notifications.php, dry-run per defecte, **només DEV**; --send necessita SIF_UC116_NOTICE_SMTP_DEV_ENABLED=1, credencials SMTP fora Git i SIF_DEV_SMTP_TEST_RECIPIENT de QA. Verifica databases sif_dev/web_dev i origen abans de NotificationOutboxDeliveryService::claim. Torna a validar l'origen després del claim i abans de PHPMailer. Cos i assumpte fixos sense causa/document/quantitat; cap URL de token. Si el provider SMTP pot haver acceptat un correu però retorna error, manté SENDING i exigeix reconciliació humana; no reintenta automàticament. Un FAILED o SENT és terminal. **SENT significa QA, no enviament a la persona real.**

## Proves i límits

Fitxers de prova nous:
- sif/tests/run-uc116-decision-notification-plan-pure.php: aprovació/denegació, correu en hash, replays estables i entrades malformades.
- sif/tests/run-uc116-decision-notification-fakepdo.php: fa servir el NotificationOutboxRepository real amb PDO sintètic, comprova que no es duplica la mateixa decisió, rebutja adreça canviada o camp privat injectat i accepta transició posterior d'oferta.
- .github/workflows/uc116-documentary-notices-offline.yml: lint PHP, proves pures i rebuig d'arguments CLI.

**No declarar tests publicats com PASS fins a disposar de sortida reproduïble del HEAD.** NO EXECUTAT: SMTP/HTTPS/BD MySQL real, worker en hosting, entrega a alumnat, CSRF/cookies, E2E, recuperació del proveïdor SMTP, DEV/PRE/PROD. No s'ha programat cron ni enviat cap correu.

## Configuració i separació

Requereix SIF_ENV development/test/preproduction per encuar; SIF_UC116_NOTICE_QUEUE_ENABLED i, per SMTP QA només development, SIF_UC116_NOTICE_SMTP_DEV_ENABLED, SIF_DEV_SMTP_TEST_RECIPIENT i SIF_SMTP_HOST/PORT/USERNAME/PASSWORD/FROM_EMAIL/ENCRYPTION. Credencials de SIF i WEB fora de Git. Cap valor activat o migració executada.

## Dependències i NO-GO

#950/#963 tenen el JS de càrrega i ruta legacy; #996 doble bloqueig WEB+SIF de cobrament; #1062 Secretaria documental; #1066 acceptació d'oferta al portal; #1029 diagnòstic orfes/versions. Cal compondre-les, revalidar migracions, migrar amb autorització, provisionar grants, retenció i dates de final de mes, menú portal, actualitzar manifests de release, i fer E2E quan s'autoritzi. En un SMTP productiu futur cal política de destinataris i aprovació; aquest worker deliberadament no envia a un destinatari real. **Cap merge, deploy, FTP, flags, cron, dades reals o originals/legacy modificats.**
