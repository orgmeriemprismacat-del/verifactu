# UC-055 · Generar, reintentar i custodiar documents fiscals

**Vigència actual (16/10/2026):** `main@ac7ca979e6e9019bf425f60054038c9f60a8b6d4`. Les correccions de metadades i de cua idempotent són **EN BRANCA #921**, sense merge; el circuit PDF és a `main` amb proves E2E sintètiques històriques, però UC-055 continua **PARCIAL / NO-GO d'entorn**.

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
