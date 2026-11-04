# C43 — permís històric acotat dins UC011

C43 prepara la coexistència de les **65 factures originals revisades** amb
la numeració SIF, conservant números i comptadors i exigint que l'emissió
estigui efectivament aturada. Reutilitza l'importador UC011 i els seus
guards. Les altres set rectificatives amb cronologia confirmada són un
aclariment separat: **no amplien el permís de 65**.

[Decisió C43 i respostes literals](../../00-control/01-governanca/EXEC-MIGRACIO-PERMIS-HISTORIC-ACOTAT-I-CRONOLOGIA-RECTIFICATIVES-2026-11-04-43.md)
· [Cobertura històrica C41](MIGRACIO-COBERTURA-HISTORICA-I-ASSAIG-COMPLET-2026-11-04.md)
· [Guia operativa existent](MIGRACIO-PROCEDIMENT-CONSOLIDAT-2026-10-29.md).
Preparar un paquet o qualificar-ne el format no activa un hold ni importa
factures. L'aplicació a DEV i la validació del hosting continuen separades.

## Punt de partida acreditat i límits

L'assaig natiu complet del tall C41 s'ha executat sobre còpies aïllades dels
snapshots aportats, amb la font C40 publicada congelada. El ledger SIF passa
de 58 a **148** pel mateix MigrationRunner; els dos replays dels 90 pendents
no afegeixen registres. Els **53 CHECK** del darrer reconciliador pertanyen
al baseline de 58 passos: no són el total de CHECK SIF ni 53 migracions.

| Mesura nativa C41 | Resultat | Abast |
| --- | ---: | --- |
| Taules restaurades / després de l'assaig | 194 / 290 | Quatre esquemes de laboratori; onze taules opcionals del catàleg de 301 fora de l'assaig obligatori |
| Files totals abans / després | 1.846.400 / 1.914.344 | Comptatge físic, inclosos registres tècnics; no és recompte de persones o factures |
| FK / orfes declarats | 226 / 0 | Relacions inspeccionades en aquest laboratori |
| CHECK enforced / triggers | 243 / 24 | Total de les quatre BD; a SIF, 192 CHECK i 16 triggers |
| UPDATE / camps modificats | 976 / 2.790 | C37 no fiscal, amb imatges abans/després i replay |
| INSERT copiables / còpies administratives absents | 3.075 / 65 | Mateixos motors i IDs originals |
| Relacions RBAC / claims històrics / singleton IDPAG | 737 / 63.977 / 1 | Permisos aprovats, backfill tècnic i finalització guardada; no cobraments |
| Seeds executats / activacions fiscals | 0 / 0 | Cap emissió, cobrament, devolució, registre AEAT o hash fiscal nou |

El primer postflight amb els quatre **exports nous postmigració es va
bloquejar**: el lector no reconeixia el context UTC del client oficial
`mysqldump`. C43 incorpora una correcció delimitada del lector, inclosa la
protecció davant comentaris inerts, amb 98 proves offline. No s'alteren els
exports ni es presenta aquell intent com a PASS. L'estat del nou postflight
es recull en una evidència separada, vinculada al seu manifest real.
Tampoc acrediten C43: la migració 149, els seus guards concurrents i el
permís dins del writer tenen qualificacions separades. L'assaig natiu
del hold ja supera **18/18 comprovacions**; el del lot s'acredita amb el seu
rebut propi. No s'ha executat cap permís històric sobre BD reals.

La comparació dels paquets C40/C41 acredita igualtat dels 60 fitxers de
lots INSERT, els 976 registres UPDATE, els 64 inputs plans, els quatre CSV
d'identitat, els cinc CSV d'alumnes i els 148 SQL canònics. Les diferències
de metadades i l'exclusió SL afegida estan enumerades; els comprovants i
paquets qualificats C41 es conserven sense reescriure'ls amb pins C43.

## Abast material del permís

El conjunt permès és **64 A i una R**, d'Associació i 2026, amb font i
material revisats. No és una excepció per a tots els números posteriors al
checkpoint ni per als 495 buits d'identitat inventariats. La partició C41
continua sent 64 candidats ordinaris, 310 casos en revisió i 121 exclusions
SL; preparar el permís no modifica aquella classificació.

Les 121 SL de 2015 es conserven només a GESTIO-DEV. Els dos emissors buits
aclarits a C42 mantenen el camp original i la interpretació revisada
separats; no entren automàticament al permís. Els sis vincles ajornats
continuen pendents, sense manualitat, inscripcions o flags inventats.

La responsable confirma que les inscripcions de les altres **set R** ja
s'havien cobrat abans d'emetre la rectificativa. Es conserva aquest fet
amb procedència i les dates originals. No crea moviments de pagament o
devolució, no prova una devolució bancària executada i no qualifica tota
la sèrie R. Original, imports, relacions, cobertura i rectificacions
prèvies continuen amb els guards UC011. R1/DIFERENCIES manté el supòsit
delimitat aprovat a C41.

El suplement privat qualifica **72 inputs**: 64 A, la R coneguda i les set
R confirmades. Els vuit casos R es mantenen com a suplement revisat de la
partició original; el productor global no es reescriu per presentar-los
com si haguessin estat candidats automàtics. Queden **302 casos materials
en revisió: 285 R i 17 A**. Les 121 exclusions SL són un conjunt separat.
Qualificació d'inputs, admissió pel writer i importació són estats diferents.

## Eines reutilitzades i incorporacions necessàries

| Existent | Incorporació C43 | Justificació i coordinació |
| --- | --- | --- |
| `process-historical-invoice-migration.php` i servei UC011 | Opció acotada de coexistència en el mateix recorregut | El checkpoint ordinari rebutjava els números històrics posteriors; es conserva el rebuig per defecte i tots els altres guards |
| Builder, evidència R i validador d'idempotència canònics | `HistoricalInvoiceCoexistencePermitPreparation` | Reutilitza normalització i hashes de contingut per empaquetar exactament 64+1 inputs; cap writer o parser CSV nou |
| `HistoricalInvoicePrivateInputGuard` | Validació de tots els artefactes i publicació privada exclusiva | SHA extern, paths, mida, permisos, enllaços, canvis tardans i zero sobreescriptures |
| Preflights i transacció històrica | `HistoricalInvoiceCoexistencePermit` | Vincula servidor/esquema, lot, emissor, sèrie/exercici, checkpoint i contingut exacte; no substitueix col·lisions, cobertura o lineage |
| MigrationRunner, guards i ledger | DDL additiu 149 i guard estructural del hold | Primer es conserva el prefix C41 de 148; després s'afegeix 149 pel registre natural, sense editar SQL anteriors ni ledger |
| Assignació canònica de numeració | Hold tècnic persistent i dos triggers | Bloqueig mecànic de `fiscal_sequence` mentre ACTIVE; no és un flag d'entorn o curs |
| Contractes propietaris #870 | Promoció selectiva de la ref `06d895f0` i manifest de procedència | Conservar les classes comunes endurides de main, revisar dependències i proves; no adoptar tota la branca ni escriure-hi unilateralment |
| Plans SIF de 90 pendents qualificats | Perfil nou de 91 pendents, amb 149 | Les fonts i proves C43 són un tall diferent; la qualificació C41 no s'atribueix al pas nou |
| Planificador i auditor del pont WEB/SIF històric | Contracte pendent separat del permís de numeració | Els candidats de pont no autoritzen escriptura; el worker actual admet documents corrents i rebutja explícitament HISTORICAL/NO_VERIFACTU/MIGRACIO |

La migració nova és
[`2026_11_04_000001_add_historical_invoice_coexistence_hold.sql`](../../sif/database/migrations/2026_11_04_000001_add_historical_invoice_coexistence_hold.sql).
El DDL crea la taula i els guards, **sense seed ni fila ACTIVE per defecte**.
La preparació del codi no acredita que s'hagi aplicat aquesta migració.

### Ruta delimitada de la migració149

El CLI existent
[`apply-structure-migration-prefix.php`](../../sif/scripts/apply-structure-migration-prefix.php)
afegeix `--coexistence-hold-schema` amb `--plan` o `--execute`, **sense
`--limit`**. Requereix una còpia privada exacta del pla
[`pending_current91_c43.json`](../../scripts/migration/structure-2026-10-29/sif_dev/pending_current91_c43.json),
`--reviewed-plan`, `--expected-plan-sha256`, `--expected-schema` i
`--expected-server-uuid`. El mode ordinari fins a 90 continua sent la via
del prefix anterior de 148; no s'utilitza `--limit=149` per eludir-lo.

L'execució del pas nou exigeix, a més, el report revisat de planificació
amb `--reviewed-prefix` i `--expected-prefix-sha256`, la confirmació
`--confirm=APPLY_REVIEWED_CANONICAL_HISTORICAL_COEXISTENCE_HOLD_SCHEMA`
i `--writers-quiesced`. El mateix runner verifica el prefix, l'estructura
i el postflight abans del registre natural. Cap seed, fila ACTIVE o
activació de permís s'executa amb aquest DDL.

La convenció existent del CLI retorna 1 per a la planificació de només
lectura, 0 per a execució correcta i 2 per a rebuig. Un pla vàlid no
acredita una aplicació. La
[qualificació nativa 148→149](../05-proves-i-evidencies/migracions-4bd-2026-10-29/continuation43-native-hold-verification.json)
ha executat 18 comprovacions amb MySQL8.0.40 real: interrupció després de
cadascun dels CREATE parcials, represa, registre natural149, replay,
drenatge concurrent, bloqueig d'assignacions i de canvis de comptador,
fence de lectura bloquejant i rebuig de drift físic registrat. Els
comptadors i la cadena es conserven. La còpia dedicada a la prova negativa
acaba deliberadament en REVIEW amb el hold ACTIVE; no és la còpia del lot65.
El replay ordinari usa una carpeta de seeds buida explícita: prova el skip
del149, sense executar seeds ni acreditar-ne la preparació canònica.

## Paquet privat de 65 fonts: preparar no és admetre

El mateix CLI incorpora `--prepare-coexistence-plan` abans de carregar
configuració o obrir PDO. Rep el report ordinari i el manifest de la R
coneguda, cadascun amb SHA extern, i una sortida privada nova. Verifica els
artefactes vinculats, els 64 wrappers i inputs, els 24 camps originals de
la R, la política fiscal C41 exacta i l'evidència preparada existent.

El productor conserva els bytes dels 65 inputs i les seves fonts, comprova
IDs, números, àlies, emissor i receptor, i normalitza amb el builder actual.
El `source-package.json` privat és immutable i el seu SHA esdevé
`source_sha256` del permís. Els hashes són d'integritat/idempotència
documental; no són hashes fiscals AEAT.

Sense perfil físic, la sortida és **PREPARED_UNBOUND_NOT_ADMITTED**:
`permit-template.json` conté target, checkpoints i expiry sense vincular i
no és acceptat com a permís. Amb un perfil físic externament pinat i expiry
UTC futura, es pot preparar `permit.json`; **PREPARED_BOUND_NOT_ADMITTED**
només qualifica el format. Encara calen hold real i preflights.

La prova nativa del productor ha executat **33 casos sintètics correctes**,
inclosa una mutació real de font durant la publicació, paths/enllaços,
rebind divergents, política R, dades originals i repetició byte a byte.
Una preparació real dels inputs aportats ha verificat 65 fonts, 64+1 bytes
fidels i 80 fitxers privats, en estat UNBOUND: **zero connexions, activacions
de hold o importacions**. Això no és una prova del writer ni del hosting.

## Límit del traspàs documental a WEB

Els 65 inputs del permís contenen cadascun una relació
`HISTORIC_WEB_FACTURES/HISTORIC_LINK`. Aquesta identitat d'origen no equival
a `INSCRIPCIO/ORIGIN`. La importació SIF no escriu WEB ni completa aquestes
relacions; el pont documental històric requereix un handoff propi amb
evidència original d'inscripcions i d'àmbit del grup.

El planificador existent
[`WebInvoiceRelationProjectionPlan`](../../sif/src/Service/WebInvoiceRelationProjectionPlan.php)
manté `requires_historical_approval` i `ready_to_write=false`. El
[`writer actual`](../../sif/src/Service/WebInvoiceRelationWriter.php)
rebutja explícitament HISTORICAL/NO_VERIFACTU/MIGRACIO. No s'ha d'activar el
worker corrent per intentar omplir aquests vincles. Per a les R cal seguir
la rectificativa fins a l'original; no inventar línies d'inscripció a la R.

El postflight existent compara parelles de grup/UUID que SIF ja declara;
no deriva totes les expectatives des dels originals ni comprova tot el
contingut de cada pont. Per tant, zero orfes o parelles coincidents no
acrediten el tancament d'aquesta fase. Les vinculacions desconegudes,
divergents o sense àmbit acreditat queden en revisió. Els cinc CSV de
reconstrucció econòmica de l'alumne són un contracte diferent de lectura;
no són un aplicador del pont WEB ni generen moviments econòmics.

## ERD del DDL149 proposat

Aquest model reflecteix els camps del SQL canònic nou; no és una fotografia
de les BD DEV ni una prova que la taula s'hagi creat. `SINGLETON_ID` és
unsigned i el CHECK el limita a 1; `STATE` admet ACTIVE o RELEASED i
`ACTIVATED_AT` conserva precisió de sis decimals. No hi ha FK afegides.
Els triggers consulten aquesta fila abans d'escriure `fiscal_sequence`;
és control global, no una relació física entre factures i permisos.

```mermaid
erDiagram
    historical_invoice_coexistence_hold {
        TINYINT SINGLETON_ID PK
        ENUM STATE
        CHAR SERVER_UUID
        VARCHAR TARGET_SCHEMA
        CHAR PERMIT_SHA256
        VARCHAR DECISION_ID
        CHAR POLICY_SHA256
        CHAR SOURCE_SHA256
        DATETIME ACTIVATED_AT
    }
```

## Controls dins del CLI canònic

Tots els modes pertanyen a
[`process-historical-invoice-migration.php`](../../sif/scripts/process-historical-invoice-migration.php).
Les rutes absolutes privades i SHA són paràmetres revisats; no es versionen
valors d'entorn, secrets, permisos reals o fitxers de clients.

| Mode / opcions | Funció | Condició o límit |
| --- | --- | --- |
| `--prepare-coexistence-plan` | Preparar les 65 fonts i la plantilla o permís | `--ordinary-report-file`, `--ordinary-report-sha256`, `--rectification-manifest-file`, `--rectification-manifest-sha256` i `--output-dir`; sense connexió |
| `--target-profile-file`, `--target-profile-sha256` i `--expires-at` | Vincular el paquet a un perfil ja inspeccionat | Opcions conjuntes; expiry UTC estrictament futura; no activen hold |
| `--inspect-coexistence-target` | Recollir el perfil físic actual | Sortida privada nova amb `--output-file`; UUID, esquema i snapshots de seqüència/cadena |
| `--plan-coexistence-hold` | Preparar el pla tècnic d'activació | `--coexistence-permit-file`, `--coexistence-permit-sha256`, perfil actual coincident i sortida privada |
| `--activate-coexistence-hold` | Activar explícitament el bloqueig tècnic | Permís, `--hold-plan-file`, `--hold-plan-sha256`, `--confirm=ACTIVATE_REVIEWED_HISTORICAL_COEXISTENCE_HOLD`, `--operator-writers-quiesced` i `--output-file` |
| Importació històrica existent amb `--coexistence-permit-file` i `--coexistence-permit-sha256` | Sol·licitar l'excepció dels 65 números revisats | Manté la confirmació d'importació i els preflights del recorregut UC011 |

La inspecció i els controls connectats mantenen els guards d'entorn i
destí del CLI. Aquestes instruccions preparen una actuació posterior;
no autoritzen executar-les ara a les BD reals.
Les proves amb noms físics `migration_lab_*` utilitzen les mateixes APIs
canòniques del control; no desactiven el guard del CLI ni canvien els noms
per fer-los passar per `sif_dev`.

## Hold efectiu, seqüències intactes i tall definitiu

Sense fila ACTIVE acreditada, el permís continua **denegat per defecte**.
L'activació tècnica explícita drena assignacions amb `LOCK TABLES`,
contrasta servidor, permís, fonts i checkpoints, i registra només el hold.
No avança cap cel·la de `fiscal_sequence` o `fiscal_chain_state`.

Els triggers impedeixen INSERT/UPDATE de numeració mentre el hold sigui
ACTIVE; el servei valida la fila amb lectura actual bloquejant. El permís
es vincula al seu contingut exacte. El bloqueig és global a l'esquema;
l'excepció d'importació continua limitada al lot, emissor i sèries revisats.

**L'expiry limita l'admissió d'importacions; mai allibera automàticament
el hold.** La represa d'emissió pertany al tall definitiu i al seu
procediment independent. No hi ha un desplegament o desbloqueig implícit.

`--operator-writers-quiesced` és una declaració de l'operador. La prova
mecànica d'assignació OFF és separada de la quiescència de workers, xarxa
i AEAT: els rebuts no certifiquen aquesta última per inferència. `SIF_ENV`,
flags de cursos o un laboratori desconnectat no acrediten el bloqueig
efectiu del hosting. Cal conservar l'evidència operativa corresponent.

Hi ha recorreguts fiscals sobre factures ja numerades que no assignen cap
número nou: per exemple,
[`FiscalRecordRepository::create()`](../../sif/src/Repository/FiscalRecordRepository.php)
pot crear un registre, el hash i la cua sense escriure `fiscal_sequence`.
Abans d'una aplicació posterior s'han d'inventariar i aturar també aquests
writers, els workers i les comunicacions AEAT, amb comprovants de l'entorn.
Una prova correcta dels dos triggers no acredita aquesta aturada global.
El punt d'entrada existent
[`run-aeat-worker.php`](../../sif/scripts/run-aeat-worker.php) executa
[`SerialWorker`](../../sif/src/Aeat/SerialWorker.php), que arriba al
transport mitjançant
[`FiscalQueueProcessor`](../../sif/src/Service/FiscalQueueProcessor.php).
La revisió ha de comprovar els controls operatius existents d'aquests
recorreguts; aquesta preparació no els dona per activats.

El guard estructural exigeix `CURRENT_USER()` igual al `DEFINER` dels
triggers i visibilitat directa de les seves metadades. El DDL i l'importador
de manteniment han d'emprar una identitat compatible; un compte diferent
és rebutjat encara que tingui permisos DML. El preflight del hosting ha de
comprovar aquest contracte i la separació respecte del compte runtime.
No es preparen GRANT automàtics. Un assaig local amb un sol administrador
no prova els permisos efectius ni els comptes del hosting.

## Ordre de preparació i verificació

1. Conservar el checkpoint C41 qualificat i tots els seus artefactes;
   congelar a part codi, governança, manifest de promoció i pins C43.
2. Preparar les 65 fonts amb el mateix CLI, revisar els SHA externs i
   mantenir visibles els casos fora del lot i les exclusions aprovades.
3. Qualificar DDL149 i el guard amb el MigrationRunner sobre un laboratori;
   comprovar prefix, estat inicial inactiu, represa i registre natural.
4. Inspeccionar el perfil físic real del laboratori i preparar el permís
   vinculat, sense alterar comptadors o cadena.
5. Provar activació, competència amb assignacions i importació, refusos
   per fonts/target/checkpoint divergents, permisos caducats i persistència
   del hold; conservar separades les proves operatives de quiescència.
6. Assajar el mateix writer UC011 amb el lot revisat, idempotència i replay,
   comprovant seqüència/cadena exactes i absència d'efectes fiscals nous.
7. Completar el postflight fresc C41 i, després, els exports/postflight C43
   pertinents. No reutilitzar exports antics com si fossin postaplicació.
8. Documentar resultats mesurats, pendents i instruccions per a una futura
   aplicació controlada. Revisió, hosting, activació i merge continuen separats.

**Acreditat C43 al laboratori:** migració149 nativa i bloqueig concurrent
del hold. La importació/replay dels 65, les set R per la via ordinària i
el postflight tenen rebuts d'execució independents: cal consultar-ne
l'estat mesurat, la font i els límits, sense deduir-los del productor pur
o del resultat del hold. Cap d'aquests rebuts completa per si sol el
traspàs documental WEB descrit més amunt.
Les dades personals, permisos, manifests vinculats al servidor i rebuts
individuals es mantenen privats; només codi, contractes i agregats van a Git.
