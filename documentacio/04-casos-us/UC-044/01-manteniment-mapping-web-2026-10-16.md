# UC-044 · Implementació del manteniment documental WEB

> **VIGÈNCIA (29/10/2026):** aquest dossier conserva l'especificació del codi de la candidata del 16/10 i tres Mermaid (activitat, seqüència, classes) encara útils com a referència de components. Les expressions «no integrat a main», «prohibició de merge» i «codi de #930 només en branca» són **històriques** i han quedat **SUPERADES exclusivament pel merge confirmat de [#1329](https://github.com/orgmeriemprismacat-del/verifactu/pull/1329)**, `76261957de7c39f780273b360e017fcf69965779`. La vista consolidada és [README](README.md), [auditoria 12](12-auditoria-documental-i-matriu-2026-10-29.md), [UML complementari 13](13-uml-complementari-main-2026-10-29.md), [API 14](14-contracte-api-seguretat-2026-10-29.md). **Hosting, migracions efectives i activació continuen no acreditats.** Els SHA i resultats antics no es reinterpreten com proves actuals. La referència històrica a apartats «3.5/3.6» del contracte WEB no és la numeració vigent: utilitzar [seccions 3 i 4 del contracte](../../05-bases-de-dades/CONTRACTE-WEB-FACT-RELS-GRUP-FACTURA-SIF-2026-10-11.md).

## Tall, mandat i regla aplicable

**Main revisat:** `ac7ca979e6e9019bf425f60054038c9f60a8b6d4`, arbre `4acbe126b9719c44bcd8c030f28129cff73d4df5`.
**Head UC-044 anterior:** `348e8fbd243fe9251ed0652663bd8abfb3e000d3`.
**Autorització de desenvolupament:** Meriem, 16/10/2026, «continuem fins a accabar d'implementar el cas d'ús». Manté la prohibició expressa de merge, desplegament, FTP, migracions i activacions.

No s'aprova aquí una política fiscal nova. Es materialitza el contracte vigent de mapping WEB: manteniment manual amb verificació SIF i historial immutable separat abans/després, actor, motiu i resultat. Referències: `AGENTS.md`, `DEC-GOV-2026-10-11-01`, registre canònic i [contracte WEB.fact_rels](../../05-bases-de-dades/CONTRACTE-WEB-FACT-RELS-GRUP-FACTURA-SIF-2026-10-11.md), apartats 3.5/3.6 i 4. Les ampliacions no cobertes per aquest contracte no es donen per aprovades.

**SUPERADA PER aquesta implementació en branca:** l'afirmació del dossier anterior que no hi ha servei, adaptador, pantalla o historial per al manteniment del mapping WEB. Continua essent certa a main fins a integrar #930. Les conclusions antigues i els seus SHA es conserven com a històric.

## Accions implementades i límits

| Acció | Comportament executable |
|---|---|
| Consultar | Factura, relacions SIF directes/resoltes, línies referenciades, matrícules/grups WEB i vincles documentals del mateix UUID. Mostra NULL, no inventa una equivalència. |
| Marcar per revisar | `MARK_REVIEW`: conserva UUID, grup, tipus i clau; posa únicament `SYNC_STATE=REVIEW_REQUIRED`, amb confirmació i historial. També disponible per a un document històric sense donar-lo per verificat. |
| Verificar | `VERIFY_LINK`: comprova tipus documental, fonts SIF explícites, línia si existeix, matrícules i unicitat d'àmbit ANY/ENTITAT; només verifica un grup justificat. |
| Corregir grup | `REPAIR_GROUP`: el destí ha de ser un grup justificat per fonts SIF explícites i matrícules WEB concordants. Rebutja parell grup-document duplicat i canvis d'origen, UUID, tipus o clau. Historial anterior conservat fora del pont. |
| Reintent | Mateixa clau i mateix actor/payload material: retorna el resultat o recupera el rebut WEB. Clau amb contingut diferent: 409. Nova petició HMAC per cada intent HTTP. |
| Historial | Paginació estable de 50 elements per UUID, cursor per item dins la mateixa factura, actor, rol, motiu, correlació, abans/després i estat. No retorna claus HMAC ni credencials. |

Una relació de grup no concedeix accés individual al PDF. Imports, pagaments, factura, línies, registres, hash chain, AEAT i `sif.fact_rels` romanen fora de l'escriptura d'aquest manteniment. Un document històric no es verifica amb la política de factures noves. Sense grup SIF explícit, amb una font desapareguda o contradictòria, grup reutilitzat entre àmbits o línia aliena, el sistema bloqueja la verificació/correcció; no reconstrueix dades fiscalment desconegudes.

**Dependències de codi fora d'aquest lot:** generació d'un grup absent en altes específiques, creació/reobertura de vincles via outbox #838/UC-053, reparació d'origen fiscal via UC-074, reconciliació històrica UC-011 i resum postcommit #946. No són funcions implementades pel fet d'existir aquesta pantalla.

## Pàgina, apartats i rutes

| Entrada/apartat | Ruta, consumidors i controls |
|---|---|
| Pàgina d'operador | `intranet/facturacio-relacions.php`, GET; flag UI inactiu per defecte, sessió, refresc de rols i ACL de `/alumnes/factura/`. No s'afegeix una ruta de menú o reescriptura d'Apache. |
| Consulta d'origen/vincles | JS canònic nou `intranet/js/facturacio-relacions.js` → proxy POST → API SIF; taules amb `textContent`, sense inserir HTML de les dades. |
| Preview/confirmació | Mateix proxy, CSRF propi de 2 h i Same Origin. Confirmació booleana estricta, motiu estructurat, fingerprint complet i clau idempotent. L'ACL d'edició i el rol de manteniment es tornen a exigir al POST. |
| Historial | Mateix proxy/API, acció `history` i `before_item` opcional. El cursor ha de pertànyer a la factura consultada. |
| Proxy | `intranet/ajax/sif/sifFactRelations.php`; màxim 16 KiB JSON. Actor/rols provenen de sessió refrescada, no del payload. Reutilitza el transport canònic `SifInternalIncidentClient` amb URL/path injectats; no duplica el signer. |
| API | `sif/public/api/fact-relations/manage.php`, POST signat a aquest path exacte. Flag SIF inactiu per defecte, HMAC existent, anti-replay i rols independents de consulta/manteniment. Errors de PDO/configuració no es mostren. |
| Diagnòstic anterior | `sif/scripts/inspect-fact-relations-uc044.php` continua DEV/read-only, sempre REVIEW_REQUIRED i sense permisos de mutació; no es converteix en el mantenidor. |

El client signat conserva HTTPS, host PAY permès i coincidència d'entorn. No s'exposen secrets al navegador. Cap rol real s'ha afegit ni assignat a ningú.

## Persistència, recuperació i concurrència

**SIF:** `fact_relation_maintenance_command` registra una ordre/item per run, clau material, intent immutable i resultat. Els identificadors propis `UUID_RUN`/`UUID_ITEM` no alteren `reconciliation_run/item`, propietat dels fronts de conciliació. Preparació i finalització escriuen també `sif_audit_event` i `operational_event`, amb impacte fiscal/econòmic NONE.

**WEB:** `fact_relation_maintenance_event` conserva el rebut immutable de l'operació, snapshots abans/després, actor/rol, motiu i correlació. L'UPDATE del mapping i aquest INSERT es confirmen en **la mateixa transacció WEB**. El pont no rep columnes fiscals ni d'auditoria addicionals. La migració preparada inclou triggers que rebutgen UPDATE/DELETE de l'historial; el compte d'aplicació ha de tenir només SELECT/INSERT sobre aquesta taula.

**Dues transaccions locals; cap atomicitat distribuïda declarada:**

1. Es persisteix l'intent PREPARED i l'auditoria al SIF abans d'escriure WEB.
2. Es bloqueja el command al SIF; dos executors del mateix item se serialitzen.
3. Si WEB ja té un rebut del mateix item/hash, es recupera **abans** de tornar a llegir l'origen actual. Un canvi acadèmic posterior no encalla una correcció ja confirmada.
4. Sense rebut, es rellegeix la factura i es bloquegen les matrícules/grups/vincles WEB en ordre compatible amb el writer. Es revalida tot el fingerprint i la política al servidor.
5. S'actualitzen exclusivament grup/estat, es comprova `rowCount`, es rellegeix la fila i s'insereix el rebut. WEB fa commit.
6. SIF registra resultat i audits i fa commit. Si aquest segon pas falla, l'intent queda recuperable; no s'inventa un rollback distribuït.

Conflicte de versió/font o postcondició: rollback WEB i resultat durable REVIEW_REQUIRED al SIF. Error transitori: cap èxit, intent PREPARED recuperable amb la mateixa clau. Després de commit WEB o HTTP ambigu, el rebut evita una segona escriptura. Un replay ja completat retorna resultat **històric**, no certifica l'estat actual del mapping.

El navegador conserva el payload pendent a `sessionStorage`, separat per hash d'actor, abans d'enviar la confirmació. Deshabilita la preparació d'una operació nova si el resultat és ambigu i permet reintentar exactament la mateixa, també després de recarregar. Mai utilitza la resposta del navegador com a prova de cobrament/factura.

## UML executable i futur separat

```mermaid
classDiagram
  class FactRelationMaintenanceService
  class FactRelationMaintenancePolicy
  class FactRelationMaintenanceStore
  class PdoFactRelationMaintenanceStore
  FactRelationMaintenanceService --> FactRelationMaintenancePolicy : revalida
  FactRelationMaintenanceService --> FactRelationMaintenanceStore : persisteix
  FactRelationMaintenanceStore <|.. PdoFactRelationMaintenanceStore
```

```mermaid
sequenceDiagram
  participant O as Operador
  participant I as Intranet
  participant S as SIF
  participant W as WEB
  O->>I: Consulta i previsualització
  I->>S: POST signat amb actor i rols
  S->>W: Lectura d'origen i mapping
  S-->>I: Canvi previst i fingerprint
  O->>I: Confirma amb motiu
  I->>S: Mateixa ordre material
  S->>S: Commit PREPARED i audit
  S->>W: Locks, revalidació, UPDATE i rebut
  alt WEB confirmada
    W-->>S: Rebut durable
    S->>S: Commit resultat i audit
    S-->>I: APPLIED o NO_CHANGE
  else Error o resposta perduda
    S-->>I: Error, reintentar mateixa clau
    I->>S: Nova petició signada, mateixa ordre
    S->>W: Recupera rebut o revalida abans d'aplicar
  end
```

```mermaid
flowchart TD
  A["Identitat, ACL, origen i CSRF"] --> B{"Autoritzat?"}
  B -->|No| X["Accés denegat"]
  B -->|Sí| C["Consultar origen i mapping"]
  C --> D["Previsualitzar acció"]
  D --> E{"Confirmació humana?"}
  E -->|No| C
  E -->|Sí| F["Persistir intent i revalidar sota locks"]
  F --> G{"Resultat"}
  G -->|Confirmat| H["Historial i reconsulta actual"]
  G -->|Conflicte| C
  G -->|Ambigu| R["Reintentar mateixa ordre"]
  R --> F
```

Aquest UML descriu el codi de #930 després d'aquest lot, no main ni PROD. El disseny futur de correcció fiscal/conciliació de lots de les fitxes històriques continua separat: no s'hi dibuixa un executor que no s'ha implementat.

## Procedència, promoció i fronts

- Nous: contracte de store, política, servei, adapter PDO, API, access boundary, proxy, pàgina/JS, migracions preparades i tests específics. Implementació a les carpetes canòniques, sense desenvolupar a codi-drive.
- Els repositoris de lectura/auditoria, el transport signat, l'ACL i els escriptors de main continuen conservats. **SUPERADA PER [la reauditoria de main i la correcció de l'inspector DEV](02-reauditoria-main-d86dbe-2026-10-16.md):** la frase històrica «quatre PHP de diagnòstic de #930 conservats byte a byte»; el CLI `inspect-fact-relations-uc044.php` ara normalitza la cerca del UUID WEB `ascii_bin`, amb regressió pròpia. La pantalla legacy continua substituïda; cap mutador antic restaurat.
- #838 MERGED: planner amb ENTITAT NULL i writer/outbox; dependència integrada al main revisat. S'utilitza el planner, no es crea un writer automàtic competidor.
- #946 OPEN: resum llegat; cap fitxer seu modificat.
- #997 OPEN: recompte durable del worker de mapping; no es modifica el worker ni es pressuposa integrada aquesta correcció.
- #918/#926/#992 i #876: diagnòstic/identitat de lots i lector específic, sense duplicació.

**Reconciliació de branca:** es prepara el lot sobre el main revisat, conservant els cinc paths previs de #930. L'head anterior queda preservat a `archive/uc044-before-maintenance-20261016-348e8fbd`; la mateixa PR és la candidata. No és un merge a main. Els SHA finals i l'evidència de publicació consten a la PR.

## Configuració posterior, sense secrets ni activació

| Component | Configuració necessària abans d'usar-lo |
|---|---|
| PAY/SIF | `SIF_UC044_ENABLED` inactiu per defecte; `SIF_UC044_READ_ROLES` i `SIF_UC044_WRITE_ROLES` sense cap rol per omissió. HMAC existent i configuració SIF de l'entorn. |
| Connexió WEB del mantenidor | `SIF_UC044_WEB_DSN`, `SIF_UC044_WEB_USER`, `SIF_UC044_WEB_PASSWORD`, independents dels comptes de diagnòstic. El loader privat existent les admet pel prefix SIF_. |
| Intranet | `SIF_UC044_UI_ENABLED` inactiu per defecte; `SIF_UC044_API_URL`, rols de consulta/manteniment, HMAC privat existent i `INTRANET_ALLOWED_ORIGINS` de l'entorn. |
| Parella física | DEV sif_dev/web_dev, PRE sif_pre/web_pre, PROD factures/gestio mentre no hi hagi cutover aprovat a web. No es pressuposa una BD WEB TEST oficial. |
| SIF DDL | `sif/database/migrations/2026_10_16_000044_add_fact_relation_maintenance_commands.sql`, només preparat. |
| WEB DDL | `web/database/migrations/2026_10_16_000044_add_fact_relation_maintenance_history.sql`, només preparat. |

Preflight runtime: parella física exacta, transaccions pròpies i InnoDB de totes les taules implicades. Verificació DBA posterior: índexs, privilegis per columna i absència de DELETE/DDL sobre els comptes del mantenidor; triggers d'immutabilitat; motor real d'inscripcions i fact_rels. No s'ha aplicat cap DDL ni GRANT. No donar TRIGGER a l'aplicació només per inspeccionar els guards: MySQL restringeix la visibilitat d'INFORMATION_SCHEMA.TRIGGERS a aquest privilegi ([font oficial MySQL 8](https://dev.mysql.com/doc/refman/8.0/en/information-schema-triggers-table.html)).

L'API revalida el nou compte WEB amb `SifDatabaseCredentialBoundary` abans d'obrir-lo: mateixa decisió existent de noms de BD per entorn i contrasenyes independents SIF/WEB/INTRA; cap lògica competidora de credencials. La configuració privada real continua sense verificar.

La migració WEB històrica comunicada com a poblada el 13/10 no es reobre com a pendent. Aquestes dues migracions noves són exclusivament la infraestructura de manteniment auditat preparada avui.

## Verificació i criteri de tancament

L'[evidència local](../../05-proves-i-evidencies/UC-044/2026-10-16-maintenance-local.log) recull versions, ordres, exit codes i resultats sobre els fitxers publicats. S'executen política/servei/PDO adapter reals amb dades i transaccions simulades, límits d'accés, gates d'entrada i el JS en V8 amb DOM/fetch simulats. No és MySQL, HTTP, navegador ni hosting.

**Proves d'entorn encara NO EXECUTADES:** aplicació dels DDL amb autorització; GRANT i triggers reals; sessions/rols/CSRF/HMAC end-to-end; dos operadors i worker simultanis; deadlock i timeout; caiguda de connexió en cada commit; recuperació amb el mateix item; constraints/índexs i dades històriques reals; navegador i recàrrega amb resultat ambigu; parelles de BD i no accés a altres entorns. Les verificacions expressament diferides es mantenen per al final autoritzat. No es fan proves de diners, AEAT, SMTP o documents per deducció d'aquests PASS.

**Codi implementat en branca per a les accions enumerades. No hi ha autorització operativa. UC-044 no es declara acabada globalment:** resta integrar la candidata quan s'autoritzi, verificar el circuit real i resoldre amb els fronts propietaris els errors d'origen/conciliació que no admeten una correcció documental local.

## Automatització de les regressions i publicació

El commit de codi `2f294d8a070562447f47344ce72b91f44313521b` conserva el main revisat com a pare i només afegeix 24 paths UC-044. L'head anterior es conserva a la branca archive indicada; no s'ha fusionat a main.

`.github/workflows/uc044-maintenance-checks.yml` connecta els set runners locals a un job offline independent, sense serveis MySQL, secrets ni activacions. No es modifica cap workflow compartit dels altres fronts. YAML parsejat localment, set rutes comprovades i flags UC-044 explícitament a 0. L'execució GitHub del nou HEAD es consulta a la PR; aquest wiring no és un PASS de CI per si sol. Els hashes del log fixen els bytes del codi provat; les addendes documentals posteriors no canvien aquests PHP/JS.
