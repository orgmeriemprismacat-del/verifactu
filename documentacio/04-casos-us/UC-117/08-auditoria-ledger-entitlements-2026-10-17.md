# UC-117 — Consolidació executiva del diagnòstic del ledger de drets (17/10/2026)

**Estat:** component de diagnòstic IMPLEMENTAT EN BRANCA, PROVAT offline; **UC-117 PARCIAL / NO-GO**, cap prova real ni autorització de desplegament.

## Baseline, decisions i fronteres

- Main rellegit abans del nou lot: `40a7c5cfae8b277d2aa4dbe923025b81388d72bb`; reconsulta posterior `04f2d65dadc08b91f0449bb32157fe5e251b5dd2` (12 commits més sense modificacions als fitxers UC-117 o d'entitlement seleccionats).
- `AGENTS.md`, registre canònic de decisions i protocol de governança revisats. La decisió històrica del bloc de promocions exigeix validar codi, titular i vigència a WEB/ecommerce abans de facturar; SIF congela el resultat fiscal i no reescriu factures.
- La fitxa funcional UC-117 de `documentacio-pendent-validacio/` encara és un esborrany, amb polítiques generals de reserva, caducitat, transferència i restitució sense aprovar. No es promou ni s'inventa una política.
- `sif/src/Repository/CommercialEntitlementRepository.php` (main blob `89741eb98c3ac42772ae2b216327f2d874304e96`) ja gestiona específicament drets **GIFT**, incloent ISSUE/CLAIM/RESERVE/CONSUME/RELEASE en coordinació amb els seus serveis. Això **no és** gestor general de codis comercials, crèdits JASOM o promocions temporals.
- La migració `sif/database/migrations/2026_09_16_000005_add_operation_lifecycle_tables.sql` (blob `4a7c29a2e92c7869835d567dcbd971a07abfca8b`) declara `commercial_entitlement` i `commercial_entitlement_event`. La seva existència a Git **no** prova que estigui aplicada a un entorn.

## Codi nou independent a #943

| Ruta | Blob revisat | Funció |
| --- | --- | --- |
| `sif/src/Service/CommercialEntitlementLifecycleAudit.php` | `134081ebbf29a7248ba33a393cadbbe94e899677` | Nou recomptes estructurals de només lectura; comprova InnoDB i transacció existent; no exposa titular, codi, hash, UUID o import |
| `sif/scripts/audit-uc117-entitlement-lifecycle.php` | `279b8525c7d9538f663ac59b2a7fc5cf55302813` | CLI privat amb `--read-only`, mapatge explícit SIF_ENV/BD, opt-in addicional per inspeccionar producció, `SET TRANSACTION READ ONLY`, rollback |
| `sif/tests/run-uc117-entitlement-lifecycle-audit-no-db.php` | `e66036d1ea330d295ce1cc44057f887301258ebd` | Proves reals del component PHP amb protocol PDO simulat, sense motor ni connexions MySQL |

Els nou recomptes cobreixen volum de drets/esdeveniments, drets sense cap esdeveniment, consum sense dada de consum/operació, reserva sense data, expiració anterior a emissió, event de consum sense operació, duplicat `UUID_ENTITLEMENT+ACTION+CAUSATION_ID` i consum sense event coincident. Els recomptes són **indicis estructurals**; un legacy backfill pot requerir investigació humana. Mai es repara una fila automàticament.

**No hi ha endpoint web nou, ni INSERT/UPDATE/DELETE, ni numeració fiscal, ni emissió de correus, ni nous flags**. Aquest script s'executa manualment en CLI només quan l'operador ha configurat un entorn autoritzat. El retorn `structural_checks_passed=true` **no** vol dir UC-117 implementada, GO comercial, fiscal o de release.

## Comprovacions executades

- PHP 8.4.24, `php sif/tests/run-uc117-entitlement-lifecycle-audit-no-db.php`: **16/16 PASS**, amb PDO fake. Inclou esquema no InnoDB, transacció absent, valors no enters, overflow, fallada de consulta, incidències múltiples, esquema buit, ledger amb drets però zero esdeveniments, drets orfes sense traça, consulta SELECT-only i privadesa.
- `php -l` sobre els **3 PHP**: **3/3 PASS**.
- CLI sense `--read-only`: **REFUSED, exit 2**. El fitxer `sif/src/autoload.php` s'ha simulat en el checkout offline per reproduir la càrrega de classes, **no** s'ha editat al repositori.
- Comparació Git blob local/remot: **3/3 idèntics** als SHA de la taula.
- No executat: connexió MySQL real/dues sessions, credencials, producció, SMTP, Redsys, promocions WEB, històric de codis, facturació, PDF/QR, AEAT ni E2E. GitHub Actions no acredita per si sola aquestes proves.

## Ús posterior, només en entorn autoritzat

```bash
php sif/scripts/audit-uc117-entitlement-lifecycle.php --read-only
```

Es requereixen `SIF_ENV` coherent i `SIF_DB_DSN`; l'objectiu és `sif_dev`, `sif_test`, `sif_pre` o `factures`. Per a producció es requereix a més `SIF_UC117_EXPECTED_DATABASE=factures`. La consulta és de lectura i no executa cap migració. Cal verificar primer la presència real de les taules i el runtime privat. No executar al hosting fins a la fase d'entorn autoritzada.

## Altres fronts i límit real del tancament

- #953: lectura de promocions `trobades`; #967: claim atòmic/fingerprint; #978: writer WEB temporal i bypass promocional quan pricing OFF; #963/#976: reconciliació JS i manifests. **No s'han duplicat** aquestes implementacions.
- El defecte amb `tipusDescompte=0` i promocions no verificades quan pricing OFF encara és un **bloqueig funcional** sota #978. No donar GO abans de corregir-lo.
- **PENDENT DE DECISIÓ DE NEGOCI:** contractes per tipus de dret de reserva/consum en matrícula persistent UC106 encara impagada, cancel·lació, restitució, expiració, acumulació i transferibilitat. El mòdul de diagnòstic no activa aquestes transicions ni pressuposa una política.
- Les proves d'entorn UC107 expressament diferides continuen diferides. Els controls fiscals i cobrament exigeixen verificació posterior.

**Estat independent:** DOCUMENTAT EN BRANCA; COMPONENT DE DIAGNÒSTIC IMPLEMENTAT i PROVAT OFFLINE; CICLE UC-117 NO COMPLET; CI/ENTORN NO VERIFICATS; DESPLEGAMENT NO. Sense merge, rebase, FTP, migracions ni flags.

## Ampliació executable — frontera CLI completa (17/10/2026)

Afegit `sif/tests/run-uc117-audit-cli-synthetic-test.php` (blob `d841e7284840627de35aab573c934814ac952477`) a la mateixa PR. El test reconstrueix els **dos fitxers reals** del servei i l'entrada CLI, però substitueix la fàbrica de connexions i el PDO per dobles; executa subprocessos PHP reals amb una configuració completament fictícia. **7/7 PASS**: DEV `sif_dev`, falta de `--read-only`, BD que no correspon a l'entorn, PRODUCCIÓ denegada sense confirmació explícita, PRODUCCIÓ en mode inspecció explicitat i TEST/PRE als seus esquemes. No hi ha xarxa, MySQL ni cap crida real a un servidor. `php -l` del nou test PASS; blob local/remot coincident.

**Total nou d'aquest lot:** 16 proves del servei amb PDO simulat + 7 comprovacions de l'entrada CLI simulada = **23 PASS offline**, i 4/4 lints PHP. Les dues suites s'han executat amb PHP 8.4.24 i no acrediten concurrència, esquema real, operacions de domini, producció ni fiscalitat.

## Evidència automatitzada i CI

[Evidència estructurada JSON](../../05-proves-i-evidencies/UC-117/2026-10-17-ledger-readonly-offline.json) amb els quatre blobs exactes, les dues ordres PHP, els 23 PASS i els límits. Workflow independent `.github/workflows/uc117-entitlement-ledger-offline.yml` publicat a #943, amb matriu PHP 8.2/8.4 i sense serveis MySQL ni dades reals. **No s'afirma CI PASS**: consultar els passos i el resultat real del HEAD abans de considerar-lo verificat.

## Estat GitHub Actions del workflow específic

Al tall HEAD `9d6bd630e643767fb54dd0d46211d437b217085c`, workflow `UC-117 entitlement ledger read-only offline` run **38980302511**: conclusió GitHub **failure** en ambdues variants PHP 8.2 (job **117239336108**) i 8.4 (job **117239336478**). La lectura dels dos jobs retorna **`steps=[]`**; no hi ha proves executades verificables ni diagnòstic d'assert. **CI = FALLIDA / MOTIU NO DETERMINAT**, sense atribuir el problema a PHP o al component. Les 23 proves PASS locals continuen com a evidència separada; no és possible certificar CI verd ni GO.
