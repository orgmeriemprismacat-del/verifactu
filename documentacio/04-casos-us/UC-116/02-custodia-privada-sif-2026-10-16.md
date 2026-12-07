> **Reauditoria 16/10/2026 sobre main@ac7ca979:** [correcció de replay i finalització, recorregut actual i pendents](04-reauditoria-lifecycle-main-2026-10-16.md). **SUPERADA PER aquesta passada** la cobertura de 13 casos de submission: ara 20, amb 7 regressions reproduïdes abans del fix. Es preserven els PASS històrics als seus SHA. #900/#890 ja integrades al tall; #950/#958/#972 continuen en branca. UC-116 PARCIAL, sense activació.

# UC-116 — Lot 2: custòdia privada SIF i metadades idempotents (16/10/2026)

**Tall de partida:** `main@ef5b841bb1c6ae5a734bf4e6fd6fdaed95e86be1`. **Implementació en branca, NO fusionada, NO activada, NO-GO UC-116.** Continuació real de l'auditoria i contenció de [PR #950](https://github.com/orgmeriemprismacat-del/verifactu/pull/950) (`827cce4788b5be0fe0fb11e2f90b145870df6a34`) i antecedent documental [#941](https://github.com/orgmeriemprismacat-del/verifactu/pull/941). No confondre les dues branques amb `main`; aquesta PR és independent i **no modifica** els seus cinc fitxers ni `original/` / `codi-drive/`.

## Regla funcional i límits

La [fitxa històrica UC-116](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-116.md) especifica custòdia restringida, revisió manual de Secretaria, descompte pendent sense cobrament, denegació sense pèrdua de la inscripció, reoferta de la tarifa Alumne PrisMa quan procedeix i retenció de **tres mesos després de la resolució manual**. El registre canònic `00-control/01-governanca/registre-decisions.md` encara no ofereix traça explícita DEC116; cal registrar-ne la procedència i ratificar la distribució de permisos Gestió/Facturació **abans del cutover funcional**. No inventem una concessió de drets, una política de lectura ni el càlcul exacte d'extrems de mes.

Aquesta entrega **no** dona per resolts el formulari WEB, autorització de pujada/download, validació de Secretaria, email, canvi de preu, cobrament, factura ni retenció real. No afegeix cap URL de lectura, endpoint públic, worker, client WEB ni flag. És preparació *executable i provada offline* de la peça de custòdia i la seva persistència SIF.

## Codi desenvolupat i procedència exacta

| Fitxer | SHA blob de la candidata | Estat |
|---|---|---|
| `sif/src/Service/DiscountEvidencePrivateStorage.php` | `57126e4ce3c329ac90184a049a1c93a7ddd638c3` | **Nou i propi de UC-116**, no recuperació d'un upload insegur |
| `sif/src/Service/DiscountEvidenceSubmissionService.php` | `d6f597c7624fceca574b3269cb6fe21ff254455d` | **Nou**: orquestració `PREPARED → READY/FAILED` |
| `sif/tests/run-uc116-private-storage-pure.php` | `7269e9706f41983ad1d4593f8d2caaf445aa416a` | **Nou**: 25 proves de fitxer privat sintètic |
| `sif/tests/run-uc116-submission-fakepdo.php` | `0a8629d1b49efde13823a700d7017824a5b4e52c` | **Nou**: 13 proves d'orquestració PDO simulada |

SHA contrastats amb els fitxers PHP executats localment. No es toquen serveis UC-111 ni `sif/src/Service/PrivateDocumentWriter.php` (altres fronts #878/#928), ni les escriptures fiscals legacy. L'`Aeat/EvidenceStore` existent conserva exclusivament la seva finalitat AEAT.

**Model SIF reutilitzat sense DDL nou:**
- `sif/database/migrations/2026_09_16_000004_add_commercial_operation_and_fiscal_fields.sql`: `discount_validation(UUID_VALIDATION,UUID_OPERATION,SUBJECT_PARTY_KEY,DISCOUNT_TYPE,STATUS,...)`.
- `sif/database/migrations/2026_09_16_000005_add_operation_lifecycle_tables.sql`: `discount_evidence`, FK de validació, referència, SHA-256, MIME real, mida i camps de retenció.
- `sif/database/migrations/2026_09_30_000031_harden_novice_evidence_storage.sql`: `STORAGE_STATUS`, `UPLOAD_IDEMPOTENCY_KEY`, marques de fallada, unicitat i constraints. Aquesta migració és compartida amb UC-111; **cal verificar-ne l'estat real**, no s'executa ara.

## Flux intern comprovat

1. Un futur adaptador **autenticat i amb autorització de la inscripció a servidor** obté `UUID_VALIDATION`, `UUID_OPERATION`, `SUBJECT_PARTY_KEY`, `actorId` i clau de reintent. Cap dada del POST públic es considera autoritativa. Aquest pas **NO està implementat** en aquesta PR.
2. `DiscountEvidencePrivateStorage::inspectSource` valida **bytes reals**, mida configurable, MIME detectat per `finfo` i hash SHA-256, sense obrir cap directori de custòdia ni servir dades.
3. `DiscountEvidenceSubmissionService::prepare` bloqueja `discount_validation` amb `FOR UPDATE`, exigeix operació/subjecte correctes, tipus permès injectat des de SIF i estat `PENDING`. Reutilitza registre només si encaixen clau/contenidor/bytes/actor/purpose/retenció, o crea una evidència `PREPARED` amb UUIDv4, ref opaca `discount-evidence/<uuid>.bin`, `DELETE_AFTER=NULL` i `RESTRICTED`.
4. Després del commit de metadades, el fitxer es publica a un directori privat de permisos 0700, bytes 0600, amb `tempnam`, relectura/sha i `link()` **sense sobreescriure**. Reintentar mateixa ref+bytes és idempotent; bytes diferents donen 409.
5. Quan s'ha comprovat la custòdia, l'estat passa a `READY` via transacció. Un error de filesystem marca `FAILED` per poder reintentar. Un `READY` sense fitxer o amb hash alterat es rebutja; mai es tracta l'HTTP 200 com a prova documental.
6. El resultat públic del servei és només metadada mínima (UUID, hash, MIME, mida, estat, reintent), **sense bytes, nom d'arxiu personal, storageRef, ruta física ni URL pública**.

## Configuració necessària però NO activada

La classe exigeix per constructor **arrel privada existent i escrivible (0700)** i **DocumentRoot HTTP existent i separat**; rebutja qualsevol inclusió mútua, enllaç simbòlic directe, MIME fora de `application/pdf` / `image/jpeg` / `image/png` i límit invàlid. El servei rep l'allowlist de tipus de descompte i el codi de retenció des de configuració fiable (cap valor del navegador). Falten inventari de DocumentRoots PAY/WEB i els secrets/configs, l'endpoint d'upload real, restriccions per actor, mida màxima acordada i comprovació de perms amb hosting.

**No s'introdueix ni s'activa una flag per saltar-se aquests prerequisits.** La ref de storage només pot ser generada pel backend autenticat en fase `PREPARED`; no acceptar mai URL/noms derivats de DNI/curs.

## Proves executades

- `php -l sif/src/Service/DiscountEvidencePrivateStorage.php` — **PASS**.
- `php -l sif/src/Service/DiscountEvidenceSubmissionService.php` — **PASS**.
- `php -l sif/tests/run-uc116-private-storage-pure.php` — **PASS**.
- `php -l sif/tests/run-uc116-submission-fakepdo.php` — **PASS**.
- `php sif/tests/run-uc116-private-storage-pure.php` — **25 PASS / 0 FAIL** (PHP 8.4.24; dades sintètiques temporals retirades).
- `php sif/tests/run-uc116-submission-fakepdo.php` — **13 PASS / 0 FAIL** (PDO simulat, sense cap driver SQL).

La prova del filesystem cobreix no-escriptura en preflight/lectura, publicació privada, MIME real, fitxer buit/gran, traversals, idempotència i conflictes, canvis de hash, permisos, symlinks de font/directori/destí. FakePDO cobreix l'actor obligatori, subjecte/operació i tipus/estat vinculats, `READY`, reintents, col·lisió de clau, comprovació de bytes absents i recuperació de `FAILED`.

**NO EXECUTAT:** `pdo_mysql` no disponible a l'entorn local, servidor MySQL real/transaccions i concurrència, migracions, sessions/rols, autenticació HTTP, Apache, entrega de correus, lector privat, destrucció de documents, pagaments, Redsys, AEAT, DEV/PRE/PROD. Les proves d'entorn ajornades per la responsable no es tracten com a FAIL de codi ni com a PASS.

## Dependències i bloquejos per al següent lot

- **P02 WEB**: [#950](https://github.com/orgmeriemprismacat-del/verifactu/pull/950) manté el 503 públic; `web/ajax/enviarInscripcio.php` té solapament amb [#900](https://github.com/orgmeriemprismacat-del/verifactu/pull/900) i l'antecedent ja fusionat #890. Cal gate servidor abans d'alta/IDPAG, vinculació de l'alta a `UUID_VALIDATION` i entrega de bytes WEB→PAY amb autenticació i confirmació idempotent. No crear una altra implementació del fitxer de l'altre front.
- **P03 INTRANET**: la ruta de decisió continua 503, i el JS `intranet/js/alumnes-validar-descomptes.js` és als fronts [#906](https://github.com/orgmeriemprismacat-del/verifactu/pull/906)/[#915](https://github.com/orgmeriemprismacat-del/verifactu/pull/915). Cal autorització per rol separant veure llista, descarregar prova i decidir; registrar actor i resolució manual; no restaurar GET mutador ni exposar documents via SMTP.
- **Retenció**: `DELETE_AFTER` és NULL mentre no hi ha decisió; cal programar tres mesos després de la resolució manual amb semàntica de calendari ratificada, supressió física i prova/estat `DELETED` en una transacció recuperable. No inventar worker ni executar esborrats ara.
- **Coherència amb UC-020/UC-014**: abans de donar GO, el pendent ha de bloquejar cobrament, la denegació conservar la inscripció i recalcular la tarifa Alumne PrisMa quan pertoqui; fiscalitat i PDFs immutables no es toquen per la prova documental.

**Conclusió:** existeix nova implementació real de les capes privades i metadades de custòdia, sense fer-la accessible al canal públic. La UC-116 **no és executable d'extrem a extrem ni acabada**.

## GitHub Actions de PR #958 (evidència separada)

L'HEAD inicial `9cb5db1384fd409b722c20b5e715a32a366af7cd` ha rebut **FAIL** en nou workflows (SIF checks, SIF PHP MySQL, UC-004, UC-006, UC-014, UC-015, UC-111, PAY domain boundary, Reviewed course installment). Els tres jobs consultats ofereixen `conclusion=failure` però **llista de passos buida**, i dos logs han retornat HTTP 404 `BlobNotFound`. **Causa no determinada**: aquesta evidència no prova ni descarta un defecte del lot UC-116. La CI és FAIL, no PASS; no forçar reexecució ni alterar workflows compartits sense diagnòstic. Els **25 + 13 PASS** són només de les execucions locals PHP 8.4.24 sobre els SHA exactes de codi publicats, no proves MySQL o hosting.

