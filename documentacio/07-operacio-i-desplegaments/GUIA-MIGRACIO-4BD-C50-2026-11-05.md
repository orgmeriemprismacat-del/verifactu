# Guia de preparació i aplicació controlada de les quatre BD — C50

**Tall:** 05/11/2026. **Estat d'aquest document:** font C50 R7 qualificada
i portabilitat offline R7 acreditada. Els vuit productors natius, amb els
seus contextos C46/R3/R4/R5, la preservació combinada i els quatre exports
frescos de laboratori estan verificats. La preparació/verificació R5 i la
seva comparació canònica amb el comparador R7 han acabat amb sortida real 0.
La nova preparació, verificació, comparació canònica i contrast compartit
R7 també han acabat amb sortida real 0. El postflight offline complet de
les quatre BD ha acabat amb sortida 2 i estat vàlid
`POSTFLIGHT_PREPARED_REVIEW_REQUIRED`, amb els límits i complements
acotats detallats més avall. La **preparació reproduïble C50 està qualificada**
per a l'abast revisat; el report genèric conserva REVIEW i els desconeguts.
El transport s'acredita amb el manifest i els rebuts externs, separats dels
documents congelats. Cap resultat local acredita un traspàs a les BD reals
o funcionament al hosting.

L'encàrrec vigent autoritza preparar i assajar en laboratoris descartables.
No autoritza SQL sobre `web_dev`, `gestio_dev`, `intra_dev`, `sif_dev` o
producció, activacions, desplegaments ni merges a `main`. Les fases
d'aplicació d'aquesta guia són per a una execució posterior revisada.

## Fonts, precedència i abast

La [guia C46–C49](GUIA-REPRODUCCIO-MIGRACIO-4BD-C46-2026-11-05.md), els
seus reports i el seu transport privat es conserven com a tall anterior.
C50 els complementa; no els reetiqueta ni en modifica els manifestos.
La [guia consolidada](../05-bases-de-dades/MIGRACIO-PROCEDIMENT-CONSOLIDAT-2026-10-29.md),
la [matriu de taules i camps](../05-bases-de-dades/MIGRACIO-MATRIU-TAULES-CAMPS-2026-10-29.md)
i els [ERD Mermaid](../05-bases-de-dades/MIGRACIO-MODELS-ERD-2026-10-29.md)
descriuen el mapatge i les eines anteriors. La columna de destí d'un catàleg
no és una instrucció per omplir totes les taules operatives.

| Conjunt del tall aportat | Tractament i límit |
| --- | --- |
| 64.472 factures originals | 121 de l'antic emissor SL es conserven només a GESTIO, segons l'exclusió expressa. Objectiu d'identitats SIF: 64.351. |
| 63.977 identitats SIF preexistents | UUID i història preservats. L'auditoria offline de camps d'origen identifica 29 casos amb diferències, tots dins dels 17 àlies D i 12 dels 14 protegits; cap cas nou fora d'aquests cohorts per als camps contrastats. No és una certificació fiscal íntegra. |
| 495 buits inicials d'identitat | 374 de l'Associació importats i repetits en LAB: 335 anteriors +39 residuals; 121 SL es conserven només a GESTIO. Això no autoritza importar els 495 candidats genèrics a DEV. |
| 39 residuals C50 | Partició disjunta: 26 ordinaris UC011, 8 amb permís documental finit i 5 amb anotació addicional de duplicitat. 1.881 comprovacions de font i 39 imports +39 replays natius efectius. |
| Projecció documental d'aquests 39 | 33 projeccions provades en 28 grups. Sis vincles individuals WEB continuen ajornats amb autorització expressa: les 6 factures són a GESTIO/SIF sense inventar inscripció, IDPAG o dret. |
| 31 diferències de factures GESTIO | 17 àlies documentals D aprovats i 14 divergències protegides. La política no fiscal de prevalença dels arxius no autoritza sobreescriure-les. |
| Permisos INTRA | Rols coneguts preparats; referències als rols absents 10/11/12/72 en quarantena aprovada. `funcionalitats.ROLS` es compara per identificador exacte per a navegació. |

La prevalença dels arxius és la de
[EXEC37](../../00-control/01-governanca/EXEC-MIGRACIO-PREVALENCA-ARXIUS-I-ACTUALITZACIO-NOFISCAL-2026-11-03-37.md):
només camps no fiscals aprovats, amb abans/després revisats. La comparació
inicial es va fer entre dumps aportats, no contra servidors en directe.
Un tercer estat al destí obliga a revisar el pla. `gestio.intranet` queda
fora del circuit; no és `intranet_prisma` ni `intra_dev`.

## Existent / construït aquí / justificació / acció necessària

| Existent i ruta | Construït o consolidat aquí | Justificació i compatibilitat | Acció necessària |
| --- | --- | --- | --- |
| [`MigrationRunner`](../../sif/src/Database/MigrationRunner.php), SQL `sif/database/migrations/`, ledger i seeds separats | Inspectors, plans revisats i prefix estructural sense seeds; 149 SQL SIF, sense SQL 150 per les anotacions C50 | Mateix lock, fonts i registre natural. El runner registra després de comprovar l'estat físic; cap marca manual. | Pla físic fresc; revisió del guard LAB-only per a prefix superior a 14 abans d'aplicar a DEV. |
| [`additive_schema_runner.py`](../../scripts/migration/4bd-2026-10-29/additive_schema_runner.py), procediments WEB/INTRA/GESTIO | Deltas additius, diagnòstics SELECT-only i preparació IDPAG/engine | Complementen procediments dels canals; els SQL autònoms `SOURCE_ONLY` no substitueixen el ledger SIF. | Comprovar canvis parcials ja efectuats i consumir el pla actual del canal corresponent. |
| [`nonfiscal_batch_runner.py`](../../scripts/migration/4bd-2026-10-29/nonfiscal_batch_runner.py), generadors comercials i INTRA | 60 lots del paquet anterior i actualitzacions C37 amb abans/després | Reutilitza guards, comparador, connexions per esquema i journal; INSERT absents i UPDATE aprovats són fases separades. | Dry-run, aplicació revisada i verify del conjunt sencer; conservar PK, IDPAG i camps no aprovats. |
| Importador propietari UC011, [`HistoricalInvoiceMigrationService`](../../sif/src/Service/HistoricalInvoiceMigrationService.php) i CLI existent | Materials dels 335 casos i dels 39 residuals; capacitat finita per a vuit documents | Cap segon importador. La capacitat conserva l'indicador d'emissió abans de cobrament i evita inventar cobertura operativa; la resta de guards continua vigent. | Admissió i replay natius de cada rol, amb l'original present abans de la R. |
| Parell canònic `operational_event` / `sif_audit_event` | Nou servei finit d'anotació de duplicitat: nou membres, quatre grups | Conserva tots els documents i imports; projecció històrica efectiva compta una anul·lació per grup. Els 17 àlies D no són aquest mecanisme. | Aplicar les anotacions després d'admetre els documents; verificar parells, cossos i replay. |
| Mateix parell d'auditoria i lectors UC011 | Tres correccions additives de llinatge; pare físic i pare efectiu separats | Evita canviar arestes o material històric que participa en el hash d'idempotència. | Verificar els tres parells i els lectors efectius; les arestes físiques antigues han de romandre literals. |
| `WebInvoiceHistoricalPlanPreparation`, planner/reader, `WebInvoiceRelationWriter`, outbox i journal | Política finita per a 33 projeccions residuals amb comprovació de totes les famílies | Reutilitza el mateix escriptor. Valida tots els nous documents abans d'excloure'ls de la comparació amb el graf antic. | Després dels imports i anotacions, preparar pla nou, preflight, apply i resume; conservar els 335 vincles anteriors i les sis exclusions. |
| [`prepare_intra_rbac_backfill.py`](../../scripts/migration/prepare_intra_rbac_backfill.py) | Handoff de permisos coneguts i quarantena explícita | No confon visibilitat del menú amb escriptura ni substitueix l'autoritzador antic. | Export fresc, revisar candidats i comprovar l'autoritzador efectiu amb el propietari INTRA. |
| [`reconcile_idpag_highwater.py`](../../scripts/migration/4bd-2026-10-29/reconcile_idpag_highwater.py) | Reconciliació entre fonts, dades preexistents i seqüència | Highwater només monòton; no reserva IDPAG ni activa l'allocator. | Verify complet i escriptors aturats abans del pas posterior controlat. |
| Preparador/postflight de quatre BD i transport C46 | Perfil R7 i suplement C50 qualificats; prepare/verify/comparació reals i postflight final REVIEW documentat | Fonts i runtime actuals explícits; no canvia pins C43/C45/C46 ni converteix proves antigues en proves del codi nou. | Verificar els segells externs de transport i extracció; per a DEV, renovar fonts, perfils i postflight amb el procediment posterior revisat. |
| Reconciliació d'identitats i materials UC011 | [`postflight-uc011-historical-source-closure.php`](../../sif/scripts/postflight-uc011-historical-source-closure.php), lector global SELECT-only amb bindings privats | Separa presència d'identitat, material dels nous documents i material antic no contrastat; no és un importador. | Perfil real i bindings íntegres, report privat nou; no confondre inspecció pura amb lectura del destí. |

`MigrationRunner::migrate()` crida seeds al seu recorregut ordinari. La ruta
estructural revisada reutilitza aquest runner sense executar seeds. El
prefix selecciona sempre els primers N fitxers del pla ORIGINAL revisat;
els ja registrats continuen seleccionats quan es repeteix. La finestra no
avança cap als pendents següents. Regenerar el pla no autoritza encadenar
blocs de 14 per superar aquest límit.

Un prefix ordinari superior a 14 només s'admet en LAB. El CLI el rebutja
abans de PDO fora d'un esquema LAB, i el runner repeteix el guard. Per tant,
el prefix acotat no és una ruta acreditada per completar l'estructura DEV.
El procediment d'aplicació real requereix la seva revisió posterior, sense
traslladar a DEV l'autorització de transicions exclusiva del laboratori.
Aquest és un límit d'aplicació existent, no un buit de preparació que
justifiqui un executor alternatiu o un bypass.

La fase 149 usa el seu guard específic de coexistència i exigeix els 148
predecessors exactes; no permet saltar-los. No invocar `migrate()` amb seeds,
SQL autònom, marques manuals ni resets del ledger per esquivar aquests
guards. Una reexecució ha de comprovar els mateixos fitxers canònics, la
mateixa finestra seleccionada i el ledger natural coherent amb l'estat físic.

Les anotacions de duplicitat són simètriques. El representant de cada grup
és una àncora tècnica de l'agregació, no una afirmació sobre quin document
és legalment preferent o quin retorn bancari es va executar. Es conserven
els imports bruts de tots els documents. Cap suma efectiva equival a una
prova de devolució.

## Propietaris i dependències

| Àmbit | Responsabilitat d'aquest paquet | Propietari / frontera que es conserva |
| --- | --- | --- |
| #1410, estructura i ETL | Inventari, deltes, còpies directes, plans de divisió/backfill, conciliació i reproducció | Mateix MigrationRunner i eines dels canals; correccions en branca revisada, sense merge a `main`. |
| UC011, #870 i dependències relacionades | Entrades canòniques, classificacions aprovades, permís finit, anotacions i pont documental | Servei/importador propietari. Verificar integració de les revisions concretes; una PR oberta no és codi integrat a `main`. |
| UC090 | Lliurar fonts i comprovacions de llinatge documental | El propietari manté pagador, assignacions financeres, consentiment, saldo i devolucions. No hi ha un importador UC090 legacy nou ni execució bancària dins aquest ETL. |
| INTRA / permisos | Copiar dades d'`intranet_prisma`, preparar permisos coneguts i quarantena | Revisió de permisos i autoritzador del canal. No recuperar la intranet GESTIO retirada. |
| CURS/PACK/GRUP, regals i Redsys | Preservar fonts, IDs, agrupacions, relacions acreditades i handoffs revisats | Serveis operatius propietaris: no reconstruir intents, callbacks, liquidacions, consentiments o drets actius per omplir taules buides. |
| Operació / hosting | Guia, perfils i evidències preparats | Export final, comptes, guard d'entorn, hosting, tall i activació requereixen execució posterior revisada. |

Les decisions C50 són l'[arxiu finit de vuit documents](../../00-control/01-governanca/DEC-UC011-HISTORICAL-BEFOREPAYMENT-ARCHIVE8-2026-11-05-01.md),
la [classificació R](../../00-control/01-governanca/DEC-UC011-HISTORICAL-R-CLASSIFICATION-2026-11-05-02.md)
i la seva [addenda](../../00-control/01-governanca/DEC-UC011-HISTORICAL-R-CLASSIFICATION-ADDENDUM-2026-11-05-03.md),
les [duplicitats](../../00-control/01-governanca/DEC-UC011-HISTORICAL-DUPLICATE-ANNULMENTS-2026-11-05-01.md),
el [llinatge additiu](../../00-control/01-governanca/DEC-UC011-HISTORICAL-LINEAGE-CORRECTION-2026-11-05-01.md)
i [EXEC50](../../00-control/01-governanca/EXEC-MIGRACIO-DOCUMENTS-RESIDUALS-I-FAMILIES-COMPLETES-2026-11-05-50.md).
La versió final ha de transportar aquests bytes aprovats juntament amb el
codi consumidor; no deduir-ne la integració pel fet d'existir en un candidat.
El manifest PAY revisat conserva les 1.510 entrades originals i afegeix les
21 dependències ja existents del propietari #1515 i les 12 entrades C50.
Són incorporacions al catàleg de desplegament, no una reimplementació
d'aquelles 21 eines. Verificar-ne la presència al release seleccionat: un
context de fonts C50 no substitueix el release PAY complet. Aquest control
d'inventari no executa ni autoritza cap desplegament.

## Reproducció privada abans d'aplicar

1. Conservar immutable el kit C46, SHA-256
   `9defd5c84ad2fa2941d204268915cc91368eae9a39e5b6df99e0d1009e63692b`.
   Recuperar-lo i verificar parts/manifest segons la guia C46; afegir el
   suplement C50 amb manifest propi. El SHA de transport, l'inventari i
   els rebuts d'extracció/lliurament es verifiquen al manifest extern;
   no s'insereixen dins dels documents que formen part del mateix ZIP.
   Dumps, ZIP, deltes, credencials, payloads
   i rebuts personals romanen fora de Git i del DocumentRoot, en espai privat.
2. Fixar el checkout canònic revisat, el perfil C50 real, els hashes externs
   dels materials i el runtime. La plantilla de perfil i les fixtures de
   tests no són un perfil lliurat. No substituir el context C50 pel 126b
   històric del propietari ni modificar aquell context antic.
   La ruta pública del perfil és
   `scripts/migration/4bd-2026-10-29/current_source_profile_c50.json`,
   SHA-256 `8849d3bfc18edf7e7ddd4df5928fa363fc317aacffeba36680f331c7bc5f5d97`.
   És el perfil R7 qualificat de 950 fonts. Els rebuts R5 conserven el perfil
   `1dc9d45507712fb01729fc98a399a119ce511575b1e29b63c7dfbcdedb4e457d`;
   no es reescriuen per fer-los passar per una execució R7.
   El muntatge del suplement és una recepta i un manifest privats; no hi ha
   un assembler C50 públic nou. `reproduce_4bd_release.py` continua essent
   el launcher C43 i no reprodueix el conjunt C50.
3. Regenerar la preparació amb el CLI existent i el perfil R7 qualificat,
   en un directori nou. S'ha executat realment una preparació R7 completa,
   seguida de verify i comparació amb sortida 0; la recepta següent permet
   reproduir-la amb els paths privats revisats. La prova R5 anterior es
   conserva amb el seu perfil. Cap de les dues aplica dades:

   ```sh
   C50_PROFILE_SHA256=8849d3bfc18edf7e7ddd4df5928fa363fc317aacffeba36680f331c7bc5f5d97
   : "${C50_CODE:?Directori absolut del codi C50 R7 verificat}"
   : "${KIT_DIR:?Directori privat del kit C46 verificat}"
   : "${WORK_DIR:?Directori de treball privat 0700}"
   python3 -B "$C50_CODE/scripts/migration/4bd-2026-10-29/prepare_four_db_migration.py" \
     --mode prepare --scope all --zero-date-policy preserve-legacy --batch-size 100 \
     --source-dir "$KIT_DIR/sources/originals" --out-private "$WORK_DIR/c50-r7-prepare" \
     --uc011-owner-checkout "$KIT_DIR/sources/uc011-reviewed-profile" \
     --uc011-owner-ref 126b54e3f1051af3ef550e44be46d2d2eb60da3c \
     --prepare-invoice-migration --invoice-candidate-scope all-sif-id-gaps \
     --source-profile current91-c50 --source-profile-sha256 "$C50_PROFILE_SHA256"
   ```

4. Verificar la sortida nova amb `--mode verify-package`, `--prepared-dir`,
   `--expected-report-sha256`, `--source-profile current91-c50` i el mateix
   `--source-profile-sha256`. Comparar-la amb el paquet de referència amb
   `compare_4bd_reproduction.py`, seleccionant explícitament el checkout
   reproduït i el perfil C50. S'han d'admetre només els canvis de metadades
   revisats; cap diferència de SQL/CSV/payload es justifica amb normalització
   genèrica. La verificació del transport del suplement té un rebut extern separat.
   El contrast C46–C50 usa dos rebuts amb base comuna C43, mantenint el
   perfil de cada tall i la verificació C46 original. No s'ha de presentar
   com a executada una comparació directa C46→C50 que l'eina no fa.
   Els rebuts nous R7 de prepare, verify, comparació C43→R7 i contrast
   compartit amb C46 són reals i tenen sortida 0. La comparació anterior
   de R5 amb eina R7 conserva separadament checkout, report i perfil R5;
   no s'ha reutilitzat com si acredités aquesta preparació nova.
5. Restaurar còpies descartables amb totes les dades preexistents, no només
   esquemes buits. Qualificar propietat del procés, xarxa desactivada,
   PID/start ticks, socket, UUID, esquemes LAB i perfil abans de PDO. Usar els
   drivers existents de les cinc cohorts anteriors i els assaigs C50, amb
   els manifests privats exactes. Cap perfil o UUID de LAB és reutilitzable
   a DEV. Completar apply/replay, negatius, rollback i preservació de quatre
   BD, incloent triggers, rutines, ledger, comptadors i cadena.

La regeneració genèrica anterior conserva el perfil propietari 126b i els
seus candidats/staging. No incorpora automàticament les decisions C50.
Es regenera i compara com a preparació genèrica estable, sense editar els
reports històrics per canviar-ne els resultats. El suplement privat C50 és
la font operativa revisada per als 335+39 inputs seleccionats, les seves
capacitats finites i el paquet documental JSON/ZIP 33. Els «39 en revisió»
dels reports genèrics anteriors descriuen aquell tall, no un nou bloqueig
funcional vigent. No importar els 495 candidats genèrics com si fossin un
lot qualificat: inclouen els 121 SL exclosos de SIF, i la qualificació de cada
entrada s'acredita pels dossiers i polítiques del seu lot exacte.

No hi ha una ordre única que autoritzi totes les fases. Els flags
`--coexistence-permit-file`/`--coexistence-permit-sha256` de l'importador
corresponen al permís dels 65 documents; no s'amplia per incloure els 39.
Els vuit documents finits utilitzen els nous flags
`--finite-archive-permit-file`/`--finite-archive-permit-sha256` del mateix CLI.
La capacitat conserva també la reclamació històrica única de `SOURCE_ID`;
només dispensa la vinculació operativa UC004 del lot exacte aprovat.

Els originals de totes les R d'aquests 374 documents pertanyen a les 63.977
identitats inicials, fora dels nous lots. L'importador existent no resol ni
substitueix UUID de pares: el dataset requereix conservar els UUID de la
instantània inicial revisada.
Els 298 UUID antics referenciats pels pares de les 293 R i els nou nodes dels tres llinatges s'han contrastat amb les 63.977 identitats inicials: cadascun té una única coincidència i l'ID d'origen correcte, sense dependre dels UUID nous generats al LAB.
El repositori canònic comprova UUID, número i
reclamació de font dins la transacció. Si no concorden, aturar-se i revisar;
no modificar els inputs o el material antic per fer-los passar. La capacitat
d'inspecció de material amb rebind limitat no és un permís d'importació en
una destinació arbitrària amb identitats assignades de nou.

### Controls portables del suplement privat

El suplement inclou `tools/bootstrap-c50-controls.py`, un generador offline
de referències locals, i `tools/verify-c50-offline.php`, que delega als
builders i lectors canònics. No inclou runtime PHP, configuració, credencials,
dumps duplicats ni un segon importador. Els scripts de proves natives amb
paths originals es conserven com a evidència, però no són necessaris per
executar els 39 inputs amb el CLI existent.

Verificar primer el SHA extern de l'inventari privat d'actius. Amb el codi
C50 complet revisat i directoris privats fora del checkout/DocumentRoot,
crear un directori de controls nou:

```sh
python3 "$C50_ASSETS/tools/bootstrap-c50-controls.py" \
  "--package-dir=$C50_ASSETS" \
  "--assets-sha256=$C50_REVIEWED_ASSET_MANIFEST_SHA256" \
  "--runtime-dir=$C50_CODE" \
  "--controls-dir=$C50_NEW_CONTROLS"
```

No reutilitzar els controls generats durant l'assaig: porten paths del seu
muntatge. El bootstrap retorna el path i SHA de `local-controls_PRIVATE.json`.
Verificar-lo amb el runtime PHP sense PDO/mysqli revisat:

```sh
"${C50_PHP_NO_DB[@]}" "$C50_ASSETS/tools/verify-c50-offline.php" \
  "$C50_NEW_CONTROLS/local-controls_PRIVATE.json" \
  "$C50_LOCAL_CONTROLS_SHA256"
```

Els 39 inputs i payloads, els tres artefactes finits, el JSON/ZIP 33,
l'índex original i el manifest forense 374 romanen byte a byte intactes.
Només es reemplacen les 748 referències `.file` operatives del manifest 374
nou i les referències externes dels bindings nous. El digest semàntic del
conjunt no canvia. Els paths antics dins dels originals forenses són
etiquetes de procedència, no dependències a resoldre.

La comprovació offline R7 s'ha executat amb `/tmp`, `/workspace`, `/root`
i `/dev/shm` antics ocults, xarxa aïllada i codi/actius només de lectura.
Els lectors canònics han reconstruït els 374 materials, verificat les
33 fonts JSON/ZIP i els 39 inputs amb els vuit permisos exactes, sense
PDO ni SQL. El rebut és
`0f9b9ffff85e891154f5cdf1916fdd6b78b5744a981d276da30bac2cfbbe90f4`,
amb inventari d'actius immutable
`25374b46ac38681c72cb46133b803b9a27592534dc376c29142a0748a7023115`.
Els rebuts anteriors R3/R5/R6 conserven el seu abast original. L'acceptació
del transport exigeix el rebut extern de l'assaig sobre el codi i actius
extrets del ZIP final; aquest resultat de fonts no acredita una BD o el hosting.

`owner39-command-plan_PRIVATE.json` conté els 39 vectors d'arguments amb
paths locals per a `process-historical-invoice-migration.php`. El marcador
inicial `PHP_CLI` es substitueix pel prefix PHP revisat, mantenint literalment
els altres arguments; cada entrada usa un input original, mai el payload
normalitzat. Només vuit entrades seleccionen el permís finit. No s'executa
cap ordre en generar el pla. En l'aplicació posterior, conservar cada
resultat privat i aturar-se al primer error o resultat inesperat. Els guards
previs i el rollback canònics continuen vigents; no hi ha atomicitat del lot
sencer ni sobreescriptura de divergències.

Es poden qualificar sense connexió els artefactes d'anotació: duplicitats
amb `annotate-historical-invoice-duplicates.php --mode=qualify-artifact
--artifact-file=... --artifact-sha256=...`; llinatge amb
`process-historical-lineage-annotations.php --plan-file=... --plan-sha256=...`
**sense** `--confirm`. No confondre aquesta qualificació pura amb dry-run
físic o aplicació.

## Ordre del traspàs posterior revisat

| Pas | Operació | Condició de sortida |
| --- | --- | --- |
| 1 | Tall de fonts, còpies de seguretat i exports coherents dels quatre canals | El sistema antic continua funcionant: detectar noves factures i canvis de contingut, no només MAX(ID). Si canvia la font, regenerar i revisar; cap ampliació automàtica de cohorts finites. |
| 2 | Preflight físic SELECT-only i perfils actuals per esquema | Versions, servidor/UUID, esquema seleccionat, comptes, columnes/defaults, índexs, FK/CHECK, engines, triggers/rutines, ledger i canvis parcials coneguts. Absència no es presenta com zero. |
| 3 | Estructura WEB/INTRA i GESTIO pels procediments canònics | Plans additius actuals; opcions explícites. IDPAG amb `prepare_idpag_sequence_schema.py`; engine GESTIO amb `prepare_gestio_estat_engine.py`. No importar el SQL autònom antic com a reparació cega. |
| 4 | Estructura SIF amb `prepare_pending_migrations.py`, `plan-structure-migrations.php` i `apply-structure-migration-prefix.php` | 149 fonts canòniques i mateix ledger; sense seeds. El guard superior a 14 ha d'estar resolt pel procediment d'aplicació revisat, sense bypass. |
| 5 | Dades no fiscals amb els plans i 60 lots existents | Dry-run; UPDATE C37 aprovat, verify, INSERT absents, represa i verify complet. Una clau igual amb tercer contingut queda en revisió. No desactivar FK. |
| 6 | Derivacions complexes i còpia administrativa GESTIO | Handoffs acreditats de CURS/PACK/GRUP, alumnes i inscripcions; 65 factures GESTIO absents conservant els 24 camps originals. No modificar factures ja existents ni fabricar taules operatives. |
| 7 | Permisos INTRA; finalització WEB; reconciliació IDPAG | Snapshot RBAC fresc, coneguts i quarantena 10/11/12/72; `finalize_web_data_migration.py` i després highwater monòton, amb escriptors aturats i verificació fresca. |
| 8 | Preparació de coexistència UC011 i estructura inactiva corresponent | Fase 149 mitjançant la ruta canònica `--coexistence-hold-schema`; 148 predecessors exactes i sense seeds. Pla UNBOUND no és permís. Qualsevol activació del hold és un pas posterior explícit, no part d'aquesta preparació. |
| 9 | Imports UC011: cohorts anteriors i tres rols residuals separats | Mateix CLI `process-historical-invoice-migration.php --payload-file=... --confirm=IMPORT_HISTORICAL_ONLY_TO_SIF_DEV`, únicament durant aplicació autoritzada i amb el permís corresponent. Verificar els guards i readiness canònics d'esquema/ledger/seeds abans d'importar; el prefix estructural no executa seeds implícits. Conservar els UUID dels pares originals, verificar material, claim única i R tipada, i repetir amb resultat idempotent. Aturar-se al primer conflicte. |
| 10 | Anotacions de duplicitat i llinatge | Els documents han d'existir. Nou parells per als nou membres de quatre grups i tres parells de llinatge; replay sense nous events. Imports, números, capçaleres, línies i arestes antigues intactes. |
| 11 | Projecció documental amb el preparador i worker existents | Preparar cinc plans anteriors i el pla nou de 33 amb UUID/perfils reals; preflight, apply i resume amb journal privat durable. No generar sis vincles ajornats ni drets individuals del grup. |
| 12 | Postflight global SELECT-only i contrast dels quatre exports finals | Recompte d'origen/destí/absents/divergents/orfes/exclosos per taula i cohort, material dels nous documents, raw/efectiu de les anotacions, relacions i preservació integral. Cap REVIEW ocult. |
| 13 | Acceptació WEB→PAY, propietaris i hosting | Configuració efectiva, permisos, URLs d'entorn i consumidors verificats. Activació fiscal, desplegament i tall són decisions separades. |

La projecció usa les opcions reals
`preview-web-sif-invoice-projection-uc011.php --prepare-historical-plan
--source-cases=... --source-cases-sha256=... --handoff-zip=...
--target-profile=... --target-profile-sha256=... --out-private=...` i
`sync-web-invoice-relations.php --historical-plan=... --historical-sha256=...
--journal-dir=... --mode=preflight`. L'aplicació i la represa reutilitzen
aquest últim CLI i el mateix pla/journal. Exigir `scope_remaining=0` i
`outbox_scope_complete=true`; zero processats no prova compleció. El worker
processa com a màxim 20 elements per invocació i la represa conserva
exactament el pla i journal revisats. Els modes `preflight` i `apply` són
d'aquest worker; no són opcions de l'importador històric.

El lector global real és `postflight-uc011-historical-source-closure.php`
amb `--bindings-file` i `--bindings-sha256` dels controls locals nous. Sense
`--inspect` només valida fonts, sense connexió. La lectura posterior DEV
requereix `--inspect=CONTROLLED_DEV_READ_ONLY`, `--profile-file`,
`--profile-sha256` i `--output-file` nou en directori privat 0700. El perfil
de lectura i el servidor/UUID es revisen abans de PDO; no s'activen flags ni
es requereix un compte d'escriptura. L'èxit és
`QUALIFIED_SIF_SOURCE_AND_NEW_MATERIAL_SCOPE`, de nivell
`COMPONENT_COVERAGE`: conjunt exacte de 64.351 identitats, 374 materials,
nou membres de duplicitat en quatre grups i tres llinatges efectius. No és
un PASS de tots els materials antics, de tots els fluxos financers ni de
les altres BD; les evidències separades continuen sent obligatòries.

## Evidències locals acreditades i abast del tancament

Els vuit productors següents tenen resultat genuí i sortida real 0. El
context de cada prova es conserva: no s'han repetit ni reetiquetat com a R7
les execucions anteriors C46/R3/R4/R5.

| Productor | Context real | Resultat acreditat i SHA-256 del rebut privat |
| --- | --- | --- |
| 335 documents anteriors | C46 congelat | 335 imports/replays i 335 projeccions WEB; `101df899d2e1ba2a0a71a78daca99cf597fd9e99fb4a9e16928373c5ad5189d5` |
| 7 residuals ordinaris | C46 congelat | 7 imports/replays; `10512e7ef2079ff359c8feb4d34eb6e696886de6fe3eabb7df48ec99d64f9fdc` |
| 24 residuals ordinaris | R3 | 24 imports/replays; `ad7597891fd876ef9310b827d3dce6512259411cffa23dfa7e936fcb609a5c67` |
| 8 històrics amb permís finit | R3 | 8 imports/replays, 8 rebuigs sense permís i 8 mutacions rebutjades; zero reclamacions operatives UC004 per a aquest lot; `1be323e2fa51492ffa2f496143b69dfff4a0b5d0cd6a2286c5bc06bbd8e94420` |
| 9 membres de duplicitat | R4 | 9 anotacions, replay, 4 grups i lectors FULL/MINIMAL; `81c422a9fb18a684fe2f27271e6af2660d7f3c4bb1f491c41a43684b04fd013b` |
| 3 llinatges efectius | R5 | 3 anotacions/replay, control positiu amb rollback i negatius causals; 3 arestes crues i 9 cossos antics intactes; `605001942023c396f2a5c0d5a67644db15cd4ace2523158cf827ae92157b7d9b` |
| 33 projeccions documentals residuals | R5 | 33 vincles nous, represa, negatius i comprovació dels 39 materials abans/després; `3ab0b86e0b1104a4eeef7c18d40d1eb785e31cc5170f64bc0376bde574bdb0ed` |
| GLOBAL d'identitats/materials | R5 | 64.351 identitats exactes, 374 materials, 9 membres/4 grups i 3 llinatges; zero absents, extres o duplicats; `36cc643e8aee9f63ccd3ad6fb073110fc2aee83addb71cc5be7b4e9e132ac8f5` |

La preservació combinada també és PASS, rebut
`ce3b222f756f38e9194c07dffa5cb2a39d96bb196aebcbb626db8e86e99f6261`:
1.914.344 files del baseline complet d'assaig, 290 taules originals i 291
taules finals, amb 1.918.759 files finals. S'han verificat les addicions
exactes: 374 capçaleres, 374 línies, 374 reclamacions i 374 vincles
històrics; 293 arestes tipades; 368 vincles WEB i 368 files en cadascuna de
les taules outbox/projecció; i 748 esdeveniments d'importació/reús en cada
log, més 12 anotacions aparellades (9+3), fins a 760 esdeveniments nous per log.
La història crua, els comptadors fiscals, la cadena, les fonts canòniques
149 i els programes emmagatzemats continuen conformes. No s'afirma que els
AUTO_INCREMENT tècnics siguin immutables: un rollback pot deixar salts
sense canviar les files ni els comptadors fiscals.

Els quatre exports complets i frescos són PASS, rebut
`15894a4aac124c79f6d59e9a0a41675b2616fafd92f9434ca1dfa1e1261a138b`,
amb manifest
`900b1ccbc7df9c785cb0a8faff3d449fcc09aaedd67a221daa56e87e1a9bf518`.
Són còpies del LAB per al postflight offline i per reproduir l'evidència;
no són SQL d'aplicació directa a DEV, ni autoritzen copiar-hi el ledger,
les identitats noves del LAB o els seus registres tècnics. No es declara
una transacció atòmica comuna a les quatre BD: l'export es va fer amb els
escriptors de l'assaig aturats i comprovacions de preservació.

## Postflight final offline i complements acotats

El CLI canònic R7 ha processat els quatre exports finals del mateix manifest
`900b1ccbc7df9c785cb0a8faff3d449fcc09aaedd67a221daa56e87e1a9bf518`,
amb tall temporal INTRA fixat a `2026-11-05 18:47:30`. La sortida real és 2,
en 969,467 s i amb pic RSS de 1.751.944 KiB. És un resultat vàlid en REVIEW:
no s'ha forçat un PASS ni s'han canviat els seus flags o recomptes NULL.
Report `2ff070fbb51d8a934dd99ada2473b0a046c2ff5e1c327de209dde2ab45548da7`;
execució `4f3035d2c5f108f149222e899be7a395c13e0ff8c98e4d790bbfa926086ad661`.

| Àmbit real del postflight | Resultat i qualificació |
| --- | --- |
| Còpies projectades no fiscals | 497.727 files d'origen/destí coincidents, zero absents, divergents o extres; inclou les projeccions inertes INTRA aprovades. |
| Històric administratiu GESTIO | 64.472 files: 64.441 literals exactes i 31 diferències conegudes —17 àlies D i 14 protegides—; zero absents, extres o claus ambigües. No s'autoritza cap UPDATE d'aquestes 31. |
| Referències acadèmiques | Totes les mètriques contrastades tenen delta 0; es conserven les anomalies d'origen, sense convertir-les en noves FK o drets. |
| Referències SIF/WEB | 64.351 parells SIF i 64.345 WEB coincidents; els sis absents a WEB són els vincles ajornats aprovats. Zero UUID WEB absent a SIF i zero parells duplicats. |
| Referències temporals INTRA | Mateixos recomptes d'origen/destí: una entitat sense grup, una sense candidat actiu, un solapament estricte i 79 contactes de límit inclusiu. Cap història reescrita. |
| Preservació WEB existent | PASS limitat a dues taules: `estat` amb zero files i `web_sif_resource_link` amb 118.484 files exactes. No és un PASS de totes les taules WEB. |
| Preservació SIF existent | 79 taules inventariades, 78 comparades: 74 PASS i cinc REVIEW. Els agregats de coincidències/absències/divergències/extres continuen NULL per la taula no comparada. |
| RBAC estricte | REVIEW i resum/absències NULL per les referències als quatre rols absents. La quarantena aprovada es qualifica al complement separat, sense modificar aquest report. |

Les cinc REVIEW SIF corresponen a `commercial_operation_party`, dos logs
amb 760 files noves cadascun i les dues normalitzacions UC010 no acceptades
automàticament. Els logs conserven totes les files antigues sense absents
o divergències; les 760 addicions de cada log són les 748 d'import/reús i
12 anotacions ja verificades nativament. `sif_declaration` —zero files— i
`sif_version_state` —una fila— coincideixen, però l'eina conserva la revisió
de l'estat canònic de normalització.

El complement de `commercial_operation_party` acredita separadament les
118.484 files i 13 columnes originals —1.540.292 cel·les— mitjançant la
cadena existent de testimonis i exports pinats, sense una nova comparació
de dumps. El canvi físic és només `NIF_CIF varchar(20)` → `varchar(30)`;
la resta de metadades de columna es conserva. No s'admet trim, canvi de
majúscules, padding o coerció numèrica. El postflight genèric omet la
comparació per aquest canvi de tipus i conserva legítimament REVIEW/NULL;
el complement no qualifica la ruta d'execució estructural o el ledger C20.
Rebut `05b23ac98a748222c7f14439c1f4a549bdffb09422a73df36fae84250b3d2ac7`.

El complement RBAC ha consumit el snapshot exacte d'aquest postflight amb
l'analitzador existent, sense SQL: esperades/existents 54 relacions usuari/rol,
596 permisos d'apartat i 87 associacions READ de navegació; zero absents,
grants injustificats o grants als rols desconeguts. Les referències
10/11/12/72 continuen en quarantena. El flag d'aprovació READ del report de
l'eina es conserva `false`: només s'activa quan emet SQL, cosa que aquesta
lectura no ha demanat; l'autoritat externa continua sent EXEC40.
Rebut `83558c841fe1cf81f40cbc2c2d408b693d8ca74b463bdda7cb6a9f67dc2ede53`.

El postflight offline no recull FK físiques en un servidor en directe ni
certifica frescor, identitat de hosting o totes les taules poblades. Els
zero orfes de l'assaig natiu es mantenen en el seu abast de laboratori;
no substitueixen el preflight i el postflight del futur destí real.

L'auditoria separada dels 63.977 SIF inicials ha contrastat NIF, nom/adreça,
codis postals/població, E_FACT, origen i SOURCE_ID de línia, amb una línia
per factura. Els 30 registres d'incidència corresponen a 29 identitats, totes
dins dels 17 àlies D i 12 dels 14 casos protegits; no hi ha casos nous fora
d'aquests cohorts per als camps auditats. No equival a recertificar IVA,
NIF de l'emissor, semàntica de conceptes o motius/modes de totes les R.
Les altres dues divergències GESTIO protegides afecten camps fora d'aquesta
comparació i continuen protegides; no es declaren resoltes per analogia.
La preservació no converteix una dada desconeguda en una dada conciliada.

| Evidència | Estat d'aquest tall documental |
| --- | --- |
| Antecedent: perfil i font R5 | Qualificats: 950 fonts, perfil `1dc9d45507712fb01729fc98a399a119ce511575b1e29b63c7dfbcdedb4e457d`, manifest `38661f266d22e58271f2724afe4f978c476d5868a9bb5bcd6cbf8f7d943b8fa2`; 157 tests de font +96 tests públics de linatge +3 lints reals, sense PDO/SQL. |
| Perfil i font actuals R7 | 950 fonts; perfil `8849d3bfc18edf7e7ddd4df5928fa363fc317aacffeba36680f331c7bc5f5d97`, manifest `d2e1dcd5600096f399088e77feac1080ffe437c31836ea6d649907c38ad26d04`; 171 proves de font/comparador reals, rebut `0c02c832b48c721434940295dc991a24ba6997f39bfc253538f80ba31eb6d775`. Només quatre fitxers tècnics de comparador/test/pins difereixen de R5; PHP, SQL i transformacions de files es conserven. |
| Qualificació de font 39 | 1.881 comprovacions; decisions i materials resolts. |
| Vuit productors natius | PASS i sortida 0, amb els contextos reals de la taula anterior. |
| Combinat 374 i exports 4 BD | PASS amb els rebuts exactes anteriors; no són el postflight offline complet. |
| Antecedent: portabilitat R5 | PASS amb `/tmp` i `/workspace` antics ocults, xarxa aïllada i lectors canònics sense PDO/SQL; rebut `ea939f5259d68d4ac1688007ee7c75a682b477250958f32d65f119198803e514`. |
| Portabilitat actual R7 | PASS amb els roots antics ocults i zero PDO/SQL; rebut `0f9b9ffff85e891154f5cdf1916fdd6b78b5744a981d276da30bac2cfbbe90f4`. L'assaig del ZIP final extret és posterior i separat. |
| Regeneració completa C50 R5 | Sortida 0: 1.263,72 s, pic RSS 1.116.884 KiB; 861 fitxers totals, dels quals 860 són artefactes inventariats, 60 lots / 3.075 files / 37 taules de destí. Mesura `c151b4494a1ce0a9ad2d832ab15034df7ee792dd00a4b7db9486b33cff5fe10a`; report `0026c97e885a0084ed6b88f96d9cd8120dc65bcd5737edc40304c32440303850`, estat `PREPARED_NOT_APPLIED`. |
| Verificació del paquet regenerat R5 | Sortida 0: 3,63 s; rebut `cb9f87497ed7d50666266f7febc3e931c09599a9563114134565eecbd90ecce2`, contra el report i perfil anteriors. |
| Comparació canònica C43→R5 amb eina R7 | Sortida 0 en 15,26 s, pic RSS 90.668 KiB; 860 artefactes, 849 byte exactes i 11 metadades validades pel contracte acotat. Rebut `5a58abec92f167b492fe98f23a50629bc596f266cd5c212cebca444b059ae453`; mesura `dcecaef314de23a3131064bab90da9c080028d981c743ca44cde865eff4ae826`. El preparat i perfil continuen sent R5. |
| Preparació completa nova R7 | Sortida 0 en 927,55 s, pic RSS 1.115.876 KiB; 861 fitxers / 292.048.783 bytes, 860 artefactes, 60 lots / 3.075 files / 37 destins. Report `fcd95d5ec556f482d2970fbc6822fd586f0df2c00b2bd0852e0af7a76df758b8`, mesura `ccaf7b834e6420087f9b2e2b97509bee2425dfae7c106fff496b47b16132c85f`. |
| Verificació del paquet R7 | Sortida 0, mesura `87566b8ac5da75a4a89ccde0c29e5d8d0c1609935284b607da35b32fc4db7932`, contra el report i perfil R7; no és un verify R5 reetiquetat. |
| Comparació canònica C43→R7 | Sortida 0 en 41,18 s, pic RSS 90.704 KiB; 849 artefactes byte exactes i 11 metadades acotades. Rebut `48e0ca656a97ee3734c8d5d81779f8b732a644dcd31472b9eca286fec505f816`, mesura `9fc02f61f4f14181d141d56e8f70062d2c8efbced18e04a17ede85285c5f2e83`. |
| Contrast compartit C46/R7 | 849 artefactes exactes entre els dos preparats, amb 11 metadades validades independentment contra la mateixa base C43. Rebut `e8626c09046b2c3b011d6b6ebc6cc178aa10caa88d027918dc868cc23c237249`; no és una comparació directa C46 admesa pel CLI. |
| Postflight offline complet sobre els quatre exports frescos | Vàlid en REVIEW, sortida 2; report `2ff070fbb51d8a934dd99ada2473b0a046c2ff5e1c327de209dde2ab45548da7`, execució `4f3035d2c5f108f149222e899be7a395c13e0ff8c98e4d790bbfa926086ad661`. Abast i complements acotats descrits abans; conserva REVIEW/NULL i no és un certificat fiscal complet dels 63.977 antics. |
| Verificació del transport privat | S'acredita amb inventari i rebuts externs de transport, roundtrip, assaig canònic sobre l'extracció i lliurament. No s'autocertifica des d'aquest document ni s'hi incorpora el SHA del mateix ZIP. El backup RECOVERY no és el lliurament final. |
| CI remota, DEV i hosting | No acreditats per aquests assaigs. Preparació local, traspàs real, activació i validació funcional són estats independents. |

La **preparació reproduïble C50 està qualificada per a aquest abast**:
font R7, reproducció completa, natives en els seus contextos, preservació,
exports i postflight REVIEW amb els dos complements acotats. L'acceptació
del transport exigeix els seus rebuts externs reals de roundtrip, extracció,
assaig i lliurament; aquests documents congelats no els autocertifiquen.

El traspàs posterior a DEV exigeix fonts i perfils actuals, procediment
revisat del guard fix superior a 14, comprovacions de CI, acceptació dels
propietaris i proves del destí/hosting. La finestra estructural no llisca
en repetir-la. No es declara que totes les taules operatives estiguin plenes
ni que tot el material fiscal antic s'hagi recertificat. SQL o JSON generats
no constitueixen autorització d'aplicació, activació o merge.
