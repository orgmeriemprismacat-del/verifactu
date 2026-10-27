# UC-049 · Fotografia històrica anterior al circuit fiscal complet

**HISTÒRIC, NO ÉS L’ESTAT VIGENT.** Còpia íntegra del README a `90944cbfc42cce298a3357034d88fcdcb003221f`, abans de la continuació del 27/10/2026. Les dates, recompte de proves, manca d’enviament i bloquejos genèrics de política descrits a sota corresponen als seus talls històrics.

**SUPERADA PER** [dossier 28](28-enviament-fiscal-confirmat-i-ui-2026-10-27.md) i [README vigent](README.md) pel que fa al circuit manual de factura al contacte fiscal confirmat, la interfície, els permisos, els manifests i les proves natives. La proposta de consentiment/titularitat universal de #1374 no es trasllada com a requisit nou a aquest circuit. Les comprovacions d’integritat documental i els controls per a tercers continuen vigents.

---

# UC-049 · Enviar factura, document o avís per correu

> **27/10 · Coherència de correu iniciat o acceptat:** [27 — PENDING/FAILED/CANCELLED no poden ocultar un intent SMTP SENDING/SENT](27-coherencia-intents-smtp-2026-10-27.md). Lector d'estat i cancel·lació QA ara fallen tancats davant intents contradictoris; cinc regressions addicionals escrites però no executades nativament en aquest HEAD. No s'ha autoritzat cap enviament real a destinataris externs ni superat el bloqueig #1374.

> **27/10 · Cancel·lar només avisos QA no enviats:** [26 — HMAC actor original, lock de cua i auditoria](26-cancelacio-qa-pendent-2026-10-27.md). Implementats servei, API privada DEV, bridge intranet amb CSRF, client signat, manifest i test de fake PDO. `PENDING → CANCELLED` o replay; `SENDING/SENT/FAILED` bloquejats, cap segon SMTP. **24/24 comprovacions estàtiques** sobre les fonts Git; runner PHP natiu i MySQL/HMAC E2E pendents. No habilita enviaments a clients reals ni resol la política pendent #1374.

> **27/10 · Integritat de PDF automàtic i SQL segur:** [25 — Custòdia canònica i errors de PDO](25-custodia-adjunts-i-errors-pdo-2026-10-27.md). PACK/REGAL llegeixen els PDF amb `PrivateDocumentStore::readVerified()`, amb control de symlinks i bytes; les consultes de factura, responsable GRUP i correu QA rebutgen errors `prepare/execute/fetch` silenciosos. Proves pures afegides i lints/runner declarats; **21/21 comprovacions estructurals de fonts exactes**, no suites natives executades. No s'ha activat correu a receptors reals ni canviat el contracte de #1374.

> **27/10 · Consulta d'estat de la comanda manual de DEV:** [24 — HMAC, actor original i prova persistent de l'acceptació SMTP](24-consulta-estat-enviament-qa-2026-10-27.md). Nou lector read-only de `notification_outbox` i `notification_delivery_attempt`, endpoint privat `uc049-status-dev.php`, client signat i bridge intranet amb sessió/CSRF. No reenviar un `SENDING`, no mostrar `SENT` sense ACK+provider ref. **31/31 PHP 8.4.24 local (PDO simulat) i 20/20 controls de font; no MySQL/HMAC/SMTP reals**. Sense merge, desplegament ni habilitació de destinataris reals. La UC global continua pendent de la política funcional d'autorització i del circuit general d'enviament.

> **27/10 · Rebase sense pèrdues després d'un avanç gran de main:** [23 — Reconciliació de 88 rutes i 3 solapaments](23-reconciliacio-main-2026-10-27.md). Preservat el HEAD antic com a `archive/uc049-before-main-reconcile-20261027-f7c647e5`; base `main@e9ef6ea38dc612a1b32ca40f6874dce5f9c0579c`, 85 rutes sense solapament i 3 compartides fusionades selectivament. Preservats els controls nous d'UUID i arguments del worker/CLI, i totes les entrades WEB del manifest. **No implica DESENVOLUPAMENT COMPLET de la UC**, ni fusió a main ni validació d'entorn.

> **27/10 · Guards fiscals PACK/REGAL i negativa GRUP:** [22 — Adjunts contra ALTA immutable, integració i proves](22-guard-adjunts-fiscals-2026-10-27.md). Les factures adjuntes ara requereixen que el destinatari comercial coincideixi amb el correu fiscal congelat i el receptor actual coherent amb ALTA; GRUP amb `UUID_FACTURA` s'atura abans dels adjunts. **30 PASS PHP local aïllat / 0 FAIL** + **20 PASS estructurals sobre blobs GitHub**; no són la suite completa ni MySQL/SMTP. Manifest PAY i regressions strict actualitzats. **DESENVOLUPAMENT COMPLET encara NO acreditat**, perquè el circuit de destinataris fiscals reals, les variants manuals i l'E2E continuen pendents. PR #1188 DRAFT sense merge ni deploy.

> **27/10 · Reforç de seguretat DEV QA:** [21 — Destinatari QA al compositor i BEGIN incert](21-enviament-qa-doble-desti-i-begin-2026-10-27.md). El compositor ja no posa mai el correu fiscal com a camp `to`: el missatge compost apunta a la bústia QA privada, i el transport UC-058 continua redirigint una segona vegada. La cua desfà qualsevol BEGIN ambigu. Regressions de codi afegides; execució PHP/Node nativa completa encara **NO EXECUTADA**. PR #1188 DRAFT, sense SMTP real, merge ni desplegament. La UC global continua **PARCIAL / NO-GO**.

> **27/10 · Control fiscal obligatori en tots els lectors:** [20 — Nom i NIF ALTA també sense UC-069](20-identitat-fiscal-alta-incondicional-2026-10-27.md). El CLI privat i els serveis que ometen el lector opcional d'històric ara comparen igualment el receptor mutable contra l'ALTA abans del PDF. Set regressions escrites; execució nativa completa pendent. Sense autorització d'enviament, merge o desplegament.

> **26/10 · Reconciliació real sobre main actual:** [19 — Main, runner compartit DEV i pendents d'enviament](19-main-reconciliacio-2026-10-26.md). Backup `archive/uc049-before-main-reconcile-20261026-fcb24050`, commit de reconciliació `43f0cf56`, 1 ahead / 0 behind inicial, 67 fitxers revisats. Runner de notificacions conserva la versió PACK/GRUP/REGAL/USOC de main i afegeix només redirecció DEV. Contractes estructurals exactes V8: **37+22+27 = 86 PASS / 0 FAIL**; no equival a PHP/Node natiu complet, enviament ni desplegament. **UC-049 encara PARCIAL, NO-GO d'enviament fiscal real a clients.**

> **26/10 · Reconciliació de main (nou tall):** [19 — Rebase selectiu i bloquejos reals d'enviament](19-reconciliacio-main-2026-10-26.md). 65 rutes pròpies UC-049 conservades sobre `main@46da43261aa2`; una col·lisió del worker de notificacions conciliada conservant també el comportament de DEV amb correu redirigit. Inicialment **1 ahead / 0 behind**, sense merge; 3 contractes estructurals V8 **86 PASS / 0 FAIL**, [evidència](../../05-proves-i-evidencies/UC-049/2026-10-26-main-refresh-20261026.json). La comanda manual d'enviament UC049 i els guards PACK/GRUP continuen pendents, **NO-GO funcional**.

> **26/10 · Continuació sobre main reconciliat:** [18 — UTF-8 i controls del resum de PREVIEW](18-utf8-resum-preview-2026-10-26.md). Afegides denegacions abans de l'auditoria `ALLOWED`; contracte estructural exacte V8 **31 PASS / 0 FAIL**. [Evidència SHA](../../05-proves-i-evidencies/UC-049/2026-10-26-preview-utf8-structural-v8.json). PHP natiu de la nova revisió **pendent**; mantenir PREVIEW/SMTP OFF, sense merge o deploy.

> **26/10 · Reconciliació i PREVIEW auditat:** [17 — Main actualitzat i validació estricta del resum de previsualització](17-reconciliacio-main-i-validacio-preview-2026-10-26.md). La PR #1188 es basa ara en `main@c9cea286`; antic estat `39ea793d` preservat a la branca `archive/uc049-before-main-refresh-20261026-39ea793d`. Nova classe `Uc049PreviewSummaryPolicy` que bloqueja `PREVIEW/ALLOWED` davant camps de resum malformats: **31 PASS / 0 FAIL PHP natiu** (més 15 de receptor fiscal reexecutats). Contractes estructurals V8 **84 PASS / 0 FAIL**. [Evidència per SHA](../../05-proves-i-evidencies/UC-049/2026-10-26-main-refresh-preview-policy-native.json). Suite completa 34 subprocessos i entorn sense executar; manifest PAY exigeix 8 rutes i segueix NO-GO. **Sense merge a main, SMTP, flags o deploy.**

> **26/10 — coherència del receptor fiscal amb l'ALTA:** [16 — Nom i NIF actuals comparats amb ALTA immutable](16-integritat-receptor-alta-php-natiu-2026-10-26.md). Guard executat abans del PDF i **15 PASS / 0 FAIL amb PHP 8.4.24 natiu** sobre fitxers SHA-idèntics als publicats. [Evidència](../../05-proves-i-evidencies/UC-049/2026-10-26-immutable-recipient-native-php.json). Contracte estructural del límit documental: **37 PASS / 0 FAIL** en V8. La suite offline completa preveu **31 subprocessos** i segueix sense executar-se sencera; l'enviament fiscal continua **NO-GO**. PR #1188 DRAFT, sense merge, flags, SMTP ni desplegament.

> **25/10 — execució PHP nativa acreditada:** [15 — 19 proves PHP sobre el lector UC-069](15-evidencia-prova-php-nativa-contacte-2026-10-25.md). Test `run-uc049-contact-evidence-pdo-no-db.php` versionat i executat amb **PHP 8.4.24, 19 PASS / 0 FAIL**, més `php -l` correcte; classe i dependències idèntiques als blobs Git comprovats. [Evidència SHA i límits](../../05-proves-i-evidencies/UC-049/2026-10-25-contact-evidence-php-native.json). La suite offline s'amplia a **29 invocacions previstes** (13 lints PHP, 6 runners PHP, 5 sintaxis Node i 5 contractes Node), **no executades juntes**. El test del lector no acredita autorització per rebre PDF ni SMTP. **PR #1188 DRAFT / NO MERGED / NO-GO.**

> **Continuació 24/10 — evidència fiscal UC-069:** [14 — Nom, NIF i correu contrastats amb perfil confirmat i auditoria](14-evidencia-contacte-fiscal-uc069-2026-10-24.md). Nou `Uc049FiscalContactEvidenceReader` integrat a la previsualització HMAC privada i retorn d'estat sanititzat. Aquesta comprovació **no acredita titularitat de bústia ni autoritza SMTP**. Tres contractes estructurals V8 **79 PASS / 0 FAIL**; runner PHP ampliat però no executat nativament; [evidència SHA-pinned](../../05-proves-i-evidencies/UC-049/2026-10-24-uc069-contact-evidence-v8.json). Manifest PAY encara NO-GO (7 rutes UC049), sense merge, flags ni desplegament.

> **Continuació 24/10 — bridge ALTA canònic i proves locals:** [13 — Test sense BD del snapshot fiscal immutable i suite offline](13-bridge-alta-immutable-i-suite-offline-2026-10-24.md). Runner PHP amb `InvoiceDocumentSnapshotRepository::loadFrozen()` real i fixture PDO sintètica; **escrit però no executat nativament**. La nova suite `sif/tests/run-uc049-offline-suite.cjs` permet executar 26 comprovacions locals sense GitHub Actions, amb flags SMTP/PREVIEW OFF; simulació del runner correcta. Contractes estructurals sobre blobs exactes **74 PASS / 0 FAIL**. Evidència [JSON](../../05-proves-i-evidencies/UC-049/2026-10-24-frozen-alta-offline-runner-contract.json). **NO-GO d'enviament i de PREVIEW, PR draft sense merge.**

> **Continuació 24/10 — auditoria amb tipus malformats i actor HMAC UTF-8:** [12 — Correcció de registres d'auditoria, preflight i identitat interna](12-auditoria-malformats-identitat-hmac-2026-10-24.md). Tres contractes estructurals exactes V8 **71 PASS / 0 FAIL**, evidència [JSON](../../05-proves-i-evidencies/UC-049/2026-10-24-audit-utf8-type-contract-v8.json). Les regressions PHP són codi escrit però **NO executat nativament**; la PR continua DRAFT, sense autorització de destinatari, enviament, merge ni desplegament.

> **Continuació 24/10 — denegació de camps fiscals malformats:** [11 — Tipus fiscals i 15 regressions amb PDF absent](11-guards-tipus-fiscals-sense-lectura-pdf-2026-10-24.md). Tres suites estructurals exactes V8 **67 PASS / 0 FAIL**; PHP natiu i entorn **NO EXECUTATS**, evidència [JSON](../../05-proves-i-evidencies/UC-049/2026-10-24-fiscal-row-type-guard-v8.json). La PR #1188 continua DRAFT, sense send/merge/deploy.

> **Continuació del 24/10 — identitat abans dels bytes:** [10 — Identitat document/factura i sis regressions sense PDF](10-identitat-document-factura-abans-custodia-2026-10-24.md). Guards nous en branca, proves estructurals V8 de tres suites **65 PASS / 0 FAIL** sobre blobs exactes i [evidència JSON](../../05-proves-i-evidencies/UC-049/2026-10-24-identity-early-gate-v8.json); PHP/Node natius i entorn continuen sense executar. **PR #1188 DRAFT; cap SMTP, merge o deploy.**

> **Continuació tècnica del 24/10:** [09 — Metadades i destinatari comprovats abans de la lectura privada](09-enduriment-metadades-abans-pdf-2026-10-24.md). A la PR #1188 s'han reforçat les denegacions anticipades per estat de factura, assumpte, email, destinatari i hash. Contracte estructural V8 sobre blobs actuals **23 PASS / 0 FAIL**; regressions PHP escrites però encara no executades de manera nativa. **Sense merge ni autorització d'enviament.**

> **Reconciliació final del 24/10 (més recent)** · [08 — Rebase sobre main i comprovacions de privacitat PACK/GRUP](08-reconciliacio-main-receptors-correus-2026-10-24.md). PR #1188 rebasada finalment sobre `main@175bb506144a2b13223f310a83e5a79e8eb4536f` (34 paths sense conflictes; primera base `0393b9b` històrica); regressió G7 documentada a #976. La suite estructural estricta manté **2 FAIL de bloqueig esperats** (G1 i G7), sense execució PHP/Node nativa o entorn. Les fotografies anteriors de la divergència 314/316 commits queden **SUPERADES PER aquesta reconciliació**.

> **Revalidació 24/10/2026** · [07 — Main actual, propietats, hashes i correcció de lectura privada](07-revalidacio-main-i-custodia-2026-10-24.md). `main@62755589d449ea8ba2ce49a43f37bf2987e4bd74`: la #1188 continua DRAFT/no merge i encara no és una release; el tall del 20/10 de la resta d'aquest README és històric. Corregit en branca que un SHA-256 invàlid no desencadeni lectura privada; proves PHP/Node natives i QA d'entorn d'aquest nou HEAD **no executades**.

**Tall revalidat 20/10/2026:** `main@0e2d556e8c12c67d9f3e128f37069dbf1ea2de54`; [PR #1188](https://github.com/orgmeriemprismacat-del/verifactu/pull/1188) **OPEN/DRAFT, no merge ni desplegament**.

**Estat funcional de la UC: PARCIAL / NO-GO d'enviament general.** El codi publicat a #1188 **prepara i previsualitza** el document fiscal; no envia ni encola cap comunicació. La UC-049 defineix el **contingut i el destinatari** d'un missatge; la UC-058 és propietària de **SMTP, outbox, intents, reintents i conciliació**. La custòdia PDF/QR i lectura signada són responsabilitat de les UC-055/078/080.

## Implementació comprovable a la branca

- **Preflight PHP:** `sif/src/Service/Uc049InvoiceEmailPreflight.php`, `Uc049InvoiceMailInspectionService.php`, `InvoiceDocumentSnapshotRepository::loadFrozen` i `PrivateDocumentStore::readVerified`. Comproven actor `FULL`, factura `ISSUED`, registre immutable `ALTA`, email congelat, relacions, estat PDF i hash. Tot retorna **`REVIEW_REQUIRED`**, `recipient_authorization=NOT_PROVEN`, `send_allowed=false`, `outbox_queued=false`.
- **CLI privat:** `sif/scripts/inspect-uc049-invoice-email.php`, només DEV/TEST, **OFF** per defecte, sense correu ni dades personals en la resposta.
- **API signada NOVA:** `POST /api/notifications/uc049-preview.php`, amb HMAC i replay guard existents, rol de lectura completa, request-id i cos JSON acotat. **OFF** per defecte, rebutja PRE/PROD, GET, JSON invàlid i camps de destinatari o enviament introduïts pel client; no retorna PDF/email/token. **El claim de request-id d'HMAC pot escriure al journal de seguretat existent**, però la UC no escriu a factures, pagaments ni outbox.
- **Auditoria de PREVIEW (NOU EN BRANCA):** `Uc049PreviewAuditService` reutilitza la taula `fiscal_document_access` amb `PREVIEW/REQUESTED` abans dels bytes i resultat terminal `ALLOWED`, `DENIED` o `FAILED`; cap fila del motor de correus. L'auditoria que falla **bloqueja el retorn de la previsualització**. L'ús de l'acció PREVIEW queda **PENDENT D'APROVACIÓ i de proves MySQL** abans d'activar el flag. [Dossier 06](06-auditoria-preview-abans-bytes-2026-10-20.md).
- **Cap productor/worker SMTP paral·lel.** No es toquen els fitxers compartits amb #1017 (GRUP), #969/#1020 (UC-058), #915 (Secretaria), #976 (composició/manifest) ni els originals de `codi-drive/`.

## Documents canònics i història conservada

- [01 · Auditoria, fitxa, SHA i matriu original / codi-drive / main / PR](01-auditoria-i-fitxa-vigent-2026-10-20.md).
- [02 · UML, seqüències, activitats i estats actual / final](02-uml-actual-final-2026-10-20.md).
- [03 · Preflight fiscal executable i els seus límits](03-prevalidacio-documental-executable-2026-10-20.md).
- [04 · Correcció del runner i rectificació de l'evidència històrica](04-correccio-runner-i-evidencies-2026-10-20.md).
- [05 · API signada privada DEV/TEST, contracte i proves](05-api-privada-previsualitzacio-2026-10-20.md).
- [06 · PREVIEW auditable abans de llegir PDF, errors i recuperació](06-auditoria-preview-abans-bytes-2026-10-20.md).

**SUPERADA PARCIALMENT per 03/04/05:** la fitxa històrica indicava «només disseny / sense worker ni custòdia»; aquestes dependències concretes ja existeixen al main, i #1188 introdueix previsualització funcional. **No queda superada** la manca d'autorització de destinataris i d'emissor manual. També queda **SUPERADA COM A PROVA** l'antiga afirmació de `64 PHP PASS / 17 Node PASS` d'un runner que intentava heretar de repositoris `final`; vegeu **04**, sense esborrar-la de l'històric.

Fonts històriques preservades: [fitxa v1.1](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-049.md) i [UML original](../../../documentacio-pendent-validacio/07-uml-integrat/uc-049-enviar-factura-document-avis-correu.md). Governa `AGENTS.md`, protocol `DEC-GOV-2026-10-11-01` i format PDF amb QR `DEC-UC078-FORMATS-2026-10-16-01`; les decisions no aprovades continuen **PENDENT DE DECISIÓ**.

## Verificació reproduïda (sense serveis externs)

| Prova | Resultat executat |
| --- | --- |
| Proves pures del nou input `Uc049PreviewRequest` | **31 PASS / 0 FAIL**, PHP 8.4.24 |
| HTTP fail-closed del nou endpoint, PHP en subprocessos | **17 PASS / 0 FAIL**, PHP 8.4.24 |
| Contracte de frontera del nou endpoint, Node natiu | **20 PASS / 0 FAIL**, Node 22.16.0 |
| Manifest PAY, amb fixtures sintètiques | 3 escenaris esperats: absent normal `0`+NO-GO, absent estricte `1`, complet estricte `0` |
| Nucli existent de preflight, reconstrucció local | **41 PASS / 0 FAIL** PHP, 5 classes exactes i només 3 mètodes del lector de factura reproduïts |
| CLI privat de preflight | **5 denegacions nadiues PASS** |
| PREVIEW auditat (nou), PHP 8.4 amb PDO fake | **48 PASS / 0 FAIL** sobre servei i repositoris exactes; preflight/inspector simulats |
| Contracte d'auditoria (nou), revisió estructural sobre blobs GitHub | **20 PASS / 0 FAIL**, no runner Node natiu |
| Suite **completa** del runner UC049, MySQL/SMTP/HTTP HMAC real i CI efectiva | **NO EXECUTAT** / entorn ajornat |

Evidències: [auditoria PREVIEW 48 PHP/20 estructurals](../../05-proves-i-evidencies/UC-049/2026-10-20-preview-audit-offline.json), [endpoint/input 27+17+20](../../05-proves-i-evidencies/UC-049/2026-10-20-preview-api-offline.json), [nucli i CLI](../../05-proves-i-evidencies/UC-049/2026-10-20-native-core-smoke.json), [correcció del runner](04-correccio-runner-i-evidencies-2026-10-20.md). No inventar PASS d'una CI de GitHub amb `steps=[]`.

## Dependències i criteris de tancament

1. **Autorització fiscal de destinatari/representant** per tipus de missatge (alumne, empresa, GRUP i contactes). No es dedueix de `BILLING_EMAIL` ni `VISIBLE_ALUMNE`: **PENDENT DE DECISIÓ**.
2. **Plantilla, adjunt PDF vs URL segura, TTL i correu manual**: connectar productor/consumidor al motor UC-058 després d'aprovació; no crear un SMTP competidor.
3. **Auditoria de consulta del PDF:** **implementada en la PR #1188, NO a main**, amb `PREVIEW/REQUESTED` abans dels bytes i terminal `ALLOWED/DENIED/FAILED` en la taula existent `fiscal_document_access`; el `request-id` HMAC es conserva separadament. **PENDENT D'APROVACIÓ funcional** de la semàntica, MySQL i recuperació abans de cap flag. El diagnòstic anterior «sense audit PREVIEW» queda **SUPERAT PARCIALMENT PEL DOSSIER 06** només a nivell de codi en branca.
4. **GRUP:** revisió d'assignacions i prohibició de PDF de tercers propietat de la [PR #1017](https://github.com/orgmeriemprismacat-del/verifactu/pull/1017) **OPEN/DRAFT, no integrada**.
5. **Manifest PAY:** `sif/config/pay-domain-deployment.json@97af56ef41c3b03c002fc9d0aed8d137c8bb585b` encara **0/6 paths runtime UC049**. Front de manifest compartit, inclosa #976, no duplicar; el nou test `uc049-preview-manifest-readonly.cjs` informa del NO-GO sense canviar res.
6. **Reconciliació de PREVIEW:** diagnòstic SQL **read-only** a `sif/database/diagnostics/2026_10_20_uc049_preview_audit_readonly.sql` per localitzar REQUESTED sense terminal. No executar-lo fins a disposar d'una BD/rol de lectura autoritzats; no activar retries ni SMTP a partir de l'estat.\n7. **Abans de qualsevol activació:** proves MySQL, sessió/HMAC, PDF final i QR llegible, rols i dades reals de DEV/TEST, timeout SMTP/conciliació, manifest/hosting i autorització formal.

**NO s'ha fet:** merge, FTP, migració de BD, SMTP, activació de flags, deploy, AEAT ni escriptures fiscals noves.
