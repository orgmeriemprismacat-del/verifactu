> **SUPERADA PER l'alta de DocumentDownloadId al manifest propi de #923** (18/10/2026): el bloqueig de publicació de la classe nova que s'explica a la fotografia següent ja està **resolt en codi de branca #923**. Commit `01d52399212a9d56b83f3d996964b490d5c7efcf`; manifest `03f541eb363713aba9e9f49191e1a2a9f2150d96`, una única alta i la classe `DocumentDownloadId.php` present. [Evidència de dues rutes PASS estàtic](https://github.com/orgmeriemprismacat-del/verifactu/blob/audit/uc036-document-boundary-20261015/documentacio/05-proves-i-evidencies/UC-036/2026-10-18-pay-manifest-document-id.json). El missatge de coordinació del manifest a #976 ha estat actualitzat per **evitar una segona implementació**. La fotografia inferior del manifest de main i de la #923 anterior al commit és històrica; **la correcció NO és encara a main** ni acredita FTP/CI/hosting.

# UC-078 — Matriu real de consolidació de dependències (18/10/2026)

**Objectiu:** completar el codi i integrar selectivament quatre PR propietàries, sense tractar revisions documentals com a verificacions d'entorn. **Main comparat:** `2d5d100555bb26e1e9e84a96ce5d5136bb31c919` (tall, cal revalidar abans del merge). **UC-078 candidata:** [#928](https://github.com/orgmeriemprismacat-del/verifactu/pull/928). No hi ha cap merge ni desplegament autoritzat.

## Estats independents per propietària

| PR | HEAD observat | Propietat i estat |
| --- | --- | --- |
| [#876](https://github.com/orgmeriemprismacat-del/verifactu/pull/876) · UC-007 | `c66b915bb428015c4d911475480b60a45ce53aec` | `PrivateDocumentStore`; bug de symlinks interns **CORREGIT EN BRANCA**. Blob `b07c8d0b7fc45966d037a384d6ce37fbcb5f462d`, 17/17 PASS locals, baseline 11 PASS / 6 FAIL |
| [#921](https://github.com/orgmeriemprismacat-del/verifactu/pull/921) · UC-055 | `03bbf3122e70276e4798b37efebd0df125d1c842` | `DocumentRepository` i `DocumentJobRepository`: metadades sense bytes buits, guards PDO / identitat de cua. DRAFT, proves pures prèvies de la seva PR, no merge |
| [#923](https://github.com/orgmeriemprismacat-del/verifactu/pull/923) · UC-036 | `89da293a85475745478a89480f20b5ac9ff4839b` | `DocumentDownloadId.php`, endpoint de descàrrega i HMAC; DRAFT, no merge. Bloqueig manifest de publicació |
| [#928](https://github.com/orgmeriemprismacat-del/verifactu/pull/928) · UC-078 | `57ef24a37c20391aa30176ce00542556a1cee656` | Worker, writer, renderer PDF/QR, recuperació, autorització/estats READY i regressions. DRAFT, no merge |

**Revisió de solapaments:** els noms dels fitxers modificats a les quatre PR són **disjunts dos a dos**, tant a `sif/src` com en documentació/workflows. Això elimina duplicació de fitxers i facilita la fusió selectiva, **però no acredita compatibilitat funcional conjunta ni prova que un merge real sobre el main futur no tindrà conflictes**. Els HEAD són una fotografia i s'han de tornar a verificar.

## Bloqueig concret de publicació descobert

`sif/config/pay-domain-deployment.json` és una **allowlist**. La ruta `src/Service/DocumentDownloadId.php` és nova a #923 però encara absent de `sifFiles` tant a `main@2d5d1005` com en les branques #923, #967 i #976 consultades. Si l'endpoint nou es desplega sense incorporar aquest path, no trobarà el parser estricte i la descàrrega fallarà.

**Propietat coordinada:** #923 manté el codi del parser; #976/#967 editen el manifest compartit. S'ha notificat aquesta entrada precisa al front de manifest [comentari #6244118307 de #976](https://github.com/orgmeriemprismacat-del/verifactu/pull/976#issuecomment-6244118307). **PENDENT de fix al manifest**, no copiar versions divergents de manifest a #928. Després, executar `uc036-pay-package` i la prova real de l'overlay.

## Ordre de consolidació, sense operacions d'entorn

1. Verificar la PR #876: blob, 17 PASS sense DB, protecció dels components symlink; marcar **CODI PROPI COMPLET EN BRANCA**, no declarar UC-007 sencera completada.
2. Verificar #921: guards PDO, document READY/ARCHIVED i cua; comprovar que els serveis `registerDocument/complete` mantenen la signatura consumida pel worker.
3. Verificar #923: parser strict `document_id`, signatura HMAC, mètode, replay i rol; incorporar la seva **única entrada** al manifest pel front propietari i conservar l'allowlist més recent.
4. Revalidar #928 després de les dependències amb els SHA finals: `InvoiceService::withPdfJob` (ja a main), recuperació bytes originals, no re-render, PDF `%%EOF` terminal, READY, òptica del PDF final per homolgació posterior.
5. Fer la integració coordinada només després d'autorització de merge. Les proves MySQL/HTTP/hosting, QR òptic i crash #696 segueixen portes d'entorn separades.

## Matriu de proves i honestedat d'estat

- **Execució real nova en aquest torn:** #876 `PrivateDocumentStore` exacte i runner nou exacte, PHP 8.4.24, **17/17 PASS**, sense DB; el blob original exacte fa **11 PASS / 6 FAIL**. [Dossier de la propietària](https://github.com/orgmeriemprismacat-del/verifactu/blob/audit/uc007-read-boundary-consolidation-20261014/documentacio/04-casos-us/UC-007/2026-10-18-custodia-symlink-uc078.md).
- **Proves prèvies:** mantenir els PASS versionats amb els seus SHA, no sumar-los com a execució de la matriu conjunta.
- **GitHub Actions:** PRs DRAFT i checks `unstable`; diversos jobs fallen abans de mostrar steps, no equivalen a FAIL de PHP. El nou workflow offline de #876 és font/CI preparada, no PASS acreditat del servidor GitHub.
- **NO EXECUTAT:** runner conjunt després d'integrar els quatre canvis, MySQL8/locks, HTTP/HMAC/ACL/revocació, SMTP/AEAT, host, QR llegit del PDF final, permisos físics, ni crash #696 ajornat.

**Estat:** #876 fixat/provat en branca; #921/#923/#928 encara pendents d'integració; manifest de DocumentDownloadId absent; cap merge, rebase forçat, deploy, FTP, DDL, flags o secrets.
