# Migració — equivalència temporal en la conciliació (C29)

Continuació de #1410 a la [PR #1441](https://github.com/orgmeriemprismacat-del/verifactu/pull/1441),
sobre `facec52d`, sota
[EXEC29](../../00-control/01-governanca/EXEC-MIGRACIO-EQUIVALENCIA-TEMPORAL-CONCILIACIO-2026-10-30-29.md).
La conciliació offline reutilitza ara el comparador temporal pur del runner
no fiscal. Els 148 SQL, MigrationRunner, ledger i plans 88/89/90 es conserven.
Les diferències reals i els gates propietaris continuen en revisió.

| Existent | Construït aquí | Justificació | Acció necessària |
| --- | --- | --- | --- |
| Comparador temporal del runner no fiscal | Reutilització pura als generadors comercials i INTRA | DATETIME amb `.000000` i sense fracció es classificava diferent offline | Preparar C29 en una carpeta privada nova; conservar C28 i els intents parcials |
| Lector CREATE i validació DDL/INSERT | Tipus base conservats i precisió temporal acreditada en la mateixa passada | Una data escrita com a VARCHAR o sense metadades no prova equivalència temporal | Exigir el mateix tipus temporal als dos extrems i validar ambdues precisions |
| Reconciliador de totes les projeccions copiables | Mateix criteri a les files preexistents, també fora dels lots | Una còpia sense files noves també pot produir falsos conflictes | Executar el postflight existent amb un export actual del destí en el pas posterior autoritzat |
| Dossier privat de divergències | Observacions temporals separades dels camps realment divergents | Una fila amb un canvi real podia conservar també una falsa diferència de representació | Revisar només els camps divergents, sense aprovar valors o alterar originals |
| Handoff UC011 i contractes històrics | Preparació i bindings requalificats; cap writer nou | Un canvi del productor compartit modifica el seu report de procedència | Conservar el perfil 126b/32 pins i revisar separadament els futurs consumidors propietaris |

## Criteri exacte de comparació

El comparador reutilitza decode_sql i contextual_date_match existents, sense
connexió a cap BD. Accepta només DATE, DATETIME o TIMESTAMP amb el mateix
tipus acreditat als dos extrems. Per a DATETIME/TIMESTAMP, valida que el
valor sigui representable segons totes dues precisions declarades.
DATETIME/TIMESTAMP sense parèntesi acrediten precisió zero
segons MySQL; metadades absents, invàlides o no qualificades no autoritzen
equivalència temporal entre literals diferents.

Aquesta equivalència addicional preserva microsegons, no infereix ni canvia
zones horàries i exigeix tipus temporals idèntics. La igualtat literal exacta
continua seguint el camí anterior; no certifica per si mateixa l’esquema. VARCHAR conserva la comparació literal. NULL, buit i
zero continuen sent diferents. L'equivalència de representació de dates
zero no les corregeix ni les aprova; la política de dates és independent.
INTRA aplica el comparador després de la projecció inert existent de
PASSWORD/VALOR i conserva la seva política enter/text. Les equivalències
temporals no augmenten el comptador comercial enter→text.

El dossier conserva una fila quan hi ha una divergència real i registra
per separat les representacions temporals equivalents d'aquella fila.
No genera SQL corrector ni converteix la revisió en acceptació manual.

## Preparació reproduïble

Les dues comandes són offline i conserven la interfície del preparador.
La política per defecte de dates continua sent review. L'assaig dels
originals usa preserve-legacy explícit per preservar els literals.

```sh
python3 scripts/migration/4bd-2026-10-29/prepare_four_db_migration.py \
  --source-dir /privat/originals \
  --out-private /privat/preflight-c29-sense-sortides \
  --mode preflight \
  --zero-date-policy preserve-legacy \
  --uc011-owner-checkout /privat/checkout-propietari-revisat \
  --uc011-owner-ref 126b54e3f1051af3ef550e44be46d2d2eb60da3c

python3 scripts/migration/4bd-2026-10-29/prepare_four_db_migration.py \
  --source-dir /privat/originals \
  --out-private /privat/preparacio-c29-nova \
  --mode prepare \
  --zero-date-policy preserve-legacy \
  --uc011-owner-checkout /privat/checkout-propietari-revisat \
  --uc011-owner-ref 126b54e3f1051af3ef550e44be46d2d2eb60da3c
```

El preflight R2 ha acabat amb exit 0 en 44,609 s i estat
SOURCE_PREFLIGHT_REVIEW: sis snapshots, 289 taules físiques, dos codis de
revisió i cap sortida generada. La preparació INTRA R2 ha acabat amb exit 0
en 1,651 s: 1.896 files, 25 lots i 10 destinacions, amb 35 fitxers i 14
directoris vinculats i recalculats independentment. Els 56 pins de runtime
i 42 contractes són estables als dos assajos.

La CLI integral R2 ha acabat amb exit 0 en 507,210 s. Classifica 95 taules i
903 camps i prepara 3.075 files candidates, 60 lots i 37 destinacions. El
verificador posterior ha recalculat els 782 fitxers i 56 directoris vinculats,
i el finalitzador WEB existent accepta el binding del report i dels 60 lots.
Els payloads i el manifest de lots són idèntics als talls C12 i C19–C28.

Als originals d’aquest assaig la incidència de falses divergències temporals
és zero: es conserven 976 files divergents i 2.790 camps diferents. El defecte
queda reproduït amb casos sintètics; aquesta correcció no resol aquelles
revisions de dades. També continuen tres revisions estructurals: model WEB
subscriptors, staging GESTIO legacy_facts_rels_snapshot i cobertura històrica
SIF historical_invoice_legacy_coverage.

El handoff UC011 conserva vuit artefactes de dades amb bytes idèntics a C25;
el novè, handoff-report.json, només canvia l’empremta de procedència del
generador comercial. Els quatre CSV d’identitat anteriors són idèntics a
C28. El parser propietari no s’ha reexecutat: la prova C25 es conserva només
amb l’abast dels seus inputs. El perfil seleccionat i el contracte font no
canvien. No s’han reescrit els paquets anteriors.

Els rebuts C28 es conserven amb els seus inputs. Les sis suites PHP C28,
amb 541 comprovacions sobre 16 fonts intactes, són evidència retinguda;
no s'han reexecutat ni es presenten com una execució C29. Els assaigs
MySQL històrics també mantenen el seu abast.

## Treball pendent dels propietaris

El [procediment consolidat](MIGRACIO-PROCEDIMENT-CONSOLIDAT-2026-10-29.md)
conserva l'ordre d'aplicació posterior: exports actuals consistents,
estructura i ledger revisats, dry-run, lots qualificats, postflight complet,
IDPAG i permisos. El paquet offline no acredita l'estat actual del destí.

- Dades WEB/GESTIO/INTRA: resoldre l'autoritat de les PK i camps realment
  divergents; mantenir la configuració i els secrets en revisió. Comparar
  totes les projeccions copiables i referències amb exports actuals.
- INTRA/permisos: obtenir el destí postcòpia, reutilitzar l'únic builder
  RBAC i revisar semàntica, grants i autoritzadors. Els candidats no són
  permisos aprovats; aquest treball no executa el builder de grants.
- UC011/#870: conciliar claims, factures administratives absents/divergents,
  lineage, evidències materials/fiscals i custòdia. El perfil seleccionat
  continua en 126b54e3 amb 32 pins i el contracte font en a44e77e6 amb nou
  fitxers. El nou HEAD propietari es revisa com a dependència i no s'adopta.
- PACK/GRUP/USOC, tarifes i responsables: completar els models i l'evidència
  històrica amb els seus propietaris. Les observacions C28 es conserven;
  cap writer històric nou queda justificat només per omplir taules runtime.
- Regals UC017/UC018 i consentiments UC125: revisar els efectes dels serveis
  propietaris i completar el model/adaptador WEB de subscriptors. No inferir
  drets, cobraments o consentiments de les còpies legacy.
- SIF/consumidors: qualificar els efectes i les represes pendents al mateix
  runner, i els ponts, resums i connector administratiu amb dades conciliades.
  Activació, hosting i verificació funcional són passos posteriors.

La revisió acotada del propietari a `afcda232` troba vuit de les nou fonts
del contracte a44 iguals i un canvi de privacitat a
HistoricalStudentPrivateBatchPairPublisher. El descriptor conserva a44 i la
importació desactivada; no s'atribueixen aquelles nou fonts al nou runtime.
HistoricalStudentPrivateAtomicPublisher queda fora d'aquells nou pins i
requereix una clausura pròpia per al futur consumidor propietari.

La revisió acotada de main a `92f6d756` conserva les fonts seleccionades
WEB/GESTIO/SIF. El DDL newsletter nou és candidat proposat, pendent de
qualificació; el model/adaptador WEB de subscriptors continua pendent.
Aquestes observacions són de lectura sobre aquelles refs, no adopció o
prova de futurs HEAD.

La migració global no es declara completa o aplicada. Cap SQL o connexió a
DEV/producció, canvi manual de ledger, grant/seed, importació fiscal,
factura modificada/reemesa, cobrament, hash fiscal/AEAT, HMAC, activació,
desplegament o merge. gestio.intranet continua exclosa. Dumps, dossiers,
IDs i empremtes de dades continuen fora de Git.

[Proves i resultats C29](../05-proves-i-evidencies/MIGRACIO-CONCILIACIO-EQUIVALENCIA-TEMPORAL-PROVES-2026-10-30.md).
Els Mermaid ERD existents es conserven: aquesta correcció no canvia el model.
