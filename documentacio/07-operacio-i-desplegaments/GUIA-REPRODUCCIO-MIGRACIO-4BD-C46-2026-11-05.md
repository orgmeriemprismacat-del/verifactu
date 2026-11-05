# Guia activa de reproducció de la migració de quatre BD — C46–C49

**Tall: 05/11/2026. Preparació i proves de laboratori; aplicació real no executada.**
Aquest document ordena la reproducció offline i el traspàs posterior de WEB,
GESTIO, INTRA i SIF. Conserva la [guia C44](MIGRACIO-KIT-REPRODUCCIO-C44-2026-11-04.md),
el [tall C45](MIGRACIO-PONT-HISTORIC-I-REVISIONS-C45-2026-11-05.md) i els seus
resultats històrics. No substitueix els informes antics per resultats del codi nou.
Les autoritats són el [registre](../../00-control/01-governanca/registre-decisions.md),
[EXEC45](../../00-control/01-governanca/EXEC-MIGRACIO-PONT-DOCUMENTAL-I-CONCILIACIO-FONTS-2026-11-05-45.md),
[EXEC46](../../00-control/01-governanca/EXEC-MIGRACIO-LOT-DOCUMENTAL-R10-SEPARAT-2026-11-05-46.md),
[EXEC47](../../00-control/01-governanca/EXEC-MIGRACIO-RETORNS-LEGACY-ACREDITATS-2026-11-05-47.md),
[EXEC48](../../00-control/01-governanca/EXEC-MIGRACIO-BESCANVIS-REGAL-PREPAGATS-2026-11-05-48.md)
i [EXEC49](../../00-control/01-governanca/EXEC-MIGRACIO-RETORNS-RESIDUALS-ACREDITATS-2026-11-05-49.md).

Hi ha tres recorreguts independents: regenerar els paquets complets a partir
dels originals i exports C43; reproduir els assaigs dels lots documentals en
fixtures LAB; aplicar posteriorment plans revisats als servidors reals.
Els dos primers no acrediten el tercer. No s'ha executat SQL sobre les quatre
BD reals ni s'ha activat fiscalitat, cobraments, devolucions, desplegaments o merge.

## Estat acreditat i revisions conservades

El cens de **495 identitats absents a SIF** es distribueix així:

| Disposició actual | Casos | Límit |
| --- | ---: | --- |
| Lots documentals qualificats en LAB | 335 = 72 + 10 + 243 + 2 + 8 | Cinc lots finits amb fonts, material i plans separats; no són 335 imports nous executats amb el mateix codi en una sola passada. |
| Revisió pendent | 39 = 24 R + 15 A | La qualificació de la resta no admet aquests casos. Les raons conegudes fora de C41 es conserven com a tals; no es converteixen en desconeixement genèric. |
| SL només GESTIO | 121 | Exclusió de la importació SIF conservada; no són una cua d'imports documentals. |

Les 15 A inclouen casos emesos abans del cobrament i sis vinculacions ja
ajornades. No hi ha una excepció UC004 aprovada per convertir aquests casos
en flag zero. Els dos bescanvis prepagats admesos tenen proves originals
pròpies; no relaxen el guard temporal genèric. Les R admeses mantenen el
criteri C41 i `payment_status=UNKNOWN`: un retorn acordat no prova una
devolució bancària executada. La [qualificació de fonts i del full de revisió](../05-proves-i-evidencies/migracions-4bd-2026-10-29/continuation46-source-review-and-current-worksheet-qualification.json)
conserva les disposicions sense emplenar decisions humanes.

Els informes bruts anteriors, inclosos els recomptes 310/302/121, es
preserven. No s'han de restar cohorts a mà ni editar CSV antics per obtenir
el consolidat. El helper existent
[`prepare_4bd_review_disposition.py`](../../scripts/migration/prepare_4bd_review_disposition.py)
emet el consolidat amb els suplements i SHA explícits. La conciliació GESTIO
manté els 17 àlies històrics i les 14 divergències protegides: nou explicacions
documentals i cinc diferències materials; no autoritza sobreescriptures.

| Verificació executada | Resultat i abast |
| --- | --- |
| Preparació completa C46 | exit 0, 637,030426 s; 860 artefactes/63 directoris, 60 lots amb 3.075 INSERT candidats en 37 taules i 976 UPDATE/2.790 camps. És generació de plans, no aplicació. |
| Verificador del paquet C46 | exit 0; report extern `1710592a4e1ab65c99898b4015ebc97aee74dddd2b9a1fca565f6146d863d53e`. |
| Comparació real C46/C43 | 849 artefactes byte a byte i onze JSON amb metadades estrictament delimitades; 355 fonts de context revalidades. SQL, CSV i payloads conservats. |
| Postflight complet C46 amb manifest portable | exit 2, REVIEW vàlid, 1.169,288310 s; quinze artefactes verificats: onze idèntics i quatre JSON amb diferències exactes de metadades. Cap canvi de dades o estat de revisió; no és PASS de traspàs. |
| Verificació/replay natius finals dels cinc lots | 3.585 comprovacions, 485 fitxers de fonts runtime sense canvis. No són cinc imports frescos ni una repetició final de totes les matrius de fallades. |
| Proves natives per fases | 4.593 comprovacions vinculades al codi de cada fase; imports, conflictes, rollback, lease, commit ambigu i concurrència segons els rebuts respectius. Els primers intents fallits es conserven. |
| Workflow offline local r5 | 19/19 passos `run` correctes, 191,838822913 s, PHP 8.4.27/Python 3.13.5. No reprodueix les accions de setup ni el segon job MySQL. |
| Workflow des del transport r11 | 19/19 passos `run` correctes, 160,576879277 s. Codi de només lectura, xarxa desactivada i `/tmp`, `/dev/shm` i `/workspace` originals ocults amb bwrap; mateix workflow. Setup i MySQL continuen separats. |
| CI remota | Els 39 jobs sense passos acreditats no proven execució ni PASS; no s'ha establert una causa remota. |
| Hosting i migració real | No qualificats ni executats en aquest encàrrec. |

Les proves finals són a l'[agregat dels cinc lots](../05-proves-i-evidencies/migracions-4bd-2026-10-29/continuation46-final-five-cohort-native-verification.json)
i a l'[evidència del workflow local](../05-proves-i-evidencies/migracions-4bd-2026-10-29/continuation46-tooling-and-offline-workflow-verification.json).
Una passada local correcta no es reetiqueta com a GitHub Actions correcte.

## Peces existents, construcció i responsabilitats

| Existent | Construït o qualificat en aquesta continuació | Justificació | Acció necessària |
| --- | --- | --- | --- |
| Inventari camp a camp, regles i preparador de quatre BD | Perfil explícit C46 i comparació delimitada | Reproduir amb codi actual sense modificar C43/C45 | Verificar cada context i conservar els SHA externs. |
| 149 SQL SIF, 29 WEB, sis INTRA i dos GESTIO | Cap SQL ni ledger nou | Una única via estructural amb guards i registre natural | Plans físics frescos abans de qualsevol aplicació real. |
| Generadors comercials/INTRA i runner no fiscal | Plans INSERT, UPDATE C37 i represa existents | Separar còpia directa, derivació aprovada i conflicte | Dry-run, aplicació autoritzada i verify complet del mateix àmbit. |
| Importador històric UC011 i normalització del repositori | Delegat pur del material i proves dels lots finits | Comparar el material real sense un segon importador | Resoldre identitats i llinatge al destí efectiu; no reutilitzar UUID LAB. |
| Planner, reader, writer i outbox WEB/SIF | Via documental històrica i cinc descriptors separats | El worker ordinari continua rebutjant històrics | Pla privat, journal durable i preflight del mateix writer. |
| Registre de revisió i fonts originals | Consolidat 335/39/121 amb proves per suplement | Fer visible l'admissió sense alterar els reports bruts | Resoldre les revisions amb el propietari corresponent. |
| Builder RBAC i finalitzador IDPAG | Preparació dels rols coneguts i highwater monòton | No inventar rols, permisos o IDs | Regenerar sobre el destí poblat i comprovat. |
| Propietaris UC090 i operacions comercials/fiscals | Cap migrador ni import bancari nou | Una font legacy no acredita consentiments ni devolucions executades | Traspàs de proves al propietari; operació posterior separada. |
| Kit C44 i eines de reproducció | Contextos auxiliars mínims C43/C45/C46, manifestats | Reproducció sense Git ni descàrregues ocultes | Comprovar el manifest privat final; no desplegar-los com un PAY complet. |

La [matriu taula/camp](../05-bases-de-dades/MIGRACIO-MATRIU-TAULES-CAMPS-2026-10-29.md)
i els [ERD Mermaid existents](../05-bases-de-dades/MIGRACIO-MODELS-ERD-2026-10-29.md)
descriuen les relacions directes i complexes. El catàleg de destins no és
una llista de taules que calgui omplir: snapshots de preus, consentiments,
pagaments, notificacions o registres fiscals no es reconstrueixen sense font
i contracte. Un buit pot ser deliberat, operatiu o pendent de prova.

## Transport privat i entorn de reproducció

El README privat final conté l'enllaç de lliurament, SHA del transport,
manifests de codi/dades, ubicació dels suplements i rebuts. Aquesta guia no
fixa una URL ni un SHA d'un transport encara no segellat. El layout previst és:

```text
arrel/
  payload/code/canonical-c43/
  payload/code/canonical-c45/
  payload/code/canonical-c46/
  data/kit-C44/
  data/current_targets_c46_portable.json
```

El connector de Drive limita cada fitxer a 100 MiB. El ZIP segellat es
lliura en sis parts amb `PARTS_MANIFEST_PRIVATE.json` i
[`reassemble_4bd_transport.py`](../../scripts/migration/reassemble_4bd_transport.py).
Descarregar-los junts fora de Git i executar `python3 reassemble_4bd_transport.py`:
comprova el manifest extern pinat, cada part i el SHA del ZIP complet.
Rebutja contingut canviat i preserva sortides divergents. Aquest bootstrap
extern només reconstrueix bytes; no és un migrador ni necessita cap BD.
El resultat és el mateix ZIP provat, amb els seus 6.218 fitxers i manifest.
L'[evidència de transport](../05-proves-i-evidencies/migracions-4bd-2026-10-29/continuation46-private-kit-and-isolated-transport-verification.json)
distingeix la verificació local de hashes del readback de mida/permisos al Drive.

Són contextos auxiliars de migració amb dependències declarades, no releases
completes de PAY. El conjunt inclou els helpers, SQL, guards, renderer i
referències necessaris; no necessita objectes Git o xarxa per regenerar.
No fusionar contextos ni substituir pins antics pels actuals.

| Context | Identificació congelada |
| --- | --- |
| C43 | Commit `b09f9272d346cfb4f387a211ea3e6f71e151e852`; font de referència C43/C44. |
| C45 | Perfil `current91-c45`, SHA `fb679d7074807b38a7ff620066c805c971c22bef5e37f3e28dd654a8da58f60b`; immutable. |
| C46–C49 | Perfil `current91-c46`, SHA `50caca236b576722d9d191b6e4e8c81d1597d8cdef8259308c85d1ed59755d64`. |

Usar Python 3 i PHP amb les extensions que exigeix cada comprovació; les
versions de la passada local són les indicades més amunt. La generació
offline no requereix connexió MySQL. Els assaigs natius requereixen a més
MySQL 8.0.40 i PDO MySQL. El runtime i les llibreries no s'infereixen dels
contextos de fonts; el README privat identifica el runtime qualificat.

Descomprimir en un lloc privat fora del webroot. Conservar directoris 0700 i
fitxers 0600, espai per als dumps i les sortides completes, i outputs fora
de tots els contextos de codi. No executar processos complets simultanis si
no hi ha memòria suficient. Exemples de variables per a una shell POSIX:

```sh
umask 077
PACKAGE_DIR=/ruta/privada/arrel-del-lliurament
C43_CODE="$PACKAGE_DIR/payload/code/canonical-c43"
C45_CODE="$PACKAGE_DIR/payload/code/canonical-c45"
C46_CODE="$PACKAGE_DIR/payload/code/canonical-c46"
KIT_DIR="$PACKAGE_DIR/data/kit-C44"
WORK_DIR=/ruta/privada/sortides-noves
C46_PROFILE_SHA256=50caca236b576722d9d191b6e4e8c81d1597d8cdef8259308c85d1ed59755d64
KIT_MANIFEST_SHA256=6449aa061b78e87bd61f05de08e694bf3ad1a518402e1e8d23b6554e558cf16a
```

Crear només el directori pare `WORK_DIR`; els noms de sortida nous dels
comandaments següents encara no han d'existir. Conservar logs, stdout,
stderr i exit code reals, inclosos els intents interromputs. Els SHA
esperats provenen del lliurament independent, no només del fitxer verificat.

`sources/originals` conserva els sis fitxers exactes: `gestio (2).sql`,
`web_dev (5).sql`, `gestio_dev (5).sql`, `intra_dev (2).sql`,
`intranet_prisma (3).sql` i `sif_dev (5).sql`. Mantenir una sola entrega
SIF al directori seleccionat; afegir-hi també un ZIP equivalent provoca
`AMBIGUOUS_SOURCE_DELIVERY`. No editar dates zero o dades per eliminar REVIEW.

## Reproducció del tall congelat C43 amb el kit C44

Reutilitzar el launcher existent; **només reprodueix C43**. Inspecció i
verificació del paquet preparat transportat, sense generar una preparació:

```sh
python3 "$C46_CODE/scripts/migration/reproduce_4bd_release.py" \
  --mode inspect --canonical-checkout "$C43_CODE" \
  --kit-root "$KIT_DIR" --expected-manifest-sha256 "$KIT_MANIFEST_SHA256"

python3 "$C46_CODE/scripts/migration/reproduce_4bd_release.py" \
  --mode verify-prepared --canonical-checkout "$C43_CODE" \
  --kit-root "$KIT_DIR" --expected-manifest-sha256 "$KIT_MANIFEST_SHA256"
```

Reproducció completa de la preparació i del postflight antics, cadascun en
una sortida privada nova:

```sh
python3 "$C46_CODE/scripts/migration/reproduce_4bd_release.py" \
  --mode prepare --canonical-checkout "$C43_CODE" \
  --kit-root "$KIT_DIR" --expected-manifest-sha256 "$KIT_MANIFEST_SHA256" \
  --out-private "$WORK_DIR/c43-prepare"

python3 "$C46_CODE/scripts/migration/reproduce_4bd_release.py" \
  --mode postflight --canonical-checkout "$C43_CODE" \
  --kit-root "$KIT_DIR" --expected-manifest-sha256 "$KIT_MANIFEST_SHA256" \
  --out-private "$WORK_DIR/c43-postflight"
```

El launcher genera rebuts i logs, i el CLI canònic escriu dins `canonical/`.
El verificador qualificat retorna `PREPARED_PACKAGE_VERIFIED_NOT_APPLIED`.
El postflight C43 vàlid és `POSTFLIGHT_PREPARED_REVIEW_REQUIRED`, exit 2,
amb report final complet i vinculat. Exit 2 sense aquests artefactes pot
ser bloqueig, no una revisió qualificada. Els exports són els complets del
laboratori C43; no s'han alterat per aparentar l'estat posterior dels 335.

Els vuit casos revisats transportats a C44 es comproven amb
`verify_4bd_reviewed_supplements.py`, `--kit-root`,
`--expected-manifest-sha256` del manifest de suplements i
`--canonical-checkout "$C43_CODE"`; `--php-binary` afegeix la requalificació
pura amb PHP. No confondre aquell SHA amb el del manifest principal.
La [guia C44](MIGRACIO-KIT-REPRODUCCIO-C44-2026-11-04.md) conserva l'ordre complet.

## Preparació completa amb el perfil C46 congelat

Invocar directament el mateix preparador existent amb el perfil explícit.
La ruta UC011 revisada del kit és una font pinada, no un owner HEAD nou:

```sh
python3 -B "$C46_CODE/scripts/migration/4bd-2026-10-29/prepare_four_db_migration.py" \
  --mode prepare --scope all --zero-date-policy preserve-legacy --batch-size 100 \
  --source-dir "$KIT_DIR/sources/originals" \
  --out-private "$WORK_DIR/c46-prepare" \
  --uc011-owner-checkout "$KIT_DIR/sources/uc011-reviewed-profile" \
  --uc011-owner-ref 126b54e3f1051af3ef550e44be46d2d2eb60da3c \
  --prepare-invoice-migration --invoice-candidate-scope all-sif-id-gaps \
  --source-profile current91-c46 --source-profile-sha256 "$C46_PROFILE_SHA256"
```

El perfil revalida 350 inputs de codi, 90 fonts runtime i 58 contractes amb
els rebindings exactes i les autoritats EXEC46–49. Manté els 149 SQL.
No amplia la política de dades o l'admissió de factures. La preparació
completa conserva els materials bruts; les qualificacions dels suplements
viatgen separades. No s'espera que el report brut mostri 335 imports aplicats.

Amb el SHA de la nova preparació contrastat amb el seu rebut independent:

```sh
python3 -B "$C46_CODE/scripts/migration/4bd-2026-10-29/prepare_four_db_migration.py" \
  --mode verify-package --prepared-dir "$WORK_DIR/c46-prepare" \
  --expected-report-sha256 "$REPRODUCED_REPORT_SHA256" \
  --source-profile current91-c46 --source-profile-sha256 "$C46_PROFILE_SHA256"

python3 "$C46_CODE/scripts/migration/compare_4bd_reproduction.py" \
  --canonical-checkout "$C43_CODE" \
  --reference-prepared-dir "$KIT_DIR/migracio-C43/preparat/continuation43-prepared-r1" \
  --reference-report-sha256 e9eb72bc6338bf6490e3a4b9d9fa39fe7f0e4030616a383eada0b2aea399187d \
  --reproduced-prepared-dir "$WORK_DIR/c46-prepare" \
  --reproduced-report-sha256 "$REPRODUCED_REPORT_SHA256" \
  --reproduced-canonical-checkout "$C46_CODE" \
  --source-profile current91-c46 --source-profile-sha256 "$C46_PROFILE_SHA256" \
  --out-private "$WORK_DIR/c46-preparation-comparison.json"
```

El comparador qualifica només els onze JSON de metadades declarats i les
propagacions exactes de hashes, paths i bytes. Un camp desconegut, canvi de
dades, autoritat extra o context divergent bloqueja. No ignorar globalment
timestamps/hashes ni reparar els informes. El tall C45 es pot reproduir
amb la seva [ordre pròpia](MIGRACIO-PONT-HISTORIC-I-REVISIONS-C45-2026-11-05.md),
codi `C45_CODE` i perfil `current91-c45`; no modificar el seu perfil immutable.

## Postflight complet amb els quatre exports antics

El manifest V2 portable conserva els mateixos quatre exports complets C43,
esquemes i metadades. Les rutes `kit-C44/lab/targets/...` són relatives al
directori `data/`; no cal copiar els dumps, crear symlinks ni editar el kit.
Aquest comandament no rep flags d'owner o preparació de factures:

```sh
python3 -B "$C46_CODE/scripts/migration/4bd-2026-10-29/prepare_four_db_migration.py" \
  --mode postflight --scope all --zero-date-policy preserve-legacy \
  --source-dir "$KIT_DIR/sources/originals" \
  --out-private "$WORK_DIR/c46-postflight" \
  --current-targets-manifest "$PACKAGE_DIR/data/current_targets_c46_portable.json" \
  --current-targets-manifest-sha256 fab3b91398904567bc8512b270fe7f0f6bc4af17cae6d0b613d299e209ab394f \
  --intra-as-of '2026-11-04 16:00:00' \
  --source-profile current91-c46 --source-profile-sha256 "$C46_PROFILE_SHA256"
```

La reproducció completa C46 ha acabat amb exit 2 i report vàlid
`POSTFLIGHT_PREPARED_REVIEW_REQUIRED`, SHA
`ca604877e47cf53919045075e4c3af9cdda00e9fa31e639a6669860f4d1282e9`.
La comparació executada amb la recepta estricta C44/C45 comprova quinze
artefactes: onze byte a byte i quatre JSON de metadades. A les vinculacions
de compiladors/perfil s'afegeixen només els dos basenames WEB/GESTIO de
`commercial_diagnostic`, amb el mateix hash de l'export i 19 bytes de
metadades addicionals. El report superior només propaga els SHA, bytes i
còpies internes exactes previstos. Cap dada ni resultat de revisió canvia.
Els binders canònics comproven tots dos conjunts. L'[evidència completa](../05-proves-i-evidencies/migracions-4bd-2026-10-29/continuation46-current-code-full-preparation-and-postflight-verification.json)
separa l'èxit de la comparació de l'estat REVIEW del postflight.
No s'ha afegit un mode postflight al comparador de preparacions.

Els absents i revisions dels exports antics continuaran essent observables.
Ni aquest postflight ni una autocomparació proven l'estat real posterior als
lots LAB. Per al traspàs caldran quatre exports nous coherents del destí
efectivament aplicat i un manifest extern nou.

## Reproducció separada dels cinc lots documentals

Conservar, per cada lot, el JSON de fonts, ZIP immutable, qualificació pura,
digests de material/context/preservació, prova de fixture, perfil del servidor,
pla i journal. No hi ha un flag per admetre cohorts arbitràries ni un
launcher global que restauri i importi els 335 casos. El README privat ha de
vincular cada invocació real al seu paquet i rebut, sense convertir-la en
una ordre de DEV. El daemon LAB de les execucions acreditades està aturat:
els seus antics PID/socket/perfils no són credencials reutilitzables.

Els drivers existents són:

| Prova | Eina versionada |
| --- | --- |
| Pont dels cinc lots, escenaris i verify/replay | [`run-web-invoice-historical-native-private.php`](../../sif/tests/run-web-invoice-historical-native-private.php) |
| Servei ordinari de les deu R | [`run-uc011-source-backed-r10-native-private.php`](../../sif/tests/run-uc011-source-backed-r10-native-private.php) |
| Servei ordinari de les 243 R | [`run-uc011-source-backed-r243-native-private.php`](../../sif/tests/run-uc011-source-backed-r243-native-private.php) |
| Servei ordinari dels dos bescanvis | [`run-uc011-prepaid-gift2-native-private.php`](../../sif/tests/run-uc011-prepaid-gift2-native-private.php) |
| Servei ordinari de les vuit R | [`run-uc011-source-backed-r8-native-private.php`](../../sif/tests/run-uc011-source-backed-r8-native-private.php) |

Els headers declaren els arguments privats obligatoris i SHA externs.
Exigeixen una fixture aïllada amb fonts literals, grups WEB complets, graf
SIF antic, cobertures UC004 preexistents, ledger/comptadors/cadena i rebuts
predecessors conservats. Restaurar un ledger literal en una fixture no és
executar MigrationRunner. El perfil ha d'acreditar propietat del procés,
PID/start ticks, socket, UUID, esquemes LAB i xarxa desactivada abans de PDO.
No executar-los sobre DEV ni canviar noms per superar el guard.

Amb aquella fixture ja qualificada, el preparador canònic resol els claims
i UUID efectius. Exemple reutilitzat per a **un** dels lots fixos:

```sh
php "$C46_CODE/sif/scripts/preview-web-sif-invoice-projection-uc011.php" \
  --prepare-historical-plan \
  --source-cases="$REVIEWED_SOURCE_CASES" \
  --source-cases-sha256="$REVIEWED_SOURCE_CASES_SHA256" \
  --handoff-zip="$REVIEWED_HANDOFF_ZIP" \
  --target-profile="$REVIEWED_TARGET_PROFILE" \
  --target-profile-sha256="$REVIEWED_TARGET_PROFILE_SHA256" \
  --out-private="$NEW_PRIVATE_PLAN"

php "$C46_CODE/sif/scripts/sync-web-invoice-relations.php" \
  --historical-plan="$NEW_PRIVATE_PLAN" \
  --historical-sha256="$REVIEWED_PLAN_SHA256" \
  --journal-dir="$DURABLE_PRIVATE_JOURNAL" --mode=preflight
```

La preparació verifica font/material persistit, claim, llinatge R tipat,
component antic i context complet `ID/FACTURA_RELACIONADA/ANY/MES/CURS/IDPAG/ENTITAT`,
amb NULL diferent de zero. No inferir inscripcions individuals del grup,
ni restringir ANY ignorant PACK o canvis de curs. Els dos bescanvis
comparteixen grup i requereixen el conjunt complet, no un grup per factura.

L'aplicació documental usa el mateix CLI, writer, outbox i lease; la seva
ordre `--mode=apply --max=20` correspon només al perfil i execució revisats.
No habilitar flags per fer una reproducció offline. El journal privat
durable, amb lock/fsync, vincula el pla abans del commit WEB; un commit
ambigu es rellegeix amb el mateix pla. No posar el digest en camps de
codi, lease o idempotència ni perdre el journal entre reintents.

Una inserció nova és documental, amb clau canònica, `FORMA_PAGAMENT=NULL`
i estat `VERIFIED`. Un replay exacte és no-op; metadata divergent o estats
existents `PENDING`/`REVIEW_REQUIRED` continuen en revisió sense promoció o
sobreescriptura. Compleció exigeix `scope_remaining=0` i
`outbox_scope_complete=true`, no només zero processats. Es preserven les
factures, relacions antigues i cobertures/drets; no es creen ORIGIN, accés
individual, moviments, hashes o registres AEAT pel fet d'enllaçar un grup.

## Ordre d'una aplicació real posterior

Aquest ordre reutilitza la [guia consolidada](../05-bases-de-dades/MIGRACIO-PROCEDIMENT-CONSOLIDAT-2026-10-29.md)
i el [traspàs C43](MIGRACIO-TRASPAS-CONTROLAT-C43-2026-11-04.md), actualitzant
el pont que aquell tall deixava pendent. No és autorització per connectar
ara als servidors o executar totes les fases amb una ordre única.

| Ordre | Operació i eina existent | Condició abans de continuar |
| --- | --- | --- |
| 1 | Còpies de seguretat i exports coherents dels quatre servidors; preflight i prepare offline | Fixar versions, esquemes, UUID, credencials per esquema i canvis parcials; originals aprovats i SHA externs. MAX(ID) no detecta totes les modificacions. |
| 2 | Inventari físic i diagnòstics SELECT-only, incloses FK/CHECK/triggers i ledger | Permisos o dades desconeguts continuen UNKNOWN; absència de taula no és zero files. |
| 3 | Estructura WEB/INTRA amb `additive_schema_runner.py`, GESTIO amb `prepare_gestio_estat_engine.py`, IDPAG amb `prepare_idpag_sequence_schema.py` | Plans actuals revisats; DDL additiu qualificat, taules opcionals explícites; IDPAG i `subscriptors` inicialment buits segons contracte. |
| 4 | Pla/prefix SIF amb `prepare_pending_migrations.py`, `plan-structure-migrations.php` i `apply-structure-migration-prefix.php` | Mateix MigrationRunner i ledger. Prefix superior a 14 continua LAB-only; aquest bloqueig impedeix presentar tota la ruta com executable a DEV avui. Cap SQL manual per esquivar-lo. |
| 5 | Còpia directa no fiscal: generadors comercials/INTRA i `nonfiscal_batch_runner.py` | Primer dry-run; UPDATE C37 amb abans/després revisats, després INSERT absents/represa. Verify complet, mateix bundle/journal, PK i IDPAG conservats. Un tercer estat divergent bloqueja. |
| 6 | Derivacions complexes i backfills admesos pel pla executable | Reutilitzar els handoffs/consumidors canònics. No sintetitzar snapshots comercials, consentiments, regals operatius, cobraments o documents sense prova original. |
| 7 | Còpia administrativa GESTIO separada, opt-in del mateix runner | Les 65 absències i els 24 camps originals tenen manifest propi; absents/idèntics únicament. Les divergències protegides no s'actualitzen. No és importació SIF. |
| 8 | Verify global no fiscal, exports postcòpia i controls de referències/FK | Selecció completa; cap límit de lots presentat com a verify global. Recollir les proves de coincidència amb els seus SHA separats. |
| 9 | `export_intra_rbac_snapshot.py` → `prepare_intra_rbac_backfill.py` | Destí poblat fresc, coneguts/parcialitat explícits i READ de navegació amb IDs exactes. Referències 10/11/12/72 en quarantena; SQL candidat amb ROLLBACK. No reemplaça per si sol l'autoritzador legacy. |
| 10 | `finalize_web_data_migration.py` → `reconcile_idpag_highwater.py` | Verify fresc complet, identitat del servidor i escriptors IDPAG aturats. Highwater només monòton, sense reservar IDs ni activar allocator. |
| 11 | Fase 149 `--coexistence-hold-schema` del runner i preparador de coexistència UC011 | 148 predecessors exactes; estructura inactiva sense seed. Pla UNBOUND no és permís; perfil real, materials, expiry i quiescència acreditats abans de l'activació separada. |
| 12 | Importador històric UC011 existent: abast 65 acotat i casos ordinaris/suplements separats, amb replay | No ampliar el permís de 65 ni reclassificar els 39 pendents. Original abans de R, claim/material/llinatge revalidats al destí. No renumerar, cobrar, reemborsar o activar AEAT. |
| 13 | Pont documental històric dels cinc lots amb el mateix preparador/writer/outbox | Regenerar plans amb UUID reals i perfils actuals; quiescència dels workers antics, journal durable i preflight. Cap dret individual deduït del grup. |
| 14 | UC090: traspàs de proves i revisió amb el propietari | No hi ha un artefacte de migració UC090 nou. R documental o retorn acordat no autoritzen import bancari signat, devolució executada, saldo o consentiment. No invocar importadors operatius com a ETL legacy. |
| 15 | Exports finals coherents i postflight complet amb manifest V2/SHA extern | Verificar dades, revisions, exclosos, història, comptadors, cadena, drets, API/consumidors. REVIEW continua explícit; cap `all_data_migrated=true` sense proves. |
| 16 | Qualificació funcional WEB→PAY i hosting abans del cutover | Configuració efectiva, secrets privats, DocumentRoot i URLs del mateix entorn; aprovació d'activació/desplegament separada. |

El pla SIF offline vigent requereix explícitament
`prepare_pending_migrations.py --review-profile current91-c43` per inventariar
els 149 SQL; el default antic `current90` no és equivalent. El planner PHP
offline consumeix `--reviewed-plan` i `--expected-plan-sha256`; exit 1 amb
pla generat és el seu resultat de revisió i exit 2 és bloqueig. Les variants
amb lectura física o execució necessiten la configuració privada i els
guards del destí real; no s'han executat aquí.

El preparador de coexistència dins
`process-historical-invoice-migration.php --prepare-coexistence-plan`
rep el report específic
`invoice_source_archive_candidates/source-archive-candidates-report.json`
amb el seu SHA, no `preparation_report.json`. El procediment i les
confirmacions exactes es mantenen al [contracte de permís acotat](../05-bases-de-dades/MIGRACIO-PERMIS-HISTORIC-ACOTAT-UC011-2026-11-04.md).
No reutilitzar un permís, pla o UUID de LAB per DEV.

## Condicions encara obertes per al lliurament i el traspàs

La reproducció offline exigeix el transport privat complet i els seus SHA,
runtime disponible, contextos exactes i sortides noves. La guia pública no
substitueix el README privat ni les dades que aquests comandaments necessiten.
El postflight C46 i la seva comparació estricta estan acreditats sobre
els exports C43 transportats; això conserva les revisions i no prova un
postflight integral posterior als 335 casos. La CI remota continua sense
execució acreditada, malgrat el job offline local correcte.

Per a les proves natives cal preparar/restaurar les fixtures qualificades
i un perfil d'instància vigent abans d'executar els drivers; no hi ha un
servidor LAB actiu reutilitzable per defecte. Per al traspàs real falten
exports i plans físics frescos, resolució dels guards d'entorn, revisions
materials amb els propietaris i qualificació del hosting. Els 39 casos
en revisió i els 121 exclosos continuen visibles: el paquet preparat no
afirma que totes les dades hagin estat migrades ni que tots els buits
requereixin seed.
