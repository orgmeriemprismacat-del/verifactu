# INTRA RBAC — enduriment de la proposta, sense aplicació (29/10/2026)

**Estat:** IMPLEMENTAT en candidata de revisió, **NO aplicat** a cap BD, **NO activat** a l'autoritzador. Aquest lot parteix del front de migració #1410 a `5c825384824a3de37816dfe52697b1067e5ad8fa`. No modifica `main`, `original/`, `codi-drive/`, credencials ni el generador de dades base.

## Propietat i límits

- Únic propietari de generació de propostes: `scripts/migration/prepare_intra_rbac_backfill.py`. `generate_private_intra_delta.py` només prepara dades base i remet la revisió de permisos al front existent. No es crea cap segon motor RBAC.
- Font obligatòria: export **actual i posterior a la còpia de dades**, obtingut amb `export_intra_rbac_snapshot.py` o diagnòstic de lectura ja existent; mai el dump inicial buit com a font canònica per al backfill.
- `--compare-current` compara una segona reexportació privada íntegra i bloqueja el SQL si el destí ha canviat. El digest lògic ordena files segons PK, evitant falsos canvis per l'ordre de JSON_ARRAYAGG.
- El candidat SQL inclou un preflight conjunt de **quatre taules base i tres taules normalitzades**, amb recompte i comprovació exacta dels IDs/ACL/permissions revisats. `NULL` i `''` no són equivalents.
- Cada INSERT conserva la comprovació del camp d'origen i del rol existent, a més de `NOT EXISTS`; immediatament després captura `ROW_COUNT()`. Qualsevol zero o recompte inesperat exigeix REVIEW. També hi ha postflight conjunt de la simulació.
- **El SQL generat conté sempre ROLLBACK.** No és un aplicador, no té via aprovada de COMMIT i no certifica privilegis concedits. Sense bloqueig de writers, cap gate de simulació garanteix una futura aplicació concurrent.
- `funcionalitats.ROLS → READ` continua sense aprovació semàntica: les files es compten en el report però **no s'emeten ni tan sols en la simulació per defecte**. L'opció `--include-function-read-candidate` o l'àlies històric `--approve-function-read` només inclouen la hipòtesi en un ROLLBACK, mai constitueixen aprovació.
- `--partial-known-only` manté `REVIEW_REMAINING` per a cada ACL amb tokens desconeguts. No crea rols, no resol el significat i no activa permisos.

## Evidència privada de la font històrica

Dump `intranet_prisma (3).sql` SHA-256 `9bfb0551673f81351d24d172195c7590da2cc9065b7058c12ed36183ec37b80d`. En una comprovació local sense publicar identificadors, **13 rols**, 32 usuaris, 109 apartats i 44 funcionalitats; parelles candidates conegudes: **54** usuari-rol, **596** permisos d'apartat, **87** READ hipotètics. **Nou camps ACL** continuen anòmals, rols inexistents **10/11/12/72**, sense aprovació de reconstrucció. Els recomptes històrics 49/577/81 estaven desfasats i es corregeixen només com a informació.

## Validacions i proves pendents

El desenvolupament local previ d'aquest enduriment s'ha contrastat amb **23 tests sintètics Python PASS**, i un check offline de la font privada que verifica recomptes i que cap READ de funcionalitats apareix per defecte als candidats. **Aquesta evidència local no és una prova executada sobre els blobs remots d'aquesta branca.** La suite versionada aquí també requereix execució al mateix SHA, més assaig de la sintaxi SQL en **MySQL8 local descartable**. No hi ha proves de BD real, hosting, login HTTP, navegació ni revocació amb MySQL real/cutover. La revocació de sessió i notificacions sí té proves PHP sintètiques.

## Decisió i ordre pendent

1. Revalidar HEAD de #1410, decisions, fonts i hash del destí real; no confondre snapshots d'origen amb destí actual.
2. Revisar conflictes preexistents, dades zero, integritat d'entitats i còpia base amb `PASSWORD=''`, `params.VALOR=''`; provar i verificar en clon abans de demanar qualsevol aplicació real.
3. Reexportar el destí després de la còpia; executar l'analitzador i obtenir report privat de totes les anomalies; mai interpretar zero files inserides com a èxit.
4. Obtenir aprovació expressa i versionada de la semàntica dels READ de funcionalitats i dels ACL desconeguts, abans de crear un eventual **executor diferenciat** amb locks, quiescència, revalidació i postflight.
5. Preparar comptes/configuració només DEV i comprovar consumidors reals: `usuaris.ROLS`/menú legacy versus `intra_user_role` de notificacions. Cap activació d'autoritzador fins a acceptació independent.
6. Només llavors, amb autorització expressa posterior, valorar migració, desplegament i integració. Aquest lot **NO-GO per aplicar permisos**.

**Invariants:** no SQL a BDs reals, no dades personals ni secrets versionats, no canvis a `gestio.intranet`, no fusió de #1410.

## Continuació de l'auditoria: paritat real de grants i consumidors (29/10)

S'ha ampliat **el diagnòstic existent** `intranet/database/diagnostics/2026_10_29_intra_dev_rbac_readonly.sql`, no s'ha creat cap segon normalitzador ni cap SQL d'aplicació. Consulta les quatre fonts legacy i les tres taules normalitzades, compara les parelles derivables en **ambdues direccions** i publica únicament recomptes: `MISSING_CANDIDATE`, `EXTRA_EXISTING_GRANT`, tokens invàlids/desconeguts/repetits, overflow i `REVIEW_FUNCTION_READ_SEMANTICS` fins i tot per READ preexistents. La consulta preserva literalment rol ID 0, no accepta `01` com a rol 1 i no projecta credencials ni noms. `PASSWORD` i `params.VALOR` només es consulten per **recompte de revisió d'origen**, no per concloure que una credencial DEV pròpia sigui productiva.

**Contracte del consumidor, verificat al codi canònic:**

| Consumidor existent | Font llegida | Conseqüència |
|---|---|---|
| `intranet/inc/comprovarSessio.php:70-125` | `usuaris.PASSWORD, ROLS, MENU_EXT` | Sessió encara legacy, no utilitza `intra_user_role`. |
| `intranet/LegacyInvoiceReadAuthorization.php:16-33` + `intranet/Usuari.php:93-106` | `apartats.ROLS_VISUALITZAR`; comparació de rols amb `==` | La comprovació legacy no és equivalent a una comparació canònica estricta. PHP 8.4 confirma `'1' == '01'` i `'0' == '00'`; no activar cutover sense prova de compatibilitat/revocació. |
| `intranet/NotificationAudienceResolver.php:48-81,104-126` | `intra_user_role`, `rols.ROL` per nom en majúscules | Requereix paritat de membres/rols i revisió dels noms duplicats, no només IDs. |
| `intranet/InvoiceReadDatabaseConnection.php:16-63` | DSN `SIF_LEGACY_DB` per `web_dev` i `SIF_LEGACY_INTRANET_DB` per `intra_dev` quan `SIF_ENV=development` | Connexions DEV configurables; no implica que el login pugui funcionar amb `PASSWORD=''`. |

Les marques `funcionalitats.APARTAT`, `ID_APARTAT_FUNCIO` i `ID_FUNCIO` tenen significats encara no acreditats com a FK; el diagnòstic informa de referències candidates sense crear relacions. Al dump pinat, 16/44 valors d'`APARTAT` no coincideixen amb `apartats.ID`, però **no es qualifiquen com a orfes fins a confirmar-ne el domini funcional**. El vincle d'`entitats.ID_RESP` continua amb 1 absència verificada a l'origen.

**Proves noves verificades sobre els dos blobs exactes de GitHub:** el SQL de diagnòstic i `scripts/migration/tests/test_intra_rbac_parity_readonly.py` s'han reproduït byte a byte en laboratori local, s'ha comprovat el Git blob SHA i s'han executat **8/8 tests estàtics PASS**. Cobreixen SELECT-only, exclusió de la intranet antiga, absència de grants/DDL, comprovació en ambdós sentits, READ semàntic pendent, tokens no canònics i un sol bloc de diagnòstic. **No equivalen a execució SQL MySQL8**, ni demostren que `intra_dev` estigui poblat o que els lectors runtime utilitzin tots la mateixa autorització.

**Estat de la continuació:** DOCUMENTAT / IMPLEMENTAT en candidata / PROVAT estàticament (set proves exactes) / MySQL8 i consumidor pendents / DESPLEGAT: NO. Les decisions ACL i READ continuen **PENDENT DE DECISIÓ**, sense aplicació de permisos, canvi de credencials o merge.

**Control de destí encara buit (addenda):** s'han afegit quatre indicadors `BASE_*_EMPTY_BLOCKER` per impedir que unes taules `rols/usuaris/apartats/funcionalitats` buides es confonguin amb «cap permís pendent». Un zero en aquests comptadors només acredita que hi ha alguna fila, **no** la completitud de la còpia: cal confrontar IDs i valors amb el snapshot original i el postflight tipat. Les consultes són SELECT-only i no contenen aplicació ni COMMIT. El test estàtic nou cobreix aquest cas, amb SHA del SQL/test exactament verificats.

## Prova del consumidor PHP exacte i paritat sobre dump original

Aquesta continuació afegeix una prova sintètica pura al front de regressions: `scripts/migration/tests/test_intra_rbac_legacy_php_semantics.php`, que carrega **la classe existent** `intranet/Usuari.php` i caracteritza `replaceRols` / `tePermisVisualitzacio`. Nou comprovacions PHP PASS: cinc caracteritzacions inicials, tres proves de revocació de rols de sessió i una denegació per sessió buida. Els dos blobs de font són `1b24e7839b3950be3ec9449f7a32bfa79a143e91` (classe) i `b743c40e49ca443dbb2642b244e36ee2406ca6fe` (test), verificats byte a byte contra GitHub. No existeix ni s'emet cap dret nou.

Prova addicional **offline i privada**, amb font històrica `intranet_prisma (3).sql` SHA-256 `9bfb0551673f81351d24d172195c7590da2cc9065b7058c12ed36183ec37b80d`:

- 32 usuaris × 109 apartats × 3 camps ACL (`ROLS_VISUALITZAR`, `ROLS_EDITAR`, `ROLS_ENVIAR_MSG`) = **10.464 comparacions**.
- Resultat del consumidor PHP real `Usuari::replaceRols` + `Usuari::tePermisVisualitzacio`: **4.254 coincidències d'accés**; les parelles de rol canòniques conegudes donen igualment **4.254**.
- Divergències `legacy_only=0`, `normalized_only=0` **per a aquest dump i intersecció de rols**.
- Sentinella sintètic amb usuari `1` i ACL `01`: el PHP legacy autoritza amb `==`, el rol canònic rebutja `01`. Confirma que la prova és capaç de detectar almenys aquesta classe de discrepància quan apareix.

**Limitacions explícites:** no és una prova de `intra_dev` poblada, ni d'assignació/consumidor `funcionalitats.ROLS`, ni de tots els endpoints d'escriptura, revocació en sessió o configuració DEV. La comparació dels camps `ROLS_EDITAR` i `ROLS_ENVIAR_MSG` comprova només la intersecció d'IDs, **no el comportament dels autoritzadors d'edició o enviament**. Els nou ACL anòmals, els rols inexistents 10/11/12/72 i el significat de `funcionalitats.ROLS → READ` continuen en REVIEW; aquest resultat no aprova cap dret.

L'objectiu és conservar evidència positiva sense confondre-la amb un cutover autoritzat: **el consumidor legacy no s'ha modificat, no hi ha aplicació de permisos ni secrets copiats**.

## Desglossament verificat dels nou ACL amb revisió pendent

La lectura del dump original pinat, sense publicar noms ni identificadors de persones, confirma **9 camps** (no nou rols o nou permisos aprovats), en **7 recursos**:

| Taula/camp original | Camps amb anomalia | Tipus concret |
| --- | ---: | --- |
| `usuaris.ROLS` | 2 | Referències a rols inexistents **12** i **72**. Afecten les identitats legacy; no inventar el catàleg. |
| `apartats.ROLS_VISUALITZAR` | 3 | Un token buit en cadascun. No corregir automàticament separadors. |
| `apartats.ROLS_EDITAR` | 2 | Un token buit en cadascun. No inferir cap escriptura addicional. |
| `apartats.ROLS_ENVIAR_MSG` | 0 | Cap anomalia de token en aquesta font. |
| `funcionalitats.ROLS` | 2 | Referències inexistents **10** i **11**; a més, el significat de READ segueix **pendent**. |

En total: **4 referències a rols inexistents** i **5 tokens buits**, sense duplicats de token de rol vàlid en aquest dump. El rol `0` existeix i continua essent vàlid. Els camps poden contenir rols coneguts al costat d'anomalies: la proposta parcial manté el subconjunt conegut només per revisió, i les altres ocurrències queden `REVIEW_REMAINING`.

Aquest desglossament és una proposta de resolució **per camp i font**, no una aprovació semàntica ni una ordre de modificació del registre original.

## Prova funcional de revocació de notificacions — consumidor existent, sense BD

S'ha executat `scripts/migration/tests/test_intra_rbac_notification_revocation_fake_mysqli.php` (nou) contra `intranet/NotificationAudienceResolver.php` **sense modificar aquesta classe**. La prova carrega el PHP original, git blob `31a87d629cdbe6a371f851c68a0c74d282e46886`, amb una implementació sintètica de `mysqli` accessible únicament amb `php -n`; mai fa connexions ni escriu.

**15 assercions executades correctament** amb els blobs exactes de GitHub `5ea4b78d680057914840aea6681aea68f8e9bbc9` (test) i `31a87d629cdbe6a371f851c68a0c74d282e46886` (lector):
- Sense `intra_user_role` no hi ha dret a consultar avisos, encara que la notificació històrica existeixi.
- Assignar el rol normalitzat configurat autoritza només els orígens expressament previstos.
- Revocar el rol normalitzat impedeix **a la consulta següent** tant veure l'origen com seleccionar el destinatari.
- Una llista de política buida o un origen desconegut no concedeixen drets.
- Rol de configuració no canònic, rol injectat, ID d'usuari invàlid i fallada de charset no autoritzen.
- Més de 100 destinataris es rebutgen, no es trunquen silenciosament.

**Conseqüència de migració:** `intra_user_role` no és una dada d'arxiu inert: quan s'insereixen files normalitzades, el lector de notificacions *ja pot fer-les servir*. Per tant, el backfill de la taula s'ha de tractar com un **canvi d'accés**; s'ha de mantenir totalment separat de la còpia de dades no fiscals de la PR #1410. Ni un rol existent ni un subconjunt de rol conegut aproven per si sols l'activació. Cap prova PHP sintètica no substitueix l'assaig MySQL8 ni la revisió dels principals autoritzadors.

**Requisit de tancament:** registrar la semàntica dels rols, completar la reconciliació de les nou ACL, reexportar el destí després de la còpia i fer un assaig de revocació amb BD de laboratori; exigir una autorització explícita posterior abans d'aplicar grants o activar consumidors. Les 32 contrasenyes i 39 valors `params` copiats en buit **inhabiliten el login DEV preexistent** fins que es configuren credencials pròpies, diferents de producció; no es restauren xifrats antics per superar el gate.

**Codi:** IMPLEMENTAT a #1427. **Proves:** 15/15 PASS amb simulació de BD, PHP 8.4, sense extensió mysqli real, 2 fonts exactes Git blob verificades. **MySQL8/HTTP/host/revocació end-to-end:** PENDENT. **Cap escriptura real, credencial, activació, merge o desplegament.**

## Frontera operativa per fases: dades base ≠ permisos ≠ login

No es crea un nou aplicador: continuen essent propietaris els instruments de #1410
(`prepare_four_db_migration.py`, `nonfiscal_batch_runner.py`,
`reconcile_current_copy_targets.py`, `export_intra_rbac_snapshot.py`)
i l'únic generador ACL `prepare_intra_rbac_backfill.py`.

| Fase | Condició mínima verificable | Estat d'avui |
| --- | --- | --- |
| 1. Estructura | Comparació de les 17 taules de `intra_dev` i els índexs/FK reals, DDL additiu guardat; sense segona intranet | Candidat i assajat en laboratori #1410, **no aplicat** al hosting |
| 2. Còpia dades base, **sense RBAC** | Preflight fonts + export actual; IDs i PK sense conflicte; 32 `PASSWORD` i 39 `params.VALOR` inerts; lot verificat i export posterior sense absències/divergències; resoldre les tres dates zero amb política documentada | Laboratori #1410 informa **1.893** en política review o **1.896** en preserve-legacy; hosting no verificat |
| 3. Revisió de permisos | Export de les set taules des de destí postcòpia; absència de grants extra, 9 ACL revisades i significat `funcionalitats.ROLS → READ` aprovat amb registre de decisió; cap `COMMIT` del SQL de simulació | **NO-GO per aplicar** |
| 4. Accés DEV i revocació | Credencials exclusivament DEV, configuració WEB/INTRA separada, login HTTP; paritat i revocació en `NotificationAudienceResolver` amb MySQL8 real, a més dels lectors legacy | **NO-GO per activar** |
| 5. Cutover | Acceptació explícita dels propietaris, postflight complet i evidència E2E; cap deducció de permisos des de proves de dades | **NO-GO** |

**No bloquejar per error la preparació de dades amb la semàntica READ de funcionalitats:**
el generador de dades base de #1410 ja deixa `intra_user_role`,
`intra_apartat_permission` i `intra_role_permission` **fora** dels seus lots.
Això permet un **assaig de còpia sense permisos** en laboratori, però no dóna
autorització per aplicar-lo al destí real ni per anunciar login operatiu.
Després de copiar, cal una reexportació real i una acceptació independent.

El consumidor `NotificationAudienceResolver.php` fa consultes sobre
`intra_user_role` quan està en ús; omplir-la és un **canvi potencial de drets**,
no un simple backfill administratiu.

Prova offline reproduïble sobre el codi propietari, sense MySQL:
`bash scripts/migration/tests/run-intra-rbac-consumers-offline.sh`.
En la versió exacta verificada: **8 proves Python**, **9 assercions PHP legacy**,
**15 assercions PHP del consumidor de notificacions**, **4 lints PHP** (32 comprovacions i quatre lints):
totes PASS. El runner i els set fitxers que utilitza són byte-idèntics als
blobs de GitHub comprovats. Aquesta prova és **sintètica**; no verifica cap
grup d'usuaris del servidor ni credencial, MySQL real, HTTP o permís concedit.

**Decisions encara necessàries:** resolució de les nou anomalies ACL per camp,
aprovació o descart de la semàntica READ de funcionalitats, política de les tres
dates zero, política de comptes DEV específics i tractament de la referència
`entitats.ID_RESP` sense històric corresponent. No hi ha decisions implícites.

## Simulació SQL RBAC en MySQL8 aïllat — implementació i gates

S'ha ampliat **el mateix generador canònic** `scripts/migration/prepare_intra_rbac_backfill.py` amb `--lab-schema`. Aquesta opció només accepta noms de la forma `migration_lab_intra_rbac_*` amb un sufix llarg format per minúscules, dígits o guions baixos. El destí per defecte de revisió continua essent `intra_dev`; especificar `--lab-schema intra_dev`, `intranet_prisma`, `factures`, una cadena SQL injectada o un esquema no admissible provoca **NO-GO**. Totes les referències del preflight, dels INSERT revisats i del postflight s'adrecen al mateix esquema de laboratori indicat. **No s'ha creat cap executor ni cap COMMIT**: el SQL generat continua acabant sempre en `ROLLBACK`.

La nova regressió `scripts/migration/tests/test_intra_rbac_lab_schema.py` conté **8 casos sintètics preparats**: destí habitual intacte, canvi complet de les set referències, READ no aprovat exclòs per defecte, hipòtesi READ només en ROLLBACK, validació del nom de laboratori, digest del snapshot, fitxer privat amb permisos 0600 i denegació de destí real quan s'ha demanat mode laboratori.

La prova d'integració **optativa** `scripts/migration/tests/test_intra_rbac_mysql8_lab.py` conté 3 escenaris: aplicació provisional i rollback, canvi de grants abans de la simulació amb `REVIEW_SNAPSHOT_DRIFT`, i inclusió explícita de READ només per observar-ne l'efecte provisional sota ROLLBACK. Utilitza dades exclusivament sintètiques, un socket Unix local, `PRISMA_RBAC_LAB_CONFIRMED=YES` i un `PRISMA_RBAC_LAB_SERVER_UUID` que s'ha de comparar amb `@@server_uuid` **abans de crear cap esquema**. Les tres taules normalitzades de la fixture de prova incorporen claus foranes a usuaris, rols i recursos, seguint la frontera del dump de `intra_dev`. Requereix MySQL 8.0 i PyMySQL a l'entorn de laboratori. Deixa els esquemes de prova amb noms únics perquè un propietari els retiri posteriorment; **no incorpora DROP/TRUNCATE**. No executa res sobre DEV o producció.

Per executar **només la regressió sintètica sense MySQL**, en un checkout complet i amb Python 3:

```sh
python3 -m unittest -v scripts.migration.tests.test_intra_rbac_lab_schema
```

Per preparar l'assaig MySQL8 en un servidor **exclusivament descartable**, primer cal instal·lar PyMySQL al laboratori, fixar les tres variables anteriors i executar:

```sh
python3 -m unittest -v scripts.migration.tests.test_intra_rbac_mysql8_lab
```

**Estat de les proves noves en aquest tall:** IMPLEMENTAT EN PR, **NO EXECUTAT sobre MySQL8** en aquesta sessió; les vuit noves proves del mòdul de laboratori resten per executar sobre el checkout exacte de GitHub. Les regressions prèvies verificades (23 tests del generador, 8 proves de diagnòstic, 9 de sessió i 15 de notificacions) conserven la seva evidència, però **no són prova del nou mode de laboratori**. Cap credencial, permís, migració ni autoritzador real ha estat canviat.

El nom d'esquema i l'UUID del servidor són controls de seguretat de la prova, **no autoritzen** aplicar permisos quan s'hagi completat un test. El gate per aplicar RBAC continua tancat fins a les decisions semàntiques, reexportació real, concurs d'autoritzadors i autorització posterior.

## Compatibilitat dels noms de rol amb la política de notificacions

El consumidor canònic `intranet/NotificationAudienceResolver.php` obté els noms
amb `UPPER(rols.ROL)` però `parseRoleNames()` només admet rols configurats
segons `^[A-Z0-9_:-]+$` (màxim 20 caràcters). En el dump original
`intranet_prisma (3).sql` (SHA-256
`9bfb0551673f81351d24d172195c7590da2cc9065b7058c12ed36183ec37b80d`),
**4 dels 13 noms de rol no són configurables directament amb aquest parser**,
perquè contenen caràcters no ASCII. **No** són necessàriament rols incorrectes
ni s'han de reanomenar automàticament; tampoc s'aprova relaxar el parser.

El diagnòstic SELECT-only existent afegeix l'indicador agregat
`ROLE_NAMES_NOT_CONFIGURABLE_FOR_NOTIFICATIONS` sobre el destí real, sense
mostrar cap nom ni identitat. Una prova PHP sintètica addicional comprova
la denegació de `ROL_É` amb el lector propietari sense modificar-lo.

**Nota de cobertura:** `prepare_intra_rbac_backfill.py` i el seu export
privat actual inclouen en `rols` només `ID`, **no `ROL`**. Per tant,
el digest de snapshot del generador **encara no acredita canvis de nom
de rol** ni, per si sol, la compatibilitat amb `NotificationAudienceResolver`.
Aquest control de paritat de noms ha de passar al conjunt de preflight de la
política de notificacions abans de qualsevol cutover. No declarar
`FULL_ROLE_CATALOG_PARITY` basant-se només en IDs.

**Proves exactes executades d'aquesta ampliació:** 9/9 tests Python del
diagnòstic, 9/9 assercions PHP de sessió, 16/16 assercions PHP de notificacions
i 4/4 lints de PHP. Els tres blobs editats coincideixen amb els de GitHub;
l'assaig de MySQL8 continua pendent. **NO-GO per activació.**

## Correcció física del laboratori: ANTIBUG i DDL exacte

La revisió del dump privat `intra_dev (2).sql`, SHA-256
`e21f61a4d37be82d3fa4234082ce04ea0a9c37dfd74c5e36867322024c2b22f1`,
ha identificat un defecte reproduïble en la fixture simplificada del test
MySQL8: `apartats.ANTIBUG` és `TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP`
**sense DEFAULT**. Una inserció que ometi aquest camp pot fallar sota
`STRICT_ALL_TABLES`, malgrat que superi la fixture antiga.

**Codi corregit al test propietari** `scripts/migration/tests/test_intra_rbac_mysql8_lab.py`:
- La simulació utilitza el parser **ja existent de #1410**,
  `dump_schema.extract()`, per reconstruir només els `CREATE/ALTER` del dump
  físic complet de 17 taules; **no importa cap INSERT del dump**.
- L'entrada `PRISMA_RBAC_LAB_DDL_DUMP` ha d'estar fora del repositori i
  concordar amb `PRISMA_RBAC_LAB_DDL_SHA256` abans de qualsevol connexió
  al servidor de laboratori.
- La fila sintètica d'apartats especifica un `ANTIBUG` fictici,
  conserva els IDs i els rols sintètics, i el test segueix acabant amb
  `ROLLBACK` també davant excepcions. No incorpora DROP/TRUNCATE.
- No s'executa cap prova real MySQL si falta socket, UUID de servidor,
  confirmació de laboratori o pin del DDL.

S'ha afegit `scripts/migration/tests/test_intra_rbac_physical_ddl.py`
(**6 regressions optatives**) que llegeixen exclusivament l'estructura
d'aquest dump pinat i comproven les 17 taules, el camp `ANTIBUG`,
longituds dels ACL i claus primàries i foranes; el runner offline existent
la invoca si s'ha indicat el dump privat.

**Evidència real d'aquesta sessió:** una comprovació offline independent
sobre el dump de SHA anterior ha passat **8/8** assercions tècniques de
DDL, després de corregir un regex local que inicialment no comptava les
taules que no declaren `ENGINE` en la seva sentència CREATE. S'han
executat també **5/5 tests físics** del fitxer exactament coincident amb
el blob GitHub `d6fa1b7653b8331b6ab091c1f201ad0ba682bea8`,
amb l'extractor exacte blob `edb942afcb3bf2663966dacf4de839fc7ce3f7e1`
i el tokenizer restringit canònic; tots PASS. El **sisè test**, que
requereix la còpia local del script MySQL de laboratori per comprovar
referències textuals, s'ha verificat com a comprovació estàtica separada
sobre el blob remot. No s'ha executat MySQL8.

El laboratori MySQL8 optatiu es nega a crear cap esquema si el digest
de DDL no és **exactament el SHA revisat anterior** o si el parser no
retorna **17 CREATE + 35 ALTER = 52 sentències**. Continua exigint socket,
UUID del servidor i confirmació explícita. Les tres proves MySQL8
d'aplicació provisional/ROLLBACK continuen pendents.

Aquest ajust tanca **un defecte del test de laboratori**, no la
migració real ni les decisions d'ACL o l'activació del login.

## Revalidació DDL i control de deriva de font — 29/10/2026

**Defecte de preparació corregit:** el test optatiu
`scripts/migration/tests/test_intra_rbac_mysql8_lab.py` fixava el SHA-256
del dump abans d'extreure els `CREATE/ALTER`, però no el tornava a llegir
després de l'extracció. Ara rebutja
`PINNED_LAB_DDL_CHANGED_DURING_EXTRACTION` si el fitxer ha canviat en
aquest interval, sempre **abans** de crear qualsevol esquema MySQL.
`test_intra_rbac_physical_ddl.py` incorpora un setè control que comprova
la presència d'aquest guard. No s'ha creat un altre extractor o runner.

**Evidència local executada en aquesta continuació:** sobre
`intra_dev (2).sql` SHA-256
`e21f61a4d37be82d3fa4234082ce04ea0a9c37dfd74c5e36867322024c2b22f1`
s'han executat **5/5 tests físics PASS**, reutilitzant
`test_intra_rbac_physical_ddl.py` del blob anterior
`d6fa1b7653b8331b6ab091c1f201ad0ba682bea8` i l'extractor canònic
`dump_schema.py` blob `edb942afcb3bf2663966dacf4de839fc7ce3f7e1`.
El parser identifica 17 CREATE i 35 ALTER sense carregar INSERT. La sisena
prova d'aquell blob requereix el test MySQL complet muntat al checkout:
**no s'ha executat aquí**. El nou setè control està publicat al commit de la
PR, **no s'atribueix cap PASS de suite completa**.

**Encara no hi ha MySQL8 local ni accés a `intra_dev` al hosting.** Les tres
proves reals de simulació/rollback, la verificació de les dades postcòpia i
les decisions per ACL/READ continuen bloquejades. No autoritza SQL real,
grants, login, flags, desplegament ni merge.

## Execució completa de les regressions DDL — evidència exacta posterior

**Nou resultat verificat (29/10/2026): 7/7 PASS, zero errors.**
S'han recuperat els dos tests amb **els blobs exactes** de la PR #1427,
`test_intra_rbac_physical_ddl.py@7d252c69c4efecfde8a8542d7f40a8a2953a93df` i
`test_intra_rbac_mysql8_lab.py@ef62ae67e5544630a713e9589b3fcd95c337bdd2`.
Les biblioteques de DDL reprodueixen el blob
`dump_schema.py@edb942afcb3bf2663966dacf4de839fc7ce3f7e1`.
Cada byte s'ha contrastat amb el SHA de blob GitHub, no només amb el nom del fitxer.

Entrada privada: `intra_dev (2).sql` SHA-256
`e21f61a4d37be82d3fa4234082ce04ea0a9c37dfd74c5e36867322024c2b22f1`.
Execució (sense MySQL):
`PRISMA_RBAC_LAB_DDL_DUMP=/privat/intra_dev.sql python3 -m unittest -v scripts.migration.tests.test_intra_rbac_physical_ddl`.
Resultat real: 7 casos `ok`, `Ran 7 tests`, `OK`. L'evidència local
d'execució és `ddl_7_exact_executed_2026-10-29.txt`, amb SHA de cada entrada.

**SUPERADA PARCIALMENT** la nota anterior que només acreditava 5 proves; no
s'ha alterat ni eliminat la seva traça històrica. La prova setena
de verificació SHA posterior i la sisena de referències al test MySQL8
ja s'han executat i passat sobre els blobs exactes.

**Límit mantingut:** això valida contractes de DDL i presència de guards,
**no** executa les tres proves MySQL8 de simulació RBAC, no prova drets
de l'usuari ni l'estat físic actual de `intra_dev`. Sense aprovació
d'ACL, grants, canvi de login, migració real, desplegament o merge.

## Cobertura de noms de rol — snapshot privat V2 i gate de revisió

**SUPERADA PARCIALMENT** l'absència de `rols.ROL` al digest RBAC descrita
en l'auditoria anterior: el generador propietari
`scripts/migration/prepare_intra_rbac_backfill.py` admet ara dos formats
explícits de snapshot **privat**:

- **V1 (ID només):** llegible per compatibilitat amb proves/dossiers antics,
  però `role_catalog_names_pinned=false` i
  `role_catalog_name_policy_review_required=true`.
  No és prova d'autorització de notificacions.
- **V2 (ID + ROL):** l'exportador físic existent
  `scripts/migration/4bd-2026-10-29/export_intra_rbac_snapshot.py`
  i la consulta SQL de només lectura
  `intranet/database/diagnostics/2026_10_29_intra_dev_rbac_snapshot_PRIVATE_readonly.sql`
  ara projecten també el **nom de rol exacte**. El digest canònic l'inclou i
  el SQL de simulació verifica `SHA2(rols.ROL,256)` sense incrustar els noms
  en clar. La sortida segueix privada (0600) i fora de GitHub/Trello.

Es rebutgen snapshots que barregin files V1 i V2, noms nuls/buits, longituds
superiors a 20 o noms duplicats un cop convertits a majúscules, perquè
`NotificationAudienceResolver` fa consultes per `UPPER(rols.ROL)`.
El report incorpora `role_catalog_names_not_configurable_count` i
`role_catalog_name_policy_review_required` per noms amb caràcters fora
de `[A-Z0-9_:-]`, sense reanomenar rols ni concedir drets. La simulació
ROLLBACK inclou `REVIEW_ROLE_CATALOG_NAMES_UNPINNED` i
`REVIEW_NOTIFICATION_ROLE_NAMES`. Amb la font històrica pinada,
**4 dels 13** noms no són configurables directament en notificacions:
continuen sota decisió, encara que el snapshot V2 detecti qualsevol canvi.

Les regressions noves a GitHub inclouen: canviar el nom preservant l'ID
i rebutjar el digest anterior; garantir una única política de noms en V2;
rebutjar noms amb collisions d'UPPER, nuls o massa llargs;
conservar V1 com a estat `REVIEW`; i comprovar que SQL no imprimeix
els noms en clar. El test de l'importador real MySQL8 de #1410 ara
llegeix `rols.ID,rols.ROL` i manté esperats 54/596/87 candidats,
amb recompte agregat de quatre noms de rol incompatibles.

**Evidència executada offline separada:** 7/7 proves de catàleg sobre
`intranet_prisma (3).sql` SHA-256
`9bfb0551673f81351d24d172195c7590da2cc9065b7058c12ed36183ec37b80d`
(13 IDs únics, quatre noms no configurables, absència de collisions
d'UPPER, ordre estable i canvi de digest amb rename). Aquest test és
un **verificador independent**, no és la suite completa de Python del nou
blob GitHub ni substitueix el MySQL8 laboratori. **PENDENT de proves**
exactes del nou SHA/CI i d'export postcòpia.

Cap canvi a `NotificationAudienceResolver`, usuaris, contrasenyes,
taules de grants, `intra_dev` real o `main`. **NO-GO** de permisos i login.

## Enduriment de contracte i export privat previ a l'escriptura (29/10, continuació)

**Implementat en #1427, sense cap nou executor ni política de permisos.**

- `prepare_intra_rbac_backfill._approved_sql_schema()` rebutja
  `migration_lab_intra_rbac_*` que superi **64 caràcters**, límit físic
  d'identificadors MySQL. La regex antiga sola permetia sufixos fins a
  48 caràcters i, amb el prefix de 25, noms de 65 a 73 caràcters.
  La regressió `test_lab_schema_mysql_identifier_limit_is_fail_closed`
  exigeix el límit 64/65 i continua rebutjant `intra_dev` en mode lab.
- `validate_snapshot_contract(data)` exposa **exactament** el mateix
  validador de forma que `load_snapshot()` ja utilitzava. L'exportador
  `export_intra_rbac_snapshot.py` el crida **abans** de crear el JSON
  privat o el report de procedència. S'elimina la validació de forma
  posterior a `private_io.write(output, ...)`: una excepció de contracte
  ja no deixa un JSON publicat a mitges. Les ACL desconegudes continuen
  exportables per revisió; **no s'executa `analyze()` per aprovar-les**.
- Regressions: `test_canonical_contract_accepts_in_memory_projection_before_writing`
  (V1, camps inesperats i obligacions de forma) i
  `test_invalid_snapshot_contract_leaves_no_private_files` (rebuig
  induït que verifica absència de tots dos fitxers de sortida).
  Continua vigent el no-overwrite del helper privat; una fallada física
  durant el WRITE requereix revisió de l'artefacte afectat i no es
  presenta com una operació atòmica de parella de fitxers.

**Execució local acotada:** 4/4 comprovacions del validador SQL aïllat
i 7/7 del validador RBAC de forma, reconstruïts byte a byte a partir
de les funcions del HEAD GitHub, amb huella FNV32 de cada fragment
contrastada. No s'ha executat aquí la suite completa de 32+ casos de
GitHub, les 12 proves de l'exportador ni el MySQL8 real.
Totes les proves i els registres reals de migració continuen
sota els límits separats: **PROVAT ACOTADAMENT, NO-GO D'ACTIVACIÓ**.

### Eliminació de la validació duplicada

La mateixa continuació fa que `analyze()` cridi
`validate_snapshot_contract(data)` en lloc de mantenir una segona
llista independent de camps admesos. Les variants V1/V2 del catàleg de
rols, l'exclusió de credencials i el rebuig de camps desconeguts passen
ara pel mateix propietari en les tres vies: export in-memory,
`load_snapshot()` i `analyze()`. S'ha afegit la regressió
`test_analyze_reuses_canonical_shape_validator`.

**Acreditació:** les dues funcions modificades s'han contrastat contra
els blobs de GitHub; els fragments exactes del validador i del límit
MySQL s'han executat localment amb **11 proves acotades PASS**
(7 del contracte, 4 del nom d'esquema). Les noves regressions integrades
a les suites del repositori **continuen pendents d'executar íntegrament
sobre el HEAD**. GitHub registra workflows amb conclusion=failure,
però els tres jobs inspeccionats no exposen cap pas (steps=[]) i els
logs retornen 404; no es pot atribuir una causa concreta de codi ni
declarar PASS de CI. MySQL8, export postcòpia, permisos i login DEV
continuen **NO-GO**.

**Abast:** no modifica la política RBAC, la semàntica de
`funcionalitats.ROLS`, les ACL originals ni cap taula de dades.

## Comparació exacta de rols en notificacions — correcció de seguretat

**Defecte reproduït al codi llegit:** `intranet/NotificationAudienceResolver.php`
feia `SELECT DISTINCT UPPER(r.ROL)` i
`WHERE UPPER(r.ROL) IN (...)`, mentre que el camp
`intra_dev.rols.ROL` del dump privat té la col·lació
`utf8mb4_unicode_ci`, insensible als accents. Això podia fer coincidir
la configuració ASCII d'un rol i un nom diferent amb accent, o fusionar
noms diferents en el `DISTINCT`. El parser de política actual és
estricte i el PHP ja compara les claus resultants exactament. Per tant,
la consulta SQL no mantenia aquesta propietat.

**Correcció canònica en candidata, sense habilitar cap dret:** tant la
llista de rols com la consulta de destinataris fan
`CAST(UPPER(r.ROL) AS BINARY)`. `CAST(... AS BINARY)` força
comparació byte a byte (MySQL 8) sense utilitzar l'operador `BINARY`
obsolet. Els paràmetres continuen vinculats per `mysqli`, els límits
de destinataris es conserven i la revocació continua llegint
`intra_user_role` vigent en cada consulta. No es canvia cap catàleg,
rol legacy, configuració o política d'origen.

**Evidència local, només sintètica:**
- Fitxer real del lector reconstruït i contrastat **exactament** amb
  Git blob `68f9b1e6606f7130c9d59e235007c5d376c02f64`.
- `php -l` del lector: **PASS**.
- Prova PHP de fake `mysqli` local: **9 assercions PASS** (ASCII
  autoritzat, nom accentuat denegat, selecció de destinataris,
  lectura actual i revocació immediata, a més de SQL binari).
- **Control negatiu:** reintroduint exclusivament les dues expressions
  SQL amb comparació no binària, el mateix test falla com s'esperava.
- Regressió del repositori ampliada:
  `test_intra_rbac_notification_revocation_fake_mysqli.php`;
  diagnòstic SELECT-only `ROLE_NAME_COLLISIONS` ara fa
  `GROUP BY CAST(UPPER(ROL) AS BINARY)`; i prova estàtica
  `test_notification_role_collision_uses_bytewise_identity`.
- Quarta prova MySQL8 optativa incorporada a
  `test_intra_rbac_mysql8_lab.py`: sota un servidor de laboratori
  comprovarà **1** per a coincidència accent-insensible i **0** per
  a coincidència binària amb els valors sintètics
  `SECRETARIA` / `SECRETARÍA`. **No s'ha executat** per
  absència de MySQL8.

Al catàleg original pinat, els quatre noms no ASCII generen noms
configurables eliminant accents però **no** tenen col·lisions amb
altres noms del catàleg. No es coneix ni s'infereix la configuració
efectiva del servidor ni si aquesta equivalència s'ha explotat.
**No autoritzar l'activació ni atribuir impacte real sense proves
de configuració i MySQL8.** La correcció és estrictament
fail-closed i continua només a #1427 (DRAFT).

## Noms originals no ASCII i plegament Unicode (29/10, continuació)

**Defecte reproduït:** una comprovació del nom **després** de
`str.upper()` en Python podia classificar com a ASCII un nom
que no ho era a l'origen: `U+017F (ſ) + ECRETARIA` es converteix
en `SECRETARIA`. L'expressió anterior de `analyze()` només
comprovava la versió normalitzada. Aquest exemple és **sintètic**:
no s'ha detectat `U+017F` al dump històric. Els quatre rols
accentuats reals continuen pendents de revisió.

**Correccions a la candidata #1427:**
- `prepare_intra_rbac_backfill.py` exigeix
  `row["ROL"].isascii()` a la cadena original abans d'avaluar
  si el nom normalitzat es pot configurar. Si no, el recompte
  `role_catalog_names_not_configurable_count` augmenta i
  `role_catalog_name_policy_review_required` roman cert.
- `NotificationAudienceResolver.php` manté el
  `CAST(UPPER(r.ROL) AS BINARY)` **i exigeix**
  `OCTET_LENGTH(r.ROL)=CHAR_LENGTH(r.ROL)` a **totes dues**
  consultes normalitzades (lectura de permisos i destinataris).
  Sobre una columna `utf8mb4`, aquest control refusa
  noms originals multibyte abans de comparar-los.
- El diagnòstic SELECT-only
  `ROLE_NAMES_NOT_CONFIGURABLE_FOR_NOTIFICATIONS` incorpora
  el recompte de noms on `OCTET_LENGTH(ROL)<>CHAR_LENGTH(ROL)`,
  sense exposar els noms individuals.
- Les regressions del generador, del diagnòstic estàtic,
  del consumidor PHP i dues proves optatives de MySQL8
  contrasten aquests guards. No creen ni autoritzen grants.

**Evidència exacta executada:** els dos blobs PHP
`NotificationAudienceResolver.php@ec1b4bca3eaad71d0c74f1a1ddfe36839b55a0ad`
i `test_intra_rbac_notification_revocation_fake_mysqli.php@88c42187247aeba01dd43ef43eb4e6b43dcf08d1`
s'han reconstruït byte a byte del connector GitHub
i s'han provat amb PHP 8.4.24: **18 assercions PASS**
i dos lint PHP correctes. Retirar el guard ASCII
fa fallar el test, tal com s'espera.
L'exemple Unicode s'ha reproduït amb Python 3.13
i la condició corregida el classifica per revisar.

**Límits:** les proves PHP utilitzen `mysqli` fals,
no MySQL8 real. Les cinc proves MySQL8 optatives i
la suite Python completa del HEAD continuen pendents,
igual que l'export postcòpia actual, les nou ACL i la
semàntica READ. **NO-GO per aplicar la migració
integral, activar notificacions o fusionar.**

## Fallades parcials de mysqli::fetch() — lector fail-closed i proves exactes

**Defecte tècnic identificat i corregit al consumidor canònic**:
`NotificationAudienceResolver::allowedOriginsForUser()` i
`NotificationAudienceResolver::usersWithRoles()` iteraven amb
`while ($stmt->fetch())`. En PHP, `fetch()` pot retornar
`true` per fila, `false` en error i `null` al final de les files
(o en certes truncacions). El codi anterior no distingia un error d'un
final normal; després d'una fila llegida, podia retornar dades parcials.
No s'afirma que hagi passat al hosting.

**Codi corregit:** cada lector exigeix explícitament `true` per a
una fila, tracta `false` com a `RuntimeException`, comprova
`$stmt->errno === 0` davant `null` i sempre fa `close()`
amb `finally`. Sense alterar les consultes normalitzades,
l'assignació de rols o les polítiques d'accés. La semàntica de
`null` sense errno de MySQL s'ha de validar en E2E.

**Tests exactes ejecutats localment amb PHP 8.4.24**:
`intranet/NotificationAudienceResolver.php` blob Git
`9136b56d6a2bcf57439d73a204bc572d46373ed9` i
`scripts/migration/tests/test_intra_rbac_notification_revocation_fake_mysqli.php`
blob `0de61ea8fd096cbf11907837f8054a3eb7a75aa5`.
- **26 comprovacions sintètiques PASS**, inclosa la lectura parcial
  seguida d'error `false`, la lectura parcial seguida d'un `null`
  amb errno no zero, i la verificació que cadascuna de les dues
  sentències es tanca sota error.
- **2 lints PHP PASS**. Els blobs executats concorden byte a byte
  amb els objectes actuals de GitHub.
- Controls negatius: si es retira la branca que rebutja `false`,
  el fake provoca una iteració indefinida que s'ha interromput per
  timeout aïllat de 2 s; si es retira el guard d'errno, el test
  falla a `TRUNCATED_ROLE_READ_DENIED`.
- Els tests s'han executat amb `php -n`, sense extensió
  `mysqli`, sense connexió a MySQL, credencials, grants o writes.
  Aquest resultat no equival a MySQL8 funcional ni a una activació.
- Prova estàtica addicional
  `test_notification_fetch_errors_cannot_be_silent_partial_grants`
  versionada al diagnòstic canònic.

**Resta NO-GO:** escenaris MySQL8 amb el DDL físic pinat i
compare/ROLLBACK, captura/postflight reals de destí, les nou ACL
anòmales, la semàntica de READ, noms de rol i configuració de
notificacions, i identitats/login HTTP DEV. No aplicar grants,
desplegar, fusionar o restaurar contrasenyes.

## Integració del pegat PHP bind/execute i regressions completes (30/10/2026)

**SUPERADA** l'anotació històrica anterior «pegat PHP pendent de publicar».
L'error de retorn `false` de `mysqli::prepare()` i dels mètodes
`mysqli_stmt::bind_param()`, `execute()` i `bind_result()` ara queda
controlat a `intranet/NotificationAudienceResolver.php`, a les dues
consultes del consumidor de notificacions. Després d'una preparació
correcta, qualsevol fallada provoca `RuntimeException` i tanca la
sentència mitjançant `finally`. No converteix un error en permisos
parcials ni modifica el model de rols.

**Codi realment versionat a la PR #1427:**
- PHP consumidor: Git blob `8cc62538f459c22429e4cd2ed93b63a77d41c280`,
  commit `a31218d8e138bdcf25742ca2673dcd180d47383e`.
- PHP test fake mysqli: Git blob `b7cf94a68b23e65bef5118c4b021df1e26786609`,
  commit `a6198178a5afc84901012116bbab5542d46f0ebf`.
- Regressió Python d'invariants `test_notification_mysql_prepare_bind_and_execute_fail_closed`
  afegida a `test_intra_rbac_parity_readonly.py`,
  Git blob `86a1041e981fa741d3924e737241c5f89da139db`,
  commit `060b49a5c3dbfdf95101ad3b36e2a51f58800dd8`.

**Evidència reexecutada sobre blobs exactes de GitHub:**
`python -m unittest -v` amb les tres suites RBAC del repositori
(**57/57 PASS, zero errors**) i
`php -n scripts/migration/tests/test_intra_rbac_notification_revocation_fake_mysqli.php`
(**40/40 assercions PASS**) i `php -l` dels dos fitxers
PHP (**2/2 PASS**). Resultats al laboratori local no publicats com a
dades d'usuari. Les proves no han connectat a MySQL ni a DEV/PROD.
Els sis controls negatius del pegat anterior continuen caracteritzats.

**Coordinació:** #1410 és propietària de les migracions base; #1427
és propietària de RBAC i el consumidor. El test MySQL8 de #1410,
tot sol, encara projecta `rols.ID` (V1), mentre la variant a #1427
projecta `rols.ID, rols.ROL` (V2). L'aprovació exigeix el
V2 conjunt, export de destí real i assaig MySQL8.

**Estat:** IMPLEMENTAT EN BRANCA / PROVAT OFFLINE;
**NO VERIFICAT EN MYSQL8, NO DESPLEGAT, NO MERGE**.
La migració integral i el canvi de permisos continuen **NO-GO**
per les nou anomalies ACL, els READ funcionals sense aprovació,
els quatre noms de rol d'avisos pendents de política,
la conciliació del destí i el login HTTP DEV.
