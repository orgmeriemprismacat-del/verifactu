# Assaig incremental amb totes les files existents de 23 taules copiables

Continuació de #1410 segons l'[acord12](../../00-control/01-governanca/EXEC-MIGRACIO-PREFLIGHT-CANONIC-I-DESTI-COMPLET-2026-10-29-12.md).
**Abast:** totes les files del destí inicial de les23 taules de lots sense
conflictes. No és una restauració de les quatre BD completes, una aplicació
de les taules divergents o una conciliació material de factures.

La prova anterior conserva la seva mostra de81 files i les seves assertions.
El bootstrap tècnic s'ha extret a un helper de test compartit; els parsers,
planners DDL i executor de lots canònics es reutilitzen.

| Existent | Construït aquí | Motiu i límit |
| --- | --- | --- |
| `test_private_four_db_mysql.py`, mostra de fins a3 files per taula | Nou opt-in `test_full_existing_copy_mysql.py` | Les81 files de mostra no demostraven preservació de totes les dades existents. El nou assaig cobreix301.797 files reals de23 taules sense conflictes. |
| `dump_schema.extract`, planners WEB/INTRA, prerequisits IDPAG i motor GESTIO | `test_private_four_db_support.bootstrap_lab_schema` | Un únic bootstrap de fixture compartit amb la prova anterior; cap runner operatiu o ETL alternatiu. |
| `generate_private_commercial_delta.dump_rows` i `batch.decode_sql` | Restauració parametritzada en blocs de500 files | El parser existent conserva els escalaris admesos; no s'executa el dump en bloc ni s'importen factures/cues. |
| `nonfiscal_batch_runner.process` | Dry-run,3 lots, represa, replay i verify amb manifest intacte | Només23 taules sense conflictes; una selecció divergent es rebutja abans d'escriure i sense alterar el journal. |
| Identitats i PK físiques existents | Readback tipat de totes les files preexistents, ordenat per PK a MySQL | Preservació abans/després; no prova equivalència literal dels bytes SQL o l'autoritat històrica dels valors. |

## Fonts i volum exercit

La preparació vigent d'entrada és el paquet privat `continuation11-prepared-r2`.
Es comproven els pins versionats dels tres dumps de destí consumits i el SHA
del manifest contra el report de preparació. La prova pina113 fitxers abans i
després: dumps, manifest/payloads, report, helpers de projecte, contractes i
fonts SQL consumides. No atribueix aquesta inventory a Python, PyMySQL o la
imatge Docker, que no hi estan pinats.

| Domini lògic, sempre remapat a un esquema nou `migration_lab_*` | Files existents restaurades |
| --- | ---: |
| WEB,10 taules seleccionades |154.196 |
| GESTIO,3 taules administratives seleccionades |147.601 |
| INTRA,10 taules seleccionades, buides al dump inicial |0 |
| Total real |301.797 |

Entre les taules seleccionades, `gestio_dev.calendaris` té145.523 files i
`web_dev.promocions`146.985. No se'n seleccionen només les primeres files.
Es carreguen les23 taules completes dins l'abast, amb els identificadors
originals. INTRA conserva la projecció inert de PASSWORD/VALOR si el destí
contingués files; al snapshot aportat aquestes deu taules són buides.

S'afegeix una única fila sintètica explícita a `contingut`, amb una PK absent
del destí i dels lots. Aquesta sentinella no és una fila històrica. Permet
comprovar el cas «només destí», perquè els reports inicials de les taules
seleccionades no n'observen cap de real.

## Procediment i comprovacions

1. Validar inputs privats, pins, manifest i selecció sense conflictes; copiar
   només manifest/payloads a un directori nou. El journal original no es copia.
2. Comprovar `--network=none` del contenidor i l'UUID de servidor explícit.
   Crear tres esquemes nous amb prefix `migration_lab_*`; cap connexió als
   noms lògics WEB/GESTIO/INTRA. Qualificar nom físic i UUID a cada connexió.
3. Reconstruir CREATE/ALTER amb les eines existents i plans canònics, sense
   ledger o seeds. Aplicar només els prerequisits estructurals del laboratori.
4. Restaurar totes les301.797 files seleccionades; afegir la sentinella.
   Capturar readback tipat i ordenat de les301.798 files preexistents.
5. Dry-run dels lots seleccionats:2.831 absents i0 divergents. Aplicar3 lots,
   reprendre la resta i repetir l'aplicació: el replay insereix0 files.
6. Verificar les2.831 files noves i la visita de tots els lots seleccionats.
   Rebutjar una taula amb conflictes sense contracte d'autoritat. El manifest
   i el journal anterior a aquell intent han de romandre idèntics.
7. Tornar a llegir totes les files, separant només les PK noves acreditades
   pel paquet: els23 recomptes i fingerprints preexistents han de coincidir.
   Comprovar també recomptes totals, esquema/UUID i pins d'entrada finals.

L'ordre és explícit: el bootstrap i els prerequisits DDL precedeixen la càrrega
de les301.797 files. Aquest assaig comprova la preservació d'aquelles files
durant la còpia incremental de dades; no prova els ALTER sobre aquestes301.797
files ja carregades. Les proves DDL sobre dades sintètiques preexistents
tenen un abast separat i tampoc acrediten tot l'esquema real del hosting.

El readback utilitza l'ordre real de PK de MySQL. Distingeix NULL, booleans,
enters, Decimal amb escala, float binari, text amb espais, bytes, dates i
microsegons. No ordena IDs numèrics com a text ni retalla VARCHAR. CHAR es
compara tal com MySQL el retorna sota la mateixa sessió; això no acredita
padding físic de bytes del dump. Les dates zero retornades com a text no es
converteixen a NULL o a la data actual.

Els fingerprints agregats de files són proves privades de preservació, mai
hashes fiscals o entrades de ledger. Només s'han de publicar recomptes, SHA de
codi/logs i l'agregat segur. L'evidència privada conté fingerprints de dades i
no es copia a Git.

## Proves executades i pins temporals

MySQL8.0.40, esquemes nous, contenidor sense xarxa,29/10/2026:

| Assaig executat | Resultat |
| --- | --- |
| Encoding del readback sense BD |3/3 correctes; tipus/padding, microsegons/binari, tipus desconeguts i nombres no finits |
| FULL r1, inventory inicial |1/1 correcte en78,522s;301.797 files reals, sentinella i2.831 files noves |
| FULL r2, inventory reforçada de113 inputs |1/1 correcte en127,960s; mateixos recomptes, represa/replay, bloqueig de divergència i preservació completa dins l'abast |

| Evidència privada r2 | SHA256 |
| --- | --- |
| Log de l'assaig | `8486bda51bbb6689fa8a000d1f95fadf0f07d3e416e9d49f17643a6cc923d914` |
| Report amb fingerprints privats | `7991a2a825e0d60c7344c80a9e7e638eb71745dfca4aa1bf2268a17fe8a8a484` |
| Agregat segur, sense fingerprints de negoci | `4b6685dc036aa577aa241da2e828740ca15ac1dd499dcdf9d194acc44c7a2182` |

El r2 correspon al test complet SHA
`dd915ff7c599c6bfa6a0b9100120f562ace79b00acbf2b39115a76e2173c39da`
i al helper SHA
`62797a83c28b2bf632cb0d83d2f25807eec0f008f198c0d02094744a7b314d17`.
Després d'aquest assaig, la revisió ha limitat els overrides Docker eliminats
a HOST/CONTEXT/TLS/TLS_VERIFY/CERT_PATH, preservant `DOCKER_CONFIG`. El mateix
ajust s'aplica a la mostra81. Compilació dels tres fitxers correcta; el log r2
no es reetiqueta com si hagués exercit aquests bytes posteriors. La qualificació
dels SHA finals es publica separadament a l'evidència conjunta de la
continuació12 del [procediment consolidat](../05-bases-de-dades/MIGRACIO-PROCEDIMENT-CONSOLIDAT-2026-10-29.md).

## Reproducció i límits

Cal configurar fora del repositori els inputs ja preparats i l'entorn local:

```sh
export PRISMA_TEST_FOUR_DB_BUNDLE=/privat/preparat/batches
export PRISMA_TEST_FOUR_DB_SOURCES=/privat/fonts
export PRISMA_MIGRATION_DB_SOCKET=/privat/lab/mysql.sock
export PRISMA_MYSQL_LAB_CONTAINER=NOM_DEL_LAB_SENSE_XARXA
export PRISMA_TEST_FOUR_DB_EXPECTED_SERVER_UUID=UUID_DEL_LAB_REVISAT
export PRISMA_TEST_FOUR_DB_FULL_TARGET_RESTORE=YES
export PRISMA_TEST_FOUR_DB_FULL_TARGET_EVIDENCE=/privat/assaig-nou.json
PYTHONDONTWRITEBYTECODE=1 python3 -m unittest discover \
  -s scripts/migration/4bd-2026-10-29 -p test_full_existing_copy_mysql.py -v
```

La sortida privada ha de ser nova i externa al checkout. No incloure-la a
commits. Els noms d'esquema físic es generen automàticament; els esquemes es
conserven sense DROP/TRUNCATE. Cap SQL s'ha executat a les BD reals.

El restore de metadades reutilitza CREATE/ALTER i **no restaura triggers del
dump**, ni exerceix el comportament operatiu del hosting. No es carreguen
factures SIF, cobraments d'alumnes, cues d'integració, notificacions o grants
RBAC. Les14 taules de lots amb conflictes no s'apliquen, i altres taules
copiables sense lots tampoc formen part d'aquest assaig.

Les301.798 files preexistents preservades i les2.831 noves verificades no
certifiquen l'autoritat històrica dels valors, l'estat actual dels quatre
destins, les FK globals, l'històric fiscal o el cutover. El resultat global
manté revisió pendent i `application_allowed=false`.
