# UC-049 · Revalidació del main i enduriment de lectura privada (24/10/2026)

> **ESTAT: EN BRANCA / DRAFT / NO-GO**. Aquest annex amplia els dossiers 01–06 del 20/10/2026; no els esborra ni acredita un merge o un desplegament.

## 1. SHA, abast i propietaris

- **main verificat**: `62755589d449ea8ba2ce49a43f37bf2987e4bd74` (24/10/2026, inclou #1284). `AGENTS.md@8ece6077a291e927a528219a3fc70a4564fadaef`.
- **PR #1188**: `audit/uc049-mail-boundary-20261020`, inicialment `e4f9d8a2602006ed3e6ec63a17cfc26a7cb6fa19`, OPEN/DRAFT/no merge; base comuna `0e2d556e8c12c67d9f3e128f37069dbf1ea2de54`. En la consulta del 24/10: **1 commit ahead / 314 behind** abans d'aquest annex. Els commits addicionals no rebasen ni integren main.
- **Correccions d'aquesta continuació**: `a62fcdc73ae42c7e039b66b7c13a3d6e89ea22ae` (servei), `51ca58d40365089327284f4d5ff93da85e6bf8c0` (runner PHP), `124bb54e9bd26b2df070770b76c4ec81cfab176e` (regressió estructural). Verificar HEAD abans d'una eventual integració.
- **Dependències**: #1017 i #976 GRUP/worker/manifest continuen OPEN/DRAFT; #969 i #1020 UC-058 continuen OPEN/DRAFT; #915 Secretaria i #1167 notes SAVE_SEND són altres fronts. **#1170 i #1177 sí fusionades** (PDF/QR i lectura); **#1284 sí fusionada** (estat typed de notificació UC-023/058). **#1084** continua OPEN/DRAFT. Les afirmacions antigues sobre aquestes PR queden **SUPERADES PER aquest estat quan difereixin**, només per al tall esmentat.
- Fonts de governança llegides: `00-control/01-governanca/registre-decisions.md@b32c36bf4fa5aa77fd99dc1319b7717d26b953a3`, protocol de decisions, fitxa UC-049 històrica i dossiers 01–06. No consta una nova aprovació per activar PREVIEW, triar receptor fiscal o habilitar SMTP general.

## 2. Recorregut real i límit del cas

1. **Producció del fet**: CHARGE/ISSUED/reclamació autoritativa; CURS/PACK/GRUP/REGAL/UC-012 tenen productors propis. No fer de l'UC-049 un segon emissor de factura ni un SMTP genèric.
2. **Outbox**: `NotificationOutboxRepository.php@40e45329e0ce462b345871d7519d4a52abc56282`; idempotència, plantilla i receptor congelat. Consumidors diferenciats CURS i PACK/GRUP/REGAL. `NotificationOutboxDeliveryService.php@288e0e4a83b13786261e93434dfe1112640f06b3` executa claim i attempts; `SENDING` ambigu no s'ha de reenviar automàticament.
3. **PDF fiscal**: `factura_documents` READY/ARCHIVED, ALTA immutable comprovada, bytes de custòdia privada i SHA-256. `InvoiceDocumentSnapshotRepository.php@13c02c6ef3b00d6a3868dee6c5094f0974702d7d` verifica hash fiscal/frozen; no recrear PDFs des de dades vives. Les PR fusionades #1170/#1177 són peces documentals reals de main.
4. **API UC-049 (encara només en #1188)**: `POST /api/notifications/uc049-preview.php`, HMAC, rol FULL, `request_id`, flag OFF per defecte i només DEV/TEST; PRE/PROD sempre indisponible. Entrada `document_id`; retorna **REVIEW_REQUIRED**, `recipient_authorization=NOT_PROVEN`, `send_allowed=false`, `outbox_queued=false`. No es lliura PDF, URL, token, email, SMTP ni cap document a un receptor.
5. **Auditoria**: `Uc049PreviewAuditService.php@72863b0945f2e29d496742bf4dbce061ae9a6fec` append `PREVIEW/REQUESTED` abans d'obrir bytes, i `ALLOWED/DENIED/FAILED` després; el segon INSERT fallit impedeix resposta positiva. `ALLOWED` significa lectura tècnica interna, **no** enviament autoritzat.
6. **Recuperació**: SHA invàlid, estat no publicat, ACL denegada, manca de factura/document o error de custòdia no es converteixen en via legacy. Un `REQUESTED` sense terminal és ambigu i requereix inspecció; el diagnòstic SQL de la PR és **només SELECT**, no s'ha executat. Si SMTP accepta però falla l'ACK, mantenir `SENDING` i conciliar manualment des de UC-058.

## 3. Correcció funcional feta sense competir amb altres PR

**Defecte verificat en el blob anterior** `Uc049PreviewAuditService.php@8e5b846d83482b28d40ccc0ecc774ca66f3b4e17`: el `HASH_FITXER` inicial s'avaluava després de la crida a l'inspector; un SHA-256 malformat podia provocar la lectura privada abans de fallar com a `409`. No hi havia enviament, però la lectura innecessària era evitable.

**Adaptació publicada**: després de registrar durablement `REQUESTED`, i dins el `try` auditable, es valida primer el SHA inicial. Si és invàlid, es genera conflicte, es registra `FAILED/DOCUMENT_CONFLICT` i **no** es crida a la inspecció/lectura privada. Es conserva la resta del comportament, sense canviar l'esquema ni el compositor.

**Regressió**: `sif/tests/run-uc049-preview-audit-no-db.php@f99a08f5d06fec6f87622c208ff557bf7aaaaed6` ara comprova que el callback de lectura no s'invoca; `sif/tests/Contract/uc049-preview-audit-boundary-no-db.cjs@1b9c76282a8e0ad5d2547357ea339354fd494e1d` comprova l'ordre. No s'atribueix cap PASS de PHP o Node per haver-ne escrit el test.

## 4. Inventari de consolidació main / codi-drive / original

| Fitxer o conjunt | SHA / evidència actual | Classificació |
| --- | --- | --- |
| `sif/src/Repository/NotificationOutboxRepository.php` | main `40e45329` | JA CONSOLIDAT; preservar |
| `sif/src/Service/NotificationOutboxDeliveryService.php` | main `288e0e4a` (**ha canviat** respecte del dossier antic `635a8767`) | JA CONSOLIDAT en main; revalidació UC-058 necessària |
| `sif/src/Service/NotificationMailComposer.php` | main `c8ad90a5` | JA CONSOLIDAT PARCIAL; guard GRUP pendent #1017 |
| `sif/src/Service/NotificationPhpMailerTransport.php` | main `85d7f8b3` | JA CONSOLIDAT per plantilles admeses |
| `sif/src/Service/Uc049PreviewAuditService.php` | main ABSENT; PR #1188 `72863b09` | ADAPTAT **EN BRANCA**, no integrat |
| `intranet/Intranet.php` | main `0d6b91ef`; drive `1c264f68`; original `80ad7ade` | PENDENT DETERMINAR per mètode; no substituir en bloc |
| `intranet/ajax/alumnes/sifDocument.php` | main `d25ced18`; drive `a3983004` | ADAPTAT; no revertir la frontera HMAC |
| `web/Mail.php` | main `4bf262cd`; drive `ffb50cc2` | ADAPTAT al canal WEB, no SMTP SIF |
| `web/Template.php` | main = drive `0ee8d5c0` | JA CONSOLIDAT WEB; no autoritza una plantilla fiscal |
| `intranet/MailSMTPComvive.php` llegat | main absent; drive/original existeixen al dossier 01 | SUBSTITUÏT com a patró fiscal SIF; no promocionar ni deduir que tots els consumidors ja s'han migrat |

**Regla d'interpretació**: hashes diferents no impliquen un defecte. Només s'han aprofundit els mètodes i el recorregut pertinents; no es declara comparació semàntica exhaustiva del fitxer monolític `Intranet.php`. `codi-drive/` i `original/` són intactes.

## 5. Bloquejos i responsables

| GAP | Fitxer / front | Criteri verificable |
| --- | --- | --- |
| G1 · possible adjunt indegut GRUP | `NotificationMailComposer.php` #1017/#976: `invoiceIds=[]` per GRUP però `$row['UUID_FACTURA']` s'afegeix al camí comú després | Bloquejar PDF de participant/receptor fiscal aliè; prova amb `UUID_FACTURA` espuri; no atribuir exposició real sense evidència |
| G2 · autorització del destinatari fiscal | UC-049, **decisió pendent** | Política per alumne/empresa/representant/GRUP, registre verificable i permisos servidor 403/409 |
| G3 · productor manual de factura/document/avís | UC-049, no existeix API general aprovada | Definir plantilles, preview, modal/pantalla i contracte amb outbox UC-058 abans d'implementar un productor nou |
| G4 · motor de lliurament i recuperació | UC-058 #969/#1020; notes SAVE_SEND i Secretaria altres fronts | Proves reals de claim, idempotència, revalidació, retry pre-SMTP, acceptació amb ACK ambigu; no duplicar |
| G5 · paquet PAY | `sif/config/pay-domain-deployment.json@efda9d2ec98f4b2ac31b2f394b6a27fe24225315`, propietari transversal #976 | Encara sense declaració de paths UC049; fer rebase/reconciliació prèvia, preflight de tots els components al manifest |
| G6 · conciliació codi | PR #1188 desfasada **314 commits** respecte del main consultat abans d'aquesta actualització | Reconciliar les dependències integrades després del punt comú i refer els tests sobre el HEAD reconciliat, **sense merge no autoritzat** |

## 6. Proves i entorn: estats que no s'han de barrejar

- **REVISIÓ ESTÀTICA EXECUTADA aquest 24/10**: 7 comprovacions sobre blobs exactes del servei, runner i contracte de la PR, **7 PASS / 0 FAIL**. Confirmen l'ordre REQUESTED → SHA → lectura → terminal, camí FAILED, regressió present i absència d'importacions SMTP en l'auditoria. No executen bytecode PHP ni el script Node natiu.
- **EVIDÈNCIA VERSIONADA DEL 24/10**: [7 controls estructurals + diferència del blob previ](../../05-proves-i-evidencies/UC-049/2026-10-24-preview-guard-static.json). S'ha verificat que el guard absent a `8e5b846d` és present abans de la lectura a `72863b09`; això no és un PHP PASS.
- **CLI de QA separat**: `sif/scripts/inspect-uc049-invoice-email.php` (només DEV/TEST i flag propi OFF per defecte) invoca l'inspector directament i no el `Uc049PreviewAuditService` de l'HTTP signat. Això és un **límit de traça de QA**: no atribuir-li un `fiscal_document_access/PREVIEW` durable ni activar-lo per tractar dades reals sense revisar aquesta frontera. No és cap canal SMTP ni prova de receptor autoritzat.
- **HISTÒRIC D'ALTRES SHA (20/10)**: 48 PASS PHP en smoke aïllat, 27+17 PHP/20 Node en proves d'entrada/HTTP, 41 PHP de nucli i 20 controls estructurals en fases diferents. No sumar-los com una nova suite completa ni atribuir-los al HEAD actual.
- **NO EXECUTAT AQUEST 24/10**: runner PHP i Node natius, checkout PHP complet, MySQL 8, HMAC real/TTL/replay, fitxer PDF/QR real, conciliació de `fiscal_document_access`, SMTP/QA, navegadors, CI efectiva, manifest/hosting, escriptures d'entorn i acceptació E2E. Els ajornaments expressos es mantenen.
- **No es permet**: DDL, flags, FTP, merge, deploy, correus externs, escriure dades fiscals de TEST/DEV/PRE/PROD ni canviar `original/` o `codi-drive/` sense autorització específica.

**Conclusió**: correcció puntual de lectura privada **IMPLEMENTADA EN BRANCA**, però UC-049 **NO COMPLETA**. Previsualització és un subflux; destinatari, correu efectiu, integració amb UC-058, manifest i proves d'entorn segueixen NO-GO.
