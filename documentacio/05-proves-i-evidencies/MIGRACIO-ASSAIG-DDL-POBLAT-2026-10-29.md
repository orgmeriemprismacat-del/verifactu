# Assaig DDL amb les dades afectades carregades abans

Continuació de #1410 segons l'[acord13](../../00-control/01-governanca/EXEC-MIGRACIO-DDL-POBLAT-I-HISTORIC-ADMIN-2026-10-29-13.md).
DOCUMENTAT / IMPLEMENTAT / PROVAT localment; sense execució a DEV/producció,
activació, desplegament o merge.

## Abast i procedència

L'assaig anterior de23 taules carregava les files després del bootstrap DDL.
Aquest opt-in nou carrega **119.200 files abans del primer DDL canònic** i
compara totes les columnes originals, PK, comentaris i comptadors de fixture.
No és un nou ETL ni una via d'aplicació: reutilitza els parsers, contractes,
planners i scripts canònics ja existents.

| Taula del dump de destí, sempre remapada a un nou `migration_lab_*` | Files reals carregades abans |
| --- | ---: |
| WEB.inscripcions |118.621 |
| WEB.descomptes |175 |
| WEB.descomptes_grup |32 |
| WEB.idpag_sequence |1 |
| WEB.web_sif_integration_outbox |0 |
| GESTIO.estat |371 |
| INTRA.intra_apartat_permission |0 |
| INTRA.intra_role_permission |0 |
| INTRA.intra_sif_action_journal |0 |
| INTRA.notificacions |0 |
| **Total** |**119.200** |

Les118.621 inscripcions són les del destí pinat, incloses les409 divergents
respecte de l'original legacy segons el report de preparació. No es copien
les versions legacy per corregir-les ni se'n decideix l'autoritat. La prova
preserva totes les files del destí; no resol cap divergència.

El dump pinat WEB conté una fila `idpag_sequence`; aquest assaig comprova que
el seu valor original roman intacte en afegir el CHECK. No acredita que la
taula existeixi actualment al hosting, on s'havia informat un altre estat.
La branca de creació buida quan falta continua exercida per les proves
específiques del prerequisit IDPAG, no per aquesta fixture.

Només es consumeixen tres dumps de destí amb SHA verificats i el paquet privat
`continuation12-prepared-r1`. Es pina el manifest contra el report i es
revaliden114 inputs de fonts/helpers/contractes/SQL abans i després. Aquest
inventari no inclou totes les dependències Python, PyMySQL o la imatge Docker.

## Eines reutilitzades i fases

| Existent | Canvi acotat aquí | Límit |
| --- | --- | --- |
| Bootstrap de fixture compartit | `restore_lab_schema()` i `apply_lab_prerequisites()` separen les fases; el wrapper anterior es conserva | Només helpers de test, no nou runner operatiu |
| `dump_schema.extract()` i parsers de files | CREATE/ALTER inicial i restauració parametritzada en blocs de500 | No s'executa el dump en bloc ni se'n restauren triggers |
| `ordered_readback()` tipat | Projecció opcional de totes les columnes originals, mantenint SELECT* per defecte | Els camps nous no oculten canvis en els antics; no equivalència literal dels bytes SQL |
| Citació `batch.safe_identifier()` | Reutilitzada per a columnes legacy amb espais | Cap parser o relaxació nova de noms arbitraris |
| Contractes WEB/INTRA i guards `estat`/IDPAG | Aplicació després de carregar totes les files, postflight i replay | Sense UC130 opcional, highwater, assignadors, seeds o ledger |

1. Verificar fonts pinades, paquet i laboratori sense xarxa; crear tres noms
   físics nous i comprovar esquema/UUID explícits.
2. Reconstruir només els CREATE/ALTER inicials del dump. Carregar totes les
   files afectades amb una sessió de fixture legacy acotada i tancar-la.
3. Obrir una connexió DDL nova amb el mode canònic de MySQL8.0.40 i UTC.
   Capturar totes les columnes originals i el readback tipat ordenat per PK.
4. Aplicar34 operacions WEB,5 INTRA core, motor `estat` i CHECK IDPAG amb les
   eines existents. No executar cap lot de còpia de dades.
5. Comprovar contractes físics, els valors de totes les columnes originals,
   PK, comentaris i AUTO_INCREMENT de la fixture; mantenir intacte LAST_IDPAG.
6. Comprovar que els camps històrics nous continuen NULL, que les21 taules
   WEB noves són buides i que el replay no aplica cap DDL.
7. Revalidar tots els inputs; conservar evidència privada i esquemes sense
   DROP/TRUNCATE.

Per comparar les columnes originals s'utilitza el mateix ordre explícit abans
i després, encara que els ADD COLUMN insereixin camps al mig. La metadata
original només admet els canvis previstos: ampliació de DNI fins a
`max(amplada_anterior,30)` i motor d'estat a InnoDB. Les columnes/índexs/FK/CHECK
originals no es poden perdre o alterar per l'aparició d'objectes nous.

El readback distingeix tipus, precisió, espais, binari i microsegons segons
MySQL. No prova identitat literal dels bytes del dump. `dump_schema.extract`
omet expressament els counters AUTO_INCREMENT del dump: es preserven els
counters efectius de la fixture carregada, no s'afirma haver restaurat un
counter original superior al màxim ID. LAST_IDPAG sí prové de la fila pinada i
es compara íntegrament abans/després, sense reservar o generar cap ID.

## Modes SQL i resultats executats

MySQL8.0.40, només nous esquemes del contenidor `--network=none`:

| Prova | Resultat |
| --- | --- |
| Metadata original projectada, sense BD |2/2 correctes |
| Readback compartit, inclosa regressió de columnes legacy amb espais |4/4 correctes |
| Assaig poblat final r3 |1/1 MySQL +2 purs correctes;92,697s |
| Wrapper anterior, mostra81 i còpia incremental |1/1 correcte;81 files preservades i2.831 verificades;52,614s |

La sessió DDL comença i acaba als tres dominis exactament amb:

```text
ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,
ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION
```

No s'ha abaixat el mode per obtenir PASS. El guard `estat` rep explícitament
la política existent `preserve-legacy`; les371 files d'aquest dump tenen zero
dates zero i aquella branca no canvia el mode en aquest assaig. Les proves
sintètiques de dates zero del guard continuen tenint un abast separat.

El primer intent r1 va fallar al loader abans de cap DDL canònic perquè tres
columnes legacy (`OBS CERT`, `DATA PAG`, `INSC CURS`) tenen espais. S'ha
reutilitzat la citació existent del runner i afegit una regressió específica;
el log fallit no es reetiqueta com PASS. El r2 va passar i el r3 final afegeix
la comprovació explícita de camps nous NULL amb els mateixos modes canònics.

## Evidència final i reproducció

Agregat privat, sense fingerprints de negoci: SHA256 **bdfe43d6d4ef0bef574f356fc3670b5ff5c45b48f5a9c6948248f5d666b07f7e**.

| Font/evidència | SHA256 |
| --- | --- |
| Test nou | `d65ddebe2370a79b23474c415adaf88ab3d4d2675bde11899138eb8f13ec8376` |
| Helper compartit | `d54e6d5de21f4e9f0fc7b8b408d3f25ccc483a28502bbb887a4368fb697d458c` |
| Log r3 final | `29c7a1cef2fafeb89a67a05cefdb36bfd42a042fd4f2242bfa763e458496f168` |
| Evidència nativa privada | `5ad284520d90a12958d5fd0a6a4e3f0e27767af116a88278d7669cf83396faa9` |
| Log dels sis casos purs | `75fc08db4977b4b8385d21ce9151d59c7b914ffbf9d5c98bf260a4b3bcec0aae` |
| Log de regressió mostra81 | `f515dc683e5f4805dd82a8c5c41e222abb81c54a87ec1319ecc4b69ba3bd2126` |

```sh
export PRISMA_TEST_FOUR_DB_BUNDLE=/privat/preparat/batches
export PRISMA_TEST_FOUR_DB_SOURCES=/privat/fonts
export PRISMA_MIGRATION_DB_SOCKET=/privat/lab/mysql.sock
export PRISMA_MYSQL_LAB_CONTAINER=NOM_DEL_LAB_SENSE_XARXA
export PRISMA_TEST_FOUR_DB_EXPECTED_SERVER_UUID=UUID_REVISAT_DEL_LAB
export PRISMA_TEST_POPULATED_DDL=YES
export PRISMA_TEST_POPULATED_DDL_EVIDENCE=/privat/assaig-ddl-nou.json
PYTHONDONTWRITEBYTECODE=1 python3 -m unittest discover \
  -s scripts/migration/4bd-2026-10-29 -p test_populated_ddl_mysql.py -v
```

La sortida ha de ser nova i fora del checkout/DocumentRoot. L'evidència nativa
conté fingerprints privats de preservació i no es publica a Git. Només es
publiquen codi, recomptes, SHA de fonts/logs i l'agregat acotat.

No és una restauració de totes les BD, no exerceix triggers originals del
dump o concurrència del hosting i no carrega SIF, factures, cobraments
d'alumnes o cues amb files. Les quatre taules INTRA i l'outbox són buides al
snapshot. No activa permisos o workers; no acredita conciliació material,
cutover, frescor dels dumps o l'estat actual de les BD reals.
