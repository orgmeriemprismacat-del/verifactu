# Migració — preparació unificada del handoff UC011

Continuació 26 de #1410, després de `03d523a7`, sota
[EXEC26](../../00-control/01-governanca/EXEC-MIGRACIO-PREPARACIO-UC011-UNIFICADA-2026-10-30-26.md).
El preparador general incorpora el productor dels cinc CSV d’història UC011
que C24/C25 havien deixat com a comanda separada. Reutilitza la mateixa eina
sense modificar-ne les projeccions, els literals o les proteccions.

## Existent / construït aquí / justificació / acció

| Existent | Construït aquí | Justificació | Acció necessària |
| --- | --- | --- | --- |
| Preparador general dels sis dumps | Composició del productor dels cinc CSV en scope=all | Les dues fonts i els seus hashes ja són al procés; faltava orquestrar aquest handoff | Una preparació nova genera també la carpeta privada d’història |
| Productor i contracte C25 | Cap canvi en aquest codi o descriptor | Conservar un sol exportador i les proves anteriors amb els seus pins | Fer servir la CLI autònoma per a una revisió posterior amb export SIF explícit |
| Quatre CSV d’identitat, material, R i lineage | Es conserven amb les seves carpetes i contractes | Tenen funcions diferents i no es poden substituir pels cinc CSV | Lliurar cada contracte al consumidor corresponent |
| Comprovacions de procedència i sortida del productor | Validació de composició i revalidació del paquet abans del report final | Un fill parcial, divergent o amb flags d’autoritat canviats no pot donar un èxit final | Error de contracte bloqueja; REVIEW vàlid es manté pendent |
| Reconciliador administratiu offline | Assaig de claus i diferències amb els parsers existents, sense un altre reconciliador | Determinar si 65 absències i 31 divergències provenien només de representació | Continuar la revisió propietària: els recomptes persisteixen |
| MigrationRunner, ledger i 148 SQL | Cap substitució o migració nova a C26 | Preparar fitxers no és executar estructura o importar factures | Aplicació estructural posterior amb els runners existents |

## Una preparació sobre els originals

La interfície del preparador general es conserva:

```sh
python3 scripts/migration/4bd-2026-10-29/prepare_four_db_migration.py \
  --source-dir /privat/originals \
  --out-private /privat/preparacio-nova \
  --mode preflight
```

Aquest mode comprova disponibilitat i hashes de les fonts; no és una
qualificació funcional, del destí actual o del contingut complet del handoff.
La preparació fa les comprovacions de classificació, estructura i contractes
abans d’emetre el report final:

```sh
python3 scripts/migration/4bd-2026-10-29/prepare_four_db_migration.py \
  --source-dir /privat/originals \
  --out-private /privat/preparacio-nova \
  --mode prepare \
  --uc011-owner-checkout /privat/checkout-propietari-revisat \
  --uc011-owner-ref 126b54e3f1051af3ef550e44be46d2d2eb60da3c
```

El checkout explícit aporta evidències ja revisades del builder seleccionat;
no s’executa. El contracte font dels cinc CSV continua pinat separadament a
a44e77e: no rep 126b com si fos el seu ref i no adopta el HEAD de #870.
Scope INTRA no prepara aquesta història Gestio/SIF.

El mode de dates per defecte és review. L’assaig offline dels dumps complets
usa explícitament preserve-legacy per conservar els literals originals; això
no autoritza una política nova d’aplicació a DEV ni substitueix dates per NULL
o una data actual. Seguir els guards i la revisió de dates del procediment
consolidat abans d’aplicar cap lot.

La carpeta privada nova conserva els paquets anteriors i afegeix
`uc011_student_history_handoff/`, amb cinc CSV, manifest si el transport és
qualificat, descriptor inert, report i JSONL lossless. El report integral
inclou aquesta fase i el vincle verificable als seus fitxers. No s’hi ha
afegit un altre lector SQL/CSV o classificador UC011.

El productor segueix retornant dades en revisió quan correspon. Una REVIEW
vàlidament preparada pot formar part del paquet general; els seus bloquejos
i la manca de manifest queden visibles. Un error de procedència, integritat,
contracte o publicació impedeix un report final d’èxit. Preparació acabada
no significa importació o resolució material acabades.

## Història i importació continuen separades

Els cinc CSV projecten inscripcions, factures, relacions, pagaments i
assignacions **existents**. No creen cap moviment. Els dos avisos DNI auditats
continuen com a observacions; les 81 identitats no qualificades del lector
requereixen revisió. Es conserven totes les files i els seus valors; els pagadors i receptors
fiscals continuen sense inferir-se.

Els gates d’importació, aplicació i invocació continuen false. El productor
no invoca el preflight propietari i aquesta composició tampoc executa el
CLI UC011, classificador financer, reconstructor, HMAC o writer. Les proves
pures del lector C25 conserven els seus bytes i abast; la seva evidència
només es reutilitza quan els fitxers corresponents continuen idèntics.

Per a un export SIF posterior, la
[CLI autònoma C25](MIGRACIO-TRANSPORT-I-REVISIO-IDENTITAT-UC011-2026-10-30.md)
continua exigint els hashes explícits i una sortida privada nova. El preparador
general continua limitat als originals aprovats; no adquireix un bypass per
acceptar exports actuals o acreditar-ne frescor i identitat del servidor.

**SUPERADA PARCIALMENT** la instrucció C25 d’executar una segona comanda per
preparar aquests cinc CSV dels originals. Es conserven els resultats C25;
la separació de contractes i la frontera d’importació segueixen vigents.

## Dades preexistents i límits

El contrast administratiu ha llegit 64.472 IDs originals i 64.407 de destí:
tots són literals enters canònics, únics i dins INT32 signat, amb tipus base
INT als dos esquemes. La comparació per enter conserva 65 absències i zero
files només al destí. Les 31 files divergents tenen 36 camps diferents també
després de descodificar els literals; no hi ha candidats només de format o
escapament dins aquest assaig. No s’ha decidit quina versió és autoritativa
ni acreditat el hosting actual; no es modifica cap factura.

Les 976 divergències de còpia no fiscal i tres configuracions continuen
pendents. Els avisos de model WEB subscriptors, staging opcional GESTIO i
cobertura històrica SIF tenen els mateixos propietaris i gates. No es creen
consentiments, grants o drets de regal a partir d’inferències legacy.
`gestio.intranet` continua exclosa.

Seguir el [procediment consolidat](MIGRACIO-PROCEDIMENT-CONSOLIDAT-2026-10-29.md)
per obtenir exports actuals autoritzats, revisar canvis parcials, qualificar
estructura/ledger, fer dry-run, aplicar només lots qualificats i verificar
cada projecció, exclusions, referències, IDPAG i permisos. Els models i
[Mermaid ERD anteriors](MIGRACIO-CONTRACTES-HISTORICS-I-POSTFLIGHT-INTRA-2026-10-30.md#intra-copiar-la-separació-que-ja-existeix)
no canvien amb aquesta orquestració.

## Proves i reproduïbilitat de la comanda

La suite actual té 57 proves pures correctes: 29 del preparador general i
28 del productor conservat. S’hi inclouen nou casos nous de composició i
un de determinisme de la CLI. Les 59 proves de vinculació de fonts SIF també
han passat, amb 447 pins estables. El preflight de la CLI corregida ha acabat
amb exit 0 per als sis hashes aprovats, sense crear una sortida privada;
continua sent una comprovació de fonts, sense acreditar el destí funcional.

El primer assaig integral va acabar amb exit 0, però la comprovació posterior
de bytes del pla va fallar: els valors JSON eren iguals i només diferia
l’ordre de dos objectes de metadades. La CLI recorria un set de noms de fonts.
S’ha corregit només aquesta iteració, ordenant els noms. La regressió en
subprocessos amb dues llavors de hash reprodueix el problema amb el codi
anterior i passa amb el corregit. No canvia cap fila de negoci o projector.
Es conserven l’assaig inicial i el diagnòstic fallit com a evidències històriques.

La nova execució integral i la comprovació d’identitat dels artefactes tenen
rebuts propis. El preparador fixa 56 fonts de runtime i 39 contractes, a més
de les 83 evidències, 15 referències, 148 SQL i 32 pins UC011 conservats.
El dossier de proves separa aquest resultat actual dels rebuts del codi
anterior; cap èxit antic es presenta com una execució de la versió corregida.

Els [resultats C26](../05-proves-i-evidencies/MIGRACIO-PREPARACIO-UNIFICADA-UC011-PROVES-2026-10-30.md)
distingeixen proves de composició, preparació real dels originals i evidències
anteriors reutilitzades. La migració global no es declara completa.
Cap SQL a BD reals, ledger manual, grants/seeds, factures modificades/reemeses,
cobraments, hashes fiscals/AEAT, SMTP, activació, desplegament o merge.
