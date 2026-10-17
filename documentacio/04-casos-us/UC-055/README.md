# UC-055 · Generar, reintentar i custodiar documents fiscals

**Vigència revisada (16/10/2026):** `main@d86dbe48e24dc3156296b071f99cc0354ad4f418` (l'anterior tall `ac7ca979e6e9019bf425f60054038c9f60a8b6d4` es conserva al dossier). Les correccions de metadades i de cua idempotent són **EN BRANCA #921**, sense merge; el circuit PDF és a `main` amb proves E2E sintètiques històriques, però UC-055 continua **PARCIAL / NO-GO d'entorn**.

**Tall inicial conservat:** auditoria del 15/10/2026 sobre `main@6f72def5b5b638e0582733a174190da7717bd9c6`.

- [Auditoria de codi, recorregut, comparació original/codi-drive, decisions i proves](00-auditoria-consolidacio-2026-10-15.md).
- Fitxa funcional històrica: [uc-055.md](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-055.md).
- UML històric revalidat selectivament: [uc-055-custodiar-reintentar-documents.md](../../../documentacio-pendent-validacio/07-uml-integrat/uc-055-custodiar-reintentar-documents.md).
- Decisions vigents: [cua PDF transversal](../../../00-control/01-governanca/DECISIO-PDF-EMISSIO-TRANSVERSAL-2026-10-12.md), [recuperació immutable](../../../00-control/01-governanca/DECISIO-RECUPERACIO-PDF-IMMUTABLE-2026-10-12.md), [lectura real del QR final](../../../00-control/01-governanca/DEC-PDF-QR-FINAL-2026-10-12.md).

L'històric es conserva. Les seves etiquetes de disseny que afirmaven que el worker, el renderer o la descàrrega no existien estan **SUPERADES PER** la inspecció dels components integrats a main; els gates de MySQL/hosting i els circuits XML/QR continuen pendents de verificació.

## Revisió del 16/10/2026

Vegeu **§6 del dossier** per la revalidació contra `main@16e9b300680c1b1f8705ab7a26aabe5f6165d6f8`, la reproducció local sobre blobs idèntics (**10/10 PASS** de la protecció de bytes buits; **FAIL esperat** amb el blob antic), l'estat real de CI (jobs sense passos acreditats), i l'evidència **E2E local sintètica del 14/10** ja present a main, datada al commit `c2d4ecb45e1ccb792bfec2708a0505dce76b59ba`. Aquesta última evidència no acredita l'estat del hosting ni substitueix una execució al SHA actual.

**Estat invariable:** codi corregit només a la #921; dependència de lectura #876 sense fusionar. UC-055 **PARCIAL / NO-GO**, sense merge, publicació web ni canvis d'entorn.

## Protecció SQL addicional — revisió 16/10/2026

El [dossier d'auditoria, §7](00-auditoria-consolidacio-2026-10-15.md) documenta una segona correcció **en la mateixa PR #921**: evitar un fals `READY` de metadades quan `PDO::prepare`/`execute` retornen `false`, o quan l'ID insertat és fals/zero. Els quatre errors s'han contrastat amb el blob anterior, i el runner aïllat passa **14/14** amb el nou codi (9 entrades buides, 1 positiva, 4 negatives SQL/ID). No és una prova MySQL real ni substitueix la verificació d'entorn.

La dependència **#876/UC-080** continua oberta i sense duplicació; el resultat del cas és **PARCIAL / NO-GO** fins validació de CI, integració i gates d'entorn.

## Cua documental fail-closed — 16/10/2026

S'ha reforçat **dins de #921** `DocumentJobRepository::ensurePending()` (consulta idempotent + INSERT + ID positiu) sense canviar schema, política fiscal, retries ni workers. La finalitat és no declarar `PENDING` quan PDO en mode no-throw ha retornat `false`. Amb el `ConnectionFactory` canònic (ERRMODE_EXCEPTION) és un reforç defensiu, no una incidència de producció observada.

- Codi en branca: `sif/src/Repository/DocumentJobRepository.php` (blob `de8cd18c2a8905068e5039a03d4ef43fa055f4dd`).
- Runner en branca: `sif/tests/run-uc055-document-queue-no-db.php` (blob `5d20fc090ddbfccb905575ea800c401744580efe`).
- **13/13 PASS local en el primer tall, ampliat després a 15/15** amb dos casos de `TransactionRunner` (rollback/commit simulats) i PDO simulat; **NO EXECUTAT** el runner contra el checkout GitHub íntegre, MySQL o hosting. Vegeu [dossier §8](00-auditoria-consolidacio-2026-10-15.md).
- Per repetir al checkout de la PR: `php sif/tests/run-uc055-document-queue-no-db.php` i `php sif/tests/run-uc055-document-metadata-no-db.php`. La suite general MySQL reinicialitza la BD de proves: no executar-la sense autorització i aïllament.

**Fronts separats, sense duplicació:** [#928](https://github.com/orgmeriemprismacat-del/verifactu/pull/928) writer/symlinks, [#977](https://github.com/orgmeriemprismacat-del/verifactu/pull/977) arrel privada del worker, [#876](https://github.com/orgmeriemprismacat-del/verifactu/pull/876) lectura/bytes buits, [#923](https://github.com/orgmeriemprismacat-del/verifactu/pull/923) ID de descàrrega i [#939](https://github.com/orgmeriemprismacat-del/verifactu/pull/939) integració documental intranet. Totes continuen essent dependències **en branca** a aquest tall, no funcionalitat automàticament integrada. La generació XML/QR tipada no s'ha activat sense regla executable aprovada.

## CI específica UC-055

La mateixa PR conté [`.github/workflows/uc055-document-boundaries.yml`](../../../.github/workflows/uc055-document-boundaries.yml), que configura PHP 8.4, lint i els dos runners sense DB (`14 + 15` casos). És un gate reproduïble **proposat en branca**; un workflow present no equival a un job efectivament executat, ni substitueix MySQL/hosting/descàrrega autoritzada.

**Ampliació i evidència:** [dossier §9](00-auditoria-consolidacio-2026-10-15.md) i [registre JSON local/CI](../../05-proves-i-evidencies/UC-055/2026-10-16-document-queue-no-db.json). Els 15 casos només s'han executat sobre el subconjunt de codi reproduït en local; la CI GitHub del workflow propi va informar `failure` amb **0 passos**, sense prova executada sobre el HEAD. UC-055 **PARCIAL / NO-GO**.

## Proves exactes de PHP — 16/10/2026

**Revalidació que supera la limitació de les proves de còpia selectiva dels apartats anteriors, sense esborrar-ne l'històric:** [dossier §11](00-auditoria-consolidacio-2026-10-15.md) i [evidència JSON completa](../../05-proves-i-evidencies/UC-055/2026-10-16-exact-php-runner-evidence.json). PHP 8.4.24, **8 fitxers amb blob SHA exacte verificat**, `php -l` **PASS**, runner de metadades **14/14 PASS** i runner de cua **15/15 PASS** (29/29), tots dos executats amb el codi complet publicat a #921 i PDO simulat. Dos controls negatius locals fallen com s'esperava en retirar guards, sense modificar GitHub.

Aquest PASS **no** cobreix MySQL8 real, locks concurrents, HTTP autenticat, custòdia i permisos reals, XML/QR standalone o desplegament; CI GitHub continua sense passos acreditats i la dependència #696 conserva l'ajornament exprés. Estat **UC-055 PARCIAL / NO-GO**.

## Contracte productor UC-004 → cua UC-055

La prova [`sif/tests/run-uc055-invoice-queue-no-db.php`](../../../sif/tests/run-uc055-invoice-queue-no-db.php) verifica el productor real `InvoiceBeforePaymentDocumentQueueService` amb el `DocumentJobRepository` corregit, la interfície i el `TransactionRunner` reals (blobs SHA exactes). **5/5 PASS** amb PHP 8.4.24 i PDO simulat: alta, replay, rollback en fallada de consulta, rollback en fallada d'INSERT i versió invàlida. Vegeu el [dossier §12](00-auditoria-consolidacio-2026-10-15.md) i [l'evidència JSON](../../05-proves-i-evidencies/UC-055/2026-10-16-producer-queue-contract.json).

Els tres runners de la PR acumulen **34/34 PASS locals sense BD** sobre les fonts PHP completes de GitHub; no són proves MySQL, ni E2E amb storage/HTTP/AEAT, ni execució de CI amb passos. La PR #921 continua *draft* i no fusionada; **UC-055 PARCIAL / NO-GO**.

## Tall vigent 16/10/2026 · identitat i formats

**Document acordat per al destinatari:** PDF fiscal amb QR incorporat. La decisió [DEC-UC078-FORMATS-2026-10-16-01](https://github.com/orgmeriemprismacat-del/verifactu/blob/707dba677d75cf4e948f6132f225fab05966f64f/00-control/01-governanca/DEC-UC078-FORMATS-2026-10-16.md) està **aprovada i versionada només a la PR #928**, encara no a `main`. L'XML de registre pertany al canal AEAT; Facturae/XML o PNG QR descarregables independentment queden fora d'aquest abast. **SUPERADA PER aquesta decisió en branca:** l'afirmació històrica que aprovar aquests formats independents bloqueja el lliurament del PDF+QR. Es preserven la resta dels requisits de custòdia i les proves d'entorn.

La [secció 13 del dossier](00-auditoria-consolidacio-2026-10-15.md) documenta el nou guard **en branca #921** de reutilització de `document_job`: valida factura/tipus/versió/clau, ID i UUID abans de donar un job existent per reutilitzat, en lectura inicial i recuperació de duplicat concurrent. La nova prova [`run-uc055-document-queue-no-db.php`](../../../sif/tests/run-uc055-document-queue-no-db.php) defineix **23 casos**, dels quals vuit són nous (7 de desajust, 1 d'`ERROR` terminal). En aquesta revisió només s'ha executat **una prova selectiva del guard: 8/8 PASS**; el runner complet de 23 encara figura **NO EXECUTAT**. Els 34/34 PASS anteriors es refereixen als blobs precedents, no al nou HEAD.

**Fronteres actuals:** #928 integra la correcció de la **#977, tancada sense merge**, i assumeix writer, worker i renderer. #876 i #939 comparteixen la correcció de lectura de documents buits; #923 controla els IDs de descàrrega. Cap d'aquestes dependències es declara fusionada. [Evidència JSON](../../05-proves-i-evidencies/UC-055/2026-10-16-idempotency-identity.json).

**Estat:** implementació addicional en PR #921, **UC-055 PARCIAL / NO-GO**, cap merge, desplegament, migració, FTP, flag ni prova física de caiguda #696.

## 17/10/2026 · 49 proves PHP exactes i codi defensiu completat a #921

**TALL VIGENT:** `main@1d8538ad50af6da47e3db4f64a36acf041528d50`. Les proves noves **SUPEREN** les limitacions de les notes històriques sobre execució selectiva o runner de 23 casos no executat. Aquestes notes es conserven per traçabilitat, però el resultat actual és **15/15 metadades + 29/29 cua + 5/5 productor = 49/49 PASS** amb PHP 8.4.24 i els **11 fitxers originals** de GitHub (hash Git i lint comprovats). Els dos controls negatius dels antics guards fallen com s'espera amb exit 255. [Dossier §14](00-auditoria-consolidacio-2026-10-15.md) · [Evidència estructurada](../../05-proves-i-evidencies/UC-055/2026-10-17-exact-php-49-pass.json).

Els dos repositoris rebutgen insercions amb ID fora de rang i errors SQL silenciosos; l'encolat comprova la identitat fiscal, la versió, l'estat i el UUID de la feina reutilitzada. La decisió de formats de #928 manté **PDF amb QR** com a artefacte del destinatari; XML AEAT continua separat, sense generar Facturae/PNG QR standalone.

**Estat lliurable:** codi propi #921 implementat i provat localment; **no fusionat ni desplegat**. Els components #928, #876/#939 i #923 encara s'han de consolidar coordinadament i comprovar sobre un entorn de proves real. Actions sense passos, MySQL, HTTP/HMAC/ACL, cron, hosting i crash #696 ajornat **no constitueixen PASS**. No confondre desenvolupament en PR amb UC global VERIFICADA.

## 17/10/2026 — candidata de consolidació conjunta (no publicada a main)

La [candidata tècnica de consolidació](15-candidata-documental-integrada-2026-10-17.md) integra **selectivament els blobs** de les PR #921 (metadades/cua), #928 (PDF+QR, writer i worker), #923 (IDs i endpoint de descàrrega) i #876 (lector privat) sobre un tall conegut de main. No copia les altres funcionalitats d'UC-007/001 ni restaura codi-drive/original. Inclou la decisió de formats aprovada a #928 i preserva el registre compartit de main, ampliant-lo sense substituir el seu històric.

**Estats independents:** codi existent a la candidata; proves originals per font històrica i nova prova local del lector privat **10/10 PASS**; proves de conjunt i MySQL/HTTP/hosting pendents de comprovació. **Sense merge, deploy ni dades operatives.** Aquest apartat actualitza l'estat transversal sense esborrar els talls històrics anteriors.
