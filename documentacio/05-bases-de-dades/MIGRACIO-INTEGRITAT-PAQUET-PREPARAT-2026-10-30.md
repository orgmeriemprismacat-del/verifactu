# Migració — integritat del paquet preparat (C28)

Continuació de #1410 a la [PR #1441](https://github.com/orgmeriemprismacat-del/verifactu/pull/1441),
sobre `b231b004`, sota
[EXEC28](../../00-control/01-governanca/EXEC-MIGRACIO-INTEGRITAT-PAQUET-PREPARAT-2026-10-30-28.md).
Completa les comprovacions del preparador offline existent. Els 148 SQL,
MigrationRunner i ledger es conserven. Dades divergents i dependències
propietàries continuen en revisió.

| Existent | Construït aquí | Justificació | Acció necessària |
| --- | --- | --- | --- |
| Guard C27 de fonts i del report final | Vinculació dels productes de cada etapa i revalidació del conjunt | Els assajos RED acceptaven un JSONL, manifest o snapshot RBAC alterat amb report obsolet | Preparar en una carpeta privada nova amb el codi C28 |
| Exportador RBAC i procedència | Comprovació del producte generat dins el paquet | Un JSON amb forma vàlida pot tenir contingut diferent del hash declarat | Conservar l'exportació inicial; la revisió de permisos requereix després un export actual del destí |
| Preparador de lots i verificador WEB | Comprovacions pures compartides de manifest i files, sense connexió | El verificador WEB exigeix un report publicat i lots WEB; no cobreix tots els scopes | Mantenir el dry-run i el postflight del destí en l'executor existent |
| Dos guards UC010 de #1410 | Promoció selectiva dels bytes de `43d38e35` i suite de 16 casos | Les lectures estructurals han d'acreditar SQLSTATE net després del fetch | Requalificar les dependències i proves afectades sense relaxar els guards |
| Contracte font UC011 a44 i perfil seleccionat 126b | Cap canvi de writer o contracte funcional | Preparar cinc CSV no acredita tot el runtime propietari | Tancar les dependències del futur consumidor amb el seu propietari |

## Què acredita el report

El preparador registra cada producte quan l'etapa retorna. Contrasta els
hashes i longituds declarats pels productors i el JSON esperat dels reports;
inclou deltes, lots, snapshot RBAC i procedència, material, R, lineage,
cohorts, dossiers i els handoffs aplicables. Comprova fitxers regulars,
rutes, conjunt exacte de directoris i fitxers, identitats i bytes; rebutja
enllaços simbòlics i fitxers amb més d'un enllaç físic.

Per als lots, reutilitza source_records, key_map i select_batches: deriva
el manifest i les files JSONL esperades dels tokens SQL dels deltes ja
vinculats. Això evita acceptar com a origen una fila alterada només perquè
se n'hagi recalculat el hash. No crea un altre parser o executor.

El camp privat generated_artifacts de preparation_report.json conté
files, directories, scope i application_allowed=false. L'abast exclou el
mateix report final, que conserva el seu guard propi de bytes i identitat.

El nou camp generated_artifacts publica rutes relatives, hashes i longituds
dins la sortida privada. Les identitats d'aquest inventari es conserven
en memòria per detectar substitucions. El binding heretat dels alumnes
conserva directory_identity per compatibilitat. No es publiquen empremtes
de dades o literals a Git.

El guard comprova el conjunt abans i després de publicar
`preparation_report.json`. Una fallada impedeix retornar èxit i retira
només el marcador propi identificat. Conserva fitxers aliens i la sortida
parcial per revisar-la. Un report parcial o antic no s'ha de completar
manualment; cal una carpeta nova. REVIEW continua sense autoritzar imports. La comprovació acredita els bytes
en acabar aquesta execució; els consumidors posteriors conserven les seves
comprovacions i gates sobre el paquet i el destí actual.

C27 havia acreditat fonts, codi, contractes, marcador i els nou artefactes
del handoff d'alumnes. Els assajos nous mostren que faltava vincular la
resta dels productes. Els seus rebuts continuen conservats amb aquell
abast; les proves C28 tenen execucions i bytes propis.

## Preparació reproduïble

La interfície es conserva. El mode preflight qualifica fonts i contractes;
el mode prepare compon els productors existents i valida la sortida privada.

```sh
python3 scripts/migration/4bd-2026-10-29/prepare_four_db_migration.py \
  --source-dir /privat/originals \
  --out-private /privat/preparacio-nova \
  --mode prepare \
  --zero-date-policy preserve-legacy \
  --uc011-owner-checkout /privat/checkout-propietari-revisat \
  --uc011-owner-ref 126b54e3f1051af3ef550e44be46d2d2eb60da3c
```

La política de dates per defecte és review. L'assaig dels originals usa
explícitament preserve-legacy per conservar els literals; no modifica
dates o la política posterior d'aplicació. INTRA manté el seu scope acotat.

La CLI integral amb els originals privats ha acabat amb exit 0 en 644,337
segons. Ha vinculat 782 fitxers i 56 directoris; el verificador posterior
n'ha recalculat tots els hashes i longituds i ha comprovat el conjunt exacte.
Conserva 3.075 files no fiscals en 60 lots per a 37 destinacions, amb els
mateixos bytes dels talls anteriors. No inclou escriptures a SIF o factures
administratives. Els nou artefactes d'alumnes continuen idèntics a C25.

El preflight actual ha acabat amb SOURCE_PREFLIGHT_REVIEW: sis snapshots,
289 taules físiques i dos codis de revisió, sense generar sortides. La
classificació legacy continua sent 95 taules i 903 camps. Les proves actuals
inclouen 82 mètodes Python, 18 probes independents del paquet i cinc de
captura R, les sis suites PHP i 75 proves de fonts SIF. Els resultats i
l'intent integral anterior fallit es distingeixen al dossier de proves.

## Consolidació i propietaris

Els dos guards UC010 i la suite es conserven exactes del tall
`43d38e35dda540f297057eb1ea0f1fffc7ac33ec`. El document d'evidències extern
també es conserva amb els bytes exactes d'aquell tall. La referència corregida
al [dossier UC011/46](https://github.com/orgmeriemprismacat-del/verifactu/blob/c143d07586f2b8a3ee6d124ba0cd1e3623356db6/documentacio/04-casos-us/UC-011/46-lectures-uc010-sqlstate-i-composicio-c26-2026-10-30.md)
es publica en aquesta guia, sense modificar el document d'origen. Això evita
el conflicte documental add/add amb #1410 detectat a la comprovació d'integració
de només lectura; no executa cap merge ni canvia els inputs de les proves.
Les proves C27 sobre guards anteriors no s'etiqueten com a resultats dels
nous bytes.
La promoció selectiva preserva la branca compartida de #1410; no incorpora
automàticament els seus futurs canvis.

El perfil seleccionat UC011 continua sent `126b54e3`, amb 32 pins.
El contracte font dels cinc CSV continua en `a44e77e6`, amb nou fitxers;
no s'ha seleccionat com a runtime fiscal. La revisió acotada de #870 a
`c143d075` conserva aquells nou fitxers. El futur readmodel propietari de
#1440, dependent de #1432, necessita una clausura de runtime separada que
inclogui `HistoricalStudentPrivateAtomicPublisher` i les seves proves.
Aquesta dependència no s'executa o duplica al preparador.

La revisió acotada de main observa `c42655dd`: l'arxiu legacy afegit no
interseca les fonts seleccionades. No s'importa ni se'n llegeixen llistes
personals o configuracions. L'observació no acredita HEAD futurs.

## Aplicació posterior i límits

El [procediment consolidat](MIGRACIO-PROCEDIMENT-CONSOLIDAT-2026-10-29.md)
conserva l'ordre posterior: exports actuals autoritzats, revisió d'estructura
i ledger, dry-run del destí, aplicació dels lots qualificats, postflight,
IDPAG i permisos. La integritat del paquet offline no acredita l'estat
actual de les BD o el hosting.

Continuen en revisió 976 files divergents i 2.790 camps, tres casos de
configuració, 65 absències i 31 divergències administratives i 81 files
d'identitat no qualificades pel format del lector. Les 411 equivalències
enter/text ja estaven classificades separadament. No es dedueixen valors
preferents, persones validades, consentiments o permisos.

Els tres avisos de model continuen oberts: DDL canònic de WEB subscriptors;
staging GESTIO opcional absent del destí inicial, amb unicitat no acreditada
en un origen buit sense PK; i cobertura històrica SIF amb DML i gates
propietaris, absent del dump inicial. gestio.intranet continua exclosa.

La migració global no es declara completa o aplicada. No hi ha SQL a BD
real, canvi manual del ledger, grant/seed, importació fiscal, factura
modificada/reemesa, cobrament, hash fiscal/AEAT, HMAC, activació,
desplegament o merge. No hi ha assaig MySQL nou en aquesta continuació;
els assajos SQL històrics conserven els seus bytes i abast.

[Proves i resultats C28](../05-proves-i-evidencies/MIGRACIO-INTEGRITAT-PAQUET-PREPARAT-PROVES-2026-10-30.md).
Els Mermaid ERD existents es conserven: aquesta correcció no canvia el model.
