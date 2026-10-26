# UC-082 — consulta d'operador, revalidació i inventari V2

> **Continuació posterior i SUPERADA PER acotada:** [04 — compatibilitat amb el resolutor concurrent UC-053](04-compatibilitat-resolutor-uc053-2026-10-16.md). La #918 ha avançat a `83c09190fd998131f7d7dea368efbc1c64392b7c` amb lectura live i resolució del cas simple; les afirmacions d'absència total d'aquest retorn descriuen el tall d'aquest document. La comparació econòmica global i les verificacions d'entorn continuen pendents.

Continuació autoritzada per Meriem: «continuem fins a accabar d'implementar el cas d'ús». Main fixat `ac7ca979e6e9019bf425f60054038c9f60a8b6d4`; anterior head #992 `21735f894adb49a445c935ef04f169132a0feb99`. **Codi en branques, sense merge ni entorn activat.**

Aquest increment completa el canal de consulta i el recorregut de revalidació del coordinador. No converteix un diagnòstic d'identitats en comparació econòmica. [Fase anterior](02-lots-persistents-2026-10-16.md) i [auditoria inicial](01-reauditoria-main-2026-10-16.md) es conserven. Les seves afirmacions «sense UI/consulta HTTP», «sense revalidació traçada» i «FAIL de precisió encara sense corregir» queden **SUPERADES PER aquest increment només quant al codi en branca**; les evidències i els límits històrics no s'esborren.

## Consolidació als fronts existents

S'han corregit els defectes **a les PR propietàries**, amb commits sobre els seus heads i actualització de referència amb SHA esperat; no s'ha creat un segon inspector ni un fingerprint alternatiu. Les dues PR continuen obertes.

| Front | Commit publicat | Resultat de codi i prova |
| --- | --- | --- |
| #926, precisió temporal | `c6ebaaa49a3158c29a49a6f3156fe6d5890ec281` | `RunIdentity` rebutja més de sis decimals abans de DateTimeImmutable. 27/27 proves pròpies i 12/12 del contracte CLI #992 PASS. El FAIL previ queda com a reproducció històrica, no resultat d'aquest head. |
| #918, inventaris sense pont | `f9e673df00c8a704079ff2bd5102675ba1a3878d` | Mode FULL fa visibles factures SIF i inscripcions WEB sense relació, amb revisió d'abast/historial. 19/19 comprovacions pròpies i 11/11 de l'acceptació exacta #997 PASS (abans 8/3). |

El test de #997 es va consumir en un target local des del head `49e38d1521d84c2ed9323e99760f66605958e68d`; **no** s'ha copiat ni modificat dins #918 o #992. El CLI de #926 tampoc es copia a #992. Les tres branques no s'han fusionat entre si ni a main.

Regles: [DEC-GOV-2026-10-11-01](../../../00-control/01-governanca/PROTOCOL-DECISIONS-2026-10-11.md), [DEC-FRAC-2026-10-11-01/02/05](../../../00-control/01-governanca/DECISIONS-FRACCIONAMENT-2026-10-11.md). No s'aprova reparació automàtica, nou criteri fiscal, canvi d'import o de titularitat. Els formats de consulta i l'enllaç d'auditoria són detalls tècnics de la implementació sol·licitada, amb accessos desactivats i rols privats explícits.

## Inventari versionat i compatibilitat

- Captures noves: `UC082-IDENTITY-V2`. El SIF llegeix `fact_rels` **i** els UUIDs de `factura_linia` amb origen INSCRIPCIO de la llista acotada. Això impedeix que una factura amb línia fiscal d'origen desaparegui de la captura perquè falti el pont `fact_rels`. L'origen de línia és només evidència d'inventari, mai prova de pagament.
- Límits anteriors preservats: 1000 IDs, 10000 relacions, 2000 documents, 5 MB per captura i dues transaccions READ ONLY separades. Una factura sense cap origen que la relacioni amb aquests IDs continua fora d'aquest **abast per inscripció**; no s'afirma haver explorat totes les factures de la BD.
- V2 exigeix `inspector_version=UC053-IDENTITY-V2` i `inventory_mode=FULL` de #918. Si el desplegament només conté l'inspector antic, falla abans d'obrir el lot; no fa fallback silenciós.
- `UC082-IDENTITY-V1` envia `RELATIONS_ONLY` a l'inspector per conservar la semàntica dels lots congelats. No es recalcula ni altera un item preexistent quan canvia el comparador. Hashos, pla i input continuen verificant-se.
- Un nou lot V2 pot revalidar explícitament un V1. L'event conserva ambdues versions. V2 → V1 es rebutja per evitar una pèrdua silenciosa de cobertura.
- Un registre sense pont només exigeix revisar abast/historial. Pot correspondre a una venda encara no facturada, una factura d'una altra família o una història legítima. No crea factura, cobrament, deute ni incidència fiscal automàtica particular.

## Revalidació posterior i errors de recuperació

Nou mètode `LegacyReconciliationBatchService::revalidate()` i CLI:

```bash
php sif/scripts/reconcile-sif-legacy-batch.php capture scope.json lot-nou > captura-nova.json
php sif/scripts/reconcile-sif-legacy-batch.php recheck UUID_RUN_ANTERIOR captura-nova.json
php sif/scripts/reconcile-sif-legacy-batch.php list 0 25
php sif/scripts/reconcile-sif-legacy-batch.php status UUID_RUN
```

Són ordres preparades per a una operació futura autoritzada; no s'han executat contra cap BD. Cal el mateix abast/entorn, una clau nova quan canvia input, i **captures posteriors de les dues fonts**. Les hores es comparen com a instants DateTimeImmutable, no truncant cadenes ni amb floats. Un timestamp posterior no és prova de snapshot global o d'autenticitat de l'exportador.

La comprovació nova s'executa amb el circuit de run/items existent. Quan acaba, el repositori bloqueja els dos runs en ordre estable i registra un event append-only `UC082_RECHECK` a `sif_audit_event`, amb UUIDs, versions i hashes dels dos plans. La parella anterior/nova és idempotent sota lock; repetir-la reutilitza l'UUID de l'event. No s'afegeix cap DDL ni s'edita el lot anterior.

No s'aplica una reparació ni es marquen items antics com a RESOLVED a partir del nou diagnòstic. Es preserven les resolucions UC-053 existents i no es tanca la incidència UC-081 automàticament. L'operador pot consultar la captura posterior des de l'historial del lot anterior; es retornen fins a 100 enllaços recents i un indicador explícit de truncament.

Si falla la persistència de l'enllaç després d'haver completat el nou run, es retorna error. El nou run roman com a captura independent vàlida; repetir `recheck` amb el mateix paquet el reutilitza i reprèn només l'enllaç pendent. No s'inventa atomicitat entre dues captures ni entre hosts.

## Canal de consulta i permisos

| Ruta / classe | Contracte |
| --- | --- |
| `LegacyReconciliationQueryService` | `status` i pàgina keyset. No instancia ni carrega #918/#926; es pot inspeccionar un ledger existent encara que falti el comparador. |
| `LegacyReconciliationReadController` | Només `list` i `status`, payload acotat i camps coneguts. Actor/rol/canal provenen del servidor. No pot encaminar run, repair, resolve o dades de sessió aportades pel payload. |
| `POST /api/reconciliation/legacy-batch.php` | Canal backend amb `InternalApiAuthenticator` canònic, signatura HMAC del path fix, nonce i timestamp. Body màxim 4096 bytes; permís de lectura addicional. |
| `GET /sif/reconciliacio/` | Panell d'operador amb sessió SIF existent, oberta des de la intranet mitjançant el circuit signat del panell d'incidències. No introdueix un launcher o login alternatiu. |
| `POST /sif/reconciliacio/actions.php` | Actor de la mateixa sessió, CSRF canònic i consulta del mateix servei. No crea lots ni repara dades des del navegador. |

Es consumeixen de main sense modificar-los: `IncidentPanelSession.php` blob `d1a3ecf6c3f222f3649f7c9bc11379cf7e768ba4`, `InternalApiAuthenticator.php` `332dc71b65aef6d21ea359c9ba1324c1819fbb5b` i `InternalApiRequestRepository.php` `c83cc6d7706b01150a90e37593b4e04096ac102e`. La verificació positiva HMAC/sessió no s'ha executat en aquesta sessió; l'autenticador canònic també necessita mbstring en el runtime.

Configuració privada necessària, **no activada**: `SIF_UC082_ENABLED=1` a l'entorn del procés i `SIF_UC082_READ_ROLES` amb els rols reals autoritzats. Una llista buida denega. Els paràmetres privats CLI d'actor continuen separats. El rol efectiu RECONCILIATION_READER no pot executar el servei d'escriptura. DEV/PRE exclusius i BD física comprovada; PROD no s'habilita amb aquest increment.

L'API i el panell són de **consulta funcional**, però necessiten les escriptures tècniques de nonce/auditoria corresponents; no es presenten com a usuaris SQL estrictament SELECT-only. No es muten factures, pagaments, WEB o resolucions. Les consultes i els enllaços conserven el canal CLI/SIF_PANEL/INTERNAL_API a la traça.

El navegador només rep CSRF i dades autoritzades, mai la clau HMAC. Les rutes són relatives al mateix entorn. PAY-DEV continua amb DocumentRoot `htdocs/public`: la URL és `/sif/reconciliacio/`, no `/public/sif/...`. No s'han modificat menús ni el panell d'altres fronts; l'accés és per aquesta ruta documentada amb sessió existent.

El panell mostra lots, captures, items i comprovacions posteriors. `COMPLETED` es presenta com «Inventari registrat», amb revisió econòmica pendent. Crea text DOM, no HTML a partir dels diagnòstics. Una resposta de detall antiga no pot substituir la selecció més recent. Errors d'autorització amaguen el detall anterior. Headers no-store, CSP local, nosniff i frame denial es mantenen en aquestes rutes.

## Proves executades

PHP 8.3.6, còpia dirigida amb les dependències publicades indicades; PDO simulat i cap connexió externa.

| Comprovació | Estat |
| --- | --- |
| `run-uc082-batch-no-db.php` amb repositori, serveis i comparador reals | **66 PASS / 0 FAIL**. Represa/RESOLVED, incidència, auditoria/commit, captures, consulta/paginació, V1/V2, origen de línia sense pont, revalidació/enllaç idempotent i recuperació de fallada de l'enllaç. |
| `run-uc082-query-no-dependencies.php` | **10 PASS / 0 FAIL**. Consulta sense carregar comparadors, permisos, payloads no mutadors i límits. Port de persistència sintètic; no SQL. |
| `uc082-route-boundaries.py` | **6 PASS / 0 FAIL**. Executa les guardes PHP de les rutes: mètode incorrecte 405, flag absent 503 abans de config/PDO. No és una prova HTTP/HMAC. |
| PHP dels 14 fitxers de #992 | **Lint 14/14 PASS**. |
| JS del panell i runner de navegador | **Sintaxi Node PASS**. |
| #926 actualitzada | **27/27 unitàries i 12/12 CLI PASS**, sobre font publicada. |
| #918 actualitzada | **19/19 proves i 11/11 acceptació #997 PASS**, sobre font publicada. |
| `uc082-panel-ui.test.cjs` | **NO EXECUTAT**: Playwright disponible però el binari Chromium no existeix. Fallada de llançament abans de cap cas; no s'ha descarregat cap navegador ni atribuït PASS visual. Prova preparada de paginació, text segur, resposta antiga i permís denegat. |
| Runner MySQL ampliat amb recheck | **PREPARAT / NO EXECUTAT**, mateix banc exclusiu premigrat de la fase anterior. |

Sortida i hashes: [evidència d'aquesta fase](../../05-proves-i-evidencies/UC-082/2026-10-16-query-recheck-v2.txt). No són proves de CI, sessions reals, concurrència InnoDB, HTTP positiu, captura de dades reals, doble host, SMTP, AEAT o hosting. Les verificacions d'entorn ajornades continuen ajornades.

## Estat de la implementació i bloqueig restant

**Codificat i provat localment:** canal CLI, captures acotades d'identitats V2, diagnòstic d'inventaris sense pont, run/items persistents, recuperació, incidència UC-081, consulta d'operador/API, història i revalidació amb dues captures posteriors. Són implementacions en les PR #992/#918/#926, no integració a main ni desplegament.

**Encara absent per donar per completa la UC-082 global:** comparació autoritativa per IDPAG, import i estat de cada inscripció amb cobertura de fons i historial, i el retorn de reparació/verificació econòmica del circuit UC-053. El comparador de #918 segueix essent d'identitats; cap dels canvis d'aquesta fase fa passar aquesta mancança per configuració o proves d'entorn.

S'han contrastat els lectors/projectors de fons existents: la suma per IDPAG no es pot atribuir a cada inscripció d'un PACK/GRUP; un saldo disponible tampoc equival per si sol a total pagat després de transferències, devolucions o consum de fons. No s'ha creat un segon comparador financer ni una reparació paral·lela als fronts UC-053/UC-047. Es manté `ECONOMIC_SCOPE_NOT_VERIFIED`, amb `financially_verified=false` i sense tancament automàtic d'incidències.

### Dependència econòmica concretada abans de la continuació concurrent UC-053

La reconsulta de PR obertes després de publicar `e7c07ff22e5a0e74122a7c9aed23389de1baa876` confirma aquests límits per inspecció estàtica de mètodes i consumidors, no per la mera presència de classes:

| Fitxer / font fixada | Recorregut comprovat i dependència pendent |
| --- | --- |
| `OrdinaryEnrollmentPaymentProjection.php`, #903 `fbb3e7977703031fc719317368dfbe58dc37216d`, blob `0517dd79bdeb1d2ca25ff2f4780a751f529eefb6` | `sync()` adquireix locks i transaccions, crida el **privat** `readTargets()` i escriu PAGAMENT/DATA PAG/INSC CURS. `readTargets()` concilia assignacions confirmades amb lots i línia d'origen per matrícula; rebutja altres factures emeses, famílies especials i moviments de lifecycle. No hi ha entrada pública de captura read-only per UC-082. Executar `sync()` per obtenir una previsualització mutaria WEB. Adaptació del contracte al front propietari #903; no es copia el seu algorisme en un nou comparador. |
| `CourseLegacyPaymentSyncService.php`, main blob `496bb255a99dd1727abbf7968759c792eea455ba` i adaptació a #903 | El camí main agrega per IDPAG i limita per A_PAGAR; la #903 hi afegeix el handoff al projector de lots. Aquella suma no és un oracle read-only d'atribució per inscripció i la correcció en branca no es declara integrada. No es restaura ni es duplica aquesta via. |
| `SharedReceiptLegacyLedgerPolicy.php`, main blob `779eed96bd87e5df9c6475197eecce4a095f9652`; consumidor `SharedReceiptLegacyProjectionService.php`, blob `070806ae3af589d2da38b3aff4c4f7f2e624c850` | `verify()` exigeix la família completa, lots originals verificats i CHARGE confirmats; REFUND/COMPENSATION/ajustos no són admesos en aquest contracte. El consumidor escriu WEB després de verificar. El seu resultat no pot qualificar com a conciliat un historial transformat ni el subconjunt d'una família. Cal contracte de lectura i cobertura de lifecycle al productor corresponent. |
| #946 `1579155deca390e8cf64db44ef6db05648faa41a` | Nova revisió del front UC-047: resum documental versionat, journal, recuperació i consumidors. Les migracions proposades continuen sense aplicar aquí. No aporta un comparador econòmic universal ni el coordinador de resolució UC-053; cap fitxer seu modificat. La fotografia anterior #946 es conserva com a històric. |
| #918 `f9e673df00c8a704079ff2bd5102675ba1a3878d`; #997 `49e38d1521d84c2ed9323e99760f66605958e68d` | Inspector d'identitats i acceptació de cobertura, respectivament. El retorn de reparació UC-053, el criteri de resolució econòmica i el consumidor d'un contracte financer complet segueixen pendents. El PASS d'inventari no acredita aquesta funcionalitat. |

Aquesta és una dependència de **codi i contracte**, addicional a configuració i proves d'entorn. No s'ha demanat un nou criteri de repartiment: les regles vigents de procedència individual i conservació d'historial es mantenen. La instrucció de no crear implementacions competidores impedeix resoldre aquest buit copiant aquests mètodes en la #992. No es marca la UC global com a implementada ni acabada.

**Pendents separats:** integrar les branques quan s'autoritzi; completar aquell productor econòmic/retorn UC-053 i el transport real d'avisos; verificar MySQL, sessió/HMAC/CSRF, navegador, concurrència, captures i hosting. No s'ha fet merge, migració, desplegament, FTP o activació de flags. La UC global no es declara acabada per haver completat aquest increment.
