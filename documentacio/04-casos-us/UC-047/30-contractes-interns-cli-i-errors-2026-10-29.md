# UC-047 — Contractes interns, CLI, resultats i taxonomia d'errors (29/10/2026)

> **Vigent per al codi revisat:** main `6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7`. L'objectiu és descriure **signatures i comportament existents**, no publicar una API nova. Les crides següents són internes PHP o CLI privada. No es pressuposa cap endpoint HTTP públic UC-047 ni l'execució del servei en producció.

## Fronteres i crides verificades

| Component (ruta) | Signatura/entrada rellevant | Retorn i límit |
| --- | --- | --- |
| `sif/src/Service/LegacySyncService.php` | `syncAfterSifSuccess(PDO $legacyDb, array $relations, string $uuidFactura, string $numVisible, string $estatCobrament, ?PDO $sifDb=null, ?string $uuidPayment=null): ?array` | Amb context SIF explícit delega al projector versionat i retorna array; sense context SIF i flag OFF manté ruta legacy de cinc arguments i retorna `null`; amb flag ON sense context SIF denega (conflicte) |
| Mateix servei | `refreshPaymentSummaries(PDO $sifDb, PDO $legacyDb, string $payment): array` | Exigeix sessions independents fora de transaccions; consulta totes les `UUID_FACTURA` distintes d'assignacions confirmades; retorna `status: VERIFIED`, `uuid_payment`, `invoices: array` o excepció |
| `sif/src/Service/LegacySummaryRecoveryService.php` | `project(PDO $sifDb, PDO $webDb, array $relations, string $invoice, string $number, string $state, ?string $payment=null): array` | Projecta últim estat validat amb revisió, journal i WEB independent; retorn exitós `projection_key`, `status=VERIFIED`, `relations`, `revision`, `estat_cobrament`; fins a tres observacions |
| Mateix servei | `recover(PDO $sifDb, PDO $webDb, string $key): array` | Recupera una clau SHA256 de projecció existent; si `REVIEW_REQUIRED`, exigeix reobertura prèvia; pot deixar clau anterior `SUPERSEDED` per nova revisió |
| Mateix servei | `reopen(PDO $sifDb, string $key, string $actor, string $reason): void` | Només `REVIEW_REQUIRED`, amb actor i motiu validats; no executa factura ni cobrament |
| Mateix servei | `refresh(PDO $sifDb, PDO $webDb, string $invoice, ?string $payment=null): array` | Recuperació dirigida a partir de `factura` i `fact_rels` SIF, sense necessita de clau de petició prèvia |
| `sif/src/Repository/LegacySummaryProjectionJournal.php` | `inspect(PDO $sifDb, string $key): array` | `projection_key`, `status`, `superseded_by`, `attempts`, `last_error_code`, `payload`, `relations`, fins a 100 `recent_events`; no muta |
| `web/inc/SifLegacySummaryReader.php` | `read(object $connection, string $type, int $id): ?array` | Tipus `INSCRIPCIO/REGAL`; retorna `uuid_factura`, `revision`, `num_visible`, `estat_cobrament`, `null` si mai projectat o error; `paid(array $summary): bool` només per `PAID/OVERPAID` |

**Precaució de gate (detall de codi):** `LegacySyncService::syncAfterSifSuccess` quan rep un `$sifDb` no consulta per si mateix el flag global; els **consumidors**, la configuració del writer i les factories han d'imposar el perímetre d'activació. No considerar el flag una propietat màgica de totes les crides internes. El worker consulta `SIF_UC047_WEB_WRITE_ENABLED === '1'` i `Uc047LegacyWebWriterConnection::open` exigeix un writer diferent del lector. El runtime UC-002/023 també comprova el gate del seu flux. Canviar el flag és una activació operativa separada, no una acció documental.

## Convencions i payload funcional

- Fonts: `source_type` normalitzat (per al resum: `INSCRIPCIO` o `REGAL`), `source_id` enter positiu; `factura_relacionada` és la referència legacy opcional i **no** substitueix l'UUID fiscal.
- Identificadors: UUID de factura i pagament en format UUID amb guions; `projection_key` com hash hexadecimal de 64 caràcters; `revision` és operativa i monotònica per factura.
- Estat de cobrament acceptat: `PENDING`, `PARTIAL`, `PAID`, `OVERPAID`, `REFUNDED`, `PARTIALLY_REFUNDED`. L'estat de factura acceptat al projector és `ISSUED` o `RECTIFIED`. Cap dels dos autoritza un nou cobrament.
- Payload del journal: versions **1** (històrica recuperable) i **2** (amb revisió i snapshot). El journal `load` exigeix concordança entre hash de la petició, payload i UUID del header; els antics payloads no es reescriuen.
- `SNAPSHOT_HASH` es calcula sobre la parella JSON `[NUM_VISIBLE, ESTAT_COBRAMENT]`; és **operatiu**, no el hash fiscal d'un registre d'alta/anul·lació.
- Estat terminal `VERIFIED`: només amb tots els ítems `UPDATED`/`ALREADY_SYNCED` i sense error. `RETRY`/`REVIEW_REQUIRED`: cada ítem porta el mateix resultat de fallada i un codi sanititzat; `LAST_ERROR_CODE` segueix el patró `[A-Z][A-Z0-9_]{0,39}`.
- La transició `REVIEW_REQUIRED → RETRY` requereix `reopen(actor,reason)`; `SUPERSEDED` no és una supressió de la traça.

## Lector WEB: veritat de l'estat i errors explícits

| Observació a WEB | Comportament verificat de `SifLegacySummaryReader::read` | Conseqüència |
| --- | --- | --- |
| 0 files en `state` i 0 en `history` | Retorna `null` | Només aquí es pot estudiar el fallback històric del consumidor |
| 0 files en `state` però existeix `history` | `SIF_SUMMARY_STATE_MISSING`, **409** | No ressuscitar un `PAID` de `FACT_REL` |
| Més d'una fila de `state` per font | `SIF_SUMMARY_INVOICE_AMBIGUOUS`, **409** | Exigir conciliació; no triar arbitràriament una factura |
| Fila única però UUID, revisió, número, estat o hash invàlid | `SIF_SUMMARY_CORRUPT`, **409** | Bloqueig d'interpretació de pagament |
| No es pot preparar/consultar `state` o `history` | `SIF_SUMMARY_UNAVAILABLE`, **503** | Error de dependència, no fallback |
| Tipus de font/ID invàlid | `SIF_SUMMARY_SOURCE_INVALID`, **422** | Error d'entrada |
| Fila única íntegra | `uuid_factura`, `revision`, `num_visible`, `estat_cobrament` | `paid()` és booleà només per PAID/OVERPAID |

**Límit verificat del lector (important):** quan hi ha **una fila actual** a `sif_legacy_summary_state`, `SifLegacySummaryReader::read()` valida la identitat, la revisió, l'estat i el `SNAPSHOT_HASH`, però **no llegeix ni compara** la fila predecessora de `sif_legacy_summary_history`, el cursor `sif_legacy_summary_revision` o l'ACK del journal SIF en aquella mateixa consulta. Només consulta `history` si *no* troba cap fila `state`. El guard d'història predecessora en escriure és de `VersionedLegacySummaryRepository::assertHistory()`, i la conciliació de cadena de proves amb SIF/WEB pertany a `LegacyReconciliationSummaryReader` i UC-053/082. Per tant, una lectura WEB satisfactòria **no és una certificació de la integritat completa de l'historial o del cobrament SIF**. Els consumidors no han d'utilitzar aquest resum per autoritzar accions econòmiques o acadèmiques.

**No hi ha prova aquí que el lector WEB concedeixi cap accés acadèmic.** És un consumidor de lectura; els drets/cobraments es determinen pel SIF i els altres casos d'ús.

## CLI: contracte del procés i retorn

### `sif/scripts/recover-legacy-summary.php`

- És **només CLI** (`PHP_SAPI=cli`). Sintaxi real: `--projection=SHA256 [--apply [--reopen --actor=ID --reason=CODE]]`.
- Per defecte: `inspect` read-only del journal i JSON amb `read_only: true`. Sense `--apply` **no** crea connexió WEB writer.
- Amb `--apply`: comprova `SIF_ENV` i noms de BD, obre lector+writer WEB separats, executa `recover`; amb `--reopen` demana actor i motiu i aplica la reobertura abans de recuperar.
- Retorns: JSON amb resultat de projecció o error sanititzat `UC047_RECOVERY_FAILED` i codi; `exit 0` en èxit, `exit 1` en fallada de runtime, `exit 2` en arguments/entorn denegats.
- Entorns autoritzables pel codi: `development: sif_dev/web_dev`, `test: sif_test/sif_legacy_test` (fixture), `preproduction: sif_pre/web_pre`; **production bloquejada**.

### `sif/scripts/refresh-legacy-summaries.php`

- Sintaxi real: `[--max=1..200 | --invoice=UUID] [--apply]`; `--max` per defecte és 50 i no pot combinar-se explícitament amb `--invoice`.
- Per defecte: llista en JSON `read_only: true` amb les factures seleccionades, sense projectar. Sense `--invoice`, selecciona factures **ja presents** a `sif_legacy_summary_revision` per `LAST_CHECKED_AT, UUID_FACTURA` (pot no descobrir una factura sense cursor).
- Amb `--apply`: recupera/refresca cadascuna; retorna `ok`, `checked`, `failed`, `results`, sortida 0 només si cap fallada. Una factura amb error actualitza `LAST_CHECKED_AT` per evitar inanició de la resta, **sense qualificar-la com a reconciliada**.
- Els mateixos tres entorns i parelles SIF/WEB estan codificats; PROD bloquejada. No hi ha cap cron activat per la mera existència de la CLI.

## Taxonomia transversal de fallades (no equiparar codis de totes les capes)

| Punt/causa | Símptoma possible | Persistència garantida? | Acció documental/operativa |
| --- | --- | --- | --- |
| Entrada invàlida a lector WEB | 422/409 | Cap journal per la consulta | Revisar font/dades sense forçar cobrament |
| Conflicte de propietat de `fact_rels`, assignació o història | 409; `REVIEW_REQUIRED` **si** `beginAttempt` ja existeix | No prometre checkpoint si falla abans | Inspecció, justificació i reobertura auditada |
| WEB/BD/lock indisponible | 503; `RETRY` **si** hi havia petició durable | Pot quedar PENDING/retryable depenent del punt d'interrupció | Recuperar resum, no reprocessar F1/CHARGE |
| `GET_LOCK` ocupat o captura cursor falla | error abans de completar el projecte | Pot faltar journal/versió | Recuperació per UUID factura i observació, no marcar com a sincronitzat |
| COMMIT WEB correcte, ACK SIF perdut | WEB actualitzat i journal sense VERIFIED | Parcial entre servidors possible | Revalidació idempotent i conclusió per font |
| Canvis reiterats d'estat SIF entre commits | límit de tres passades, error recuperable | Versions prèvies poden existir | Refrescar de nou l'estat actual |
| `REVIEW_REQUIRED` i recuperació sense `reopen` | 409 | Journal preservat | Exigir actor/motiu; no bypass |
| Error postcommit de runtime UC-002/023 | `PENDING` i codi sanititzat, sense repetir `UUID_PAYMENT` | El cobrament original segueix confirmat | Recuperació postcommit del resum per UUID original |

**Límit de dades sensibles:** els exemples no han de registrar credencials/DSN, dades personals reals, respostes bancàries ni XML fiscal. La CLI sanititza exceptions; això no substitueix una política completa d'observabilitat del hosting.

## Dependències compartides i evidències

- Regla: [DEC-UC047-STATE](../../../00-control/01-governanca/DEC-UC047-STATE-2026-10-16-01.md) i [fitxa viva](27-fitxa-funcional-tecnica-vigent-2026-10-29.md).
- Implementació: `LegacySyncService`, `LegacySummaryRecoveryService`, `LegacySummaryProjectionJournal`, `LegacySummaryRevisionRepository`, `VersionedLegacySummaryRepository`, `SifLegacySummaryReader`, `Uc047PostcommitInvoiceSummaryRuntime`, scripts CLI.
- Proves reals **versionades**, sense afirmar nova execució: [matriu d'acceptació](32-matriu-proves-i-evidencies-2026-10-29.md) i [dossier d'auditoria](29-matriu-auditoria-2026-10-29.md).
