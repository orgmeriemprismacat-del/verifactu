# UC011: revisió del contracte de relacions originals existents

> **Continuació15:** el perfil seleccionat continua sent `126b`, que ja implementa
> R amb original revisada, transport estricte de `data_pagament` i conciliació
> SOURCE_ID/UUID. El material original complet ja està preparat a #1410;
> aquests suports no són codi pendent. Els gates materials, claims, custòdia
> i importació continuen pendents. La ref propietària observada `2562697` afegeix
> capacitats descrites més avall, sense seleccionar-la ni executar-la.

> **Continuació13:** la [projecció privada del lineage](MIGRACIO-UC011-PROJECCIO-LINEAGE-EXISTENT-2026-10-29.md)
> ja es prepara independentment del consumidor. El classificador/builder R/
> preview continuen amb els mateixos bytes en la ref observada35a99ab9; el risc
> descrit no s'ha corregit ni s'ha repetit el harness sense canvi de font.
> El perfil126b i el seu descriptor es conserven: cap consumidor nou seleccionat.

Revisió limitada de la PR propietària [#870](https://github.com/orgmeriemprismacat-del/verifactu/pull/870),
sense adoptar ni modificar el seu codi. El perfil seleccionat de #1410
continua sent `126b54e3f1051af3ef550e44be46d2d2eb60da3c`. La ref comparada és
`dd905b3f04d3baa5ed69561690adacf43d93ff2b`; no es pressuposa que sigui un HEAD
futur ni es persegueixen automàticament canvis posteriors.

**Resultat:** el perfil seleccionat continua sent vàlid per reproduir el
handoff de dos CSV i el seu preview acreditat. No cobreix la revisió de totes
les relacions fiscals existents de `factura_rectificacio`. La ref nova amplia
aquesta lectura, però presenta un canvi de tipus i de representació a
`items[].candidate`, reproduït amb dades sintètiques. No s'afegeix un perfil
nou, tercer CSV, writer o via d'importació en aquest lot.

## Diferències comprovades

La comparació GitHub exacta de 126b a dd905b retorna 14 commits, 10 fitxers afectats,
zero commits de retard i 126b com a ancestre comú. Cinc fitxers del perfil
seleccionat de 32 fonts tenen bytes nous: builder R, prova Python del builder,
CLI de preview, classificador i runner PHP del classificador. La resta de
canvis són documentació/evidència i un diagnòstic SELECT-only addicional.

No canvien l'adaptador històric, el writer, els repositoris d'importació,
MigrationRunner, el ledger, les migracions DDL o el registre de decisions.
La nova documentació propietària explicita que el writer per a noves R
continua exigint una original i un mode per document. No autoritza estendre'l
a noves rectificatives amb múltiples originals.

| Peça propietària | 126b seleccionat | dd905b comparat |
| --- | --- | --- |
| `build_uc011_r_review_bundle.py` | Dos CSV: legacy de 5 columnes i orígens SIF de 9 columnes | Conserva aquests contractes i afegeix `rectification_csv=None` / `--sif-rectifications-csv` opcional |
| `preview-uc011-rectification-candidates.php` | JSON amb `invoices` i `sif_origins` | Admet `sif_rectifications` opcional i el passa al classificador |
| `HistoricalRectificationCandidateIndex::inspect()` | Quatre arguments; no inspecciona `factura_rectificacio` | Cinquè argument `?array $sifRectifications=null`; comprova relacions, parents i estats existents |
| Metadata del preview | No declara una inspecció de lineage existent | `existing_lineage_checked=false` sense la tercera entrada; recomptes explícits quan s'aporta |
| Classificació de R ja vinculada | Vincle tècnic per SOURCE_ID | També posa en revisió una R SIF de classe/sèrie/estat inadequats, encara que no s'aporti la tercera entrada |

Les dues conjunts de columnes antics i la crida de quatre arguments segueixen
admeses per la ref nova segons el codi llegit. Això no converteix la crida
antiga en una revisió de la cinquena entrada. Tampoc no permet combinar un
checkout nou amb el pin 126b: els SHA del perfil seleccionat rebutgen aquesta
barreja abans de preparar material.

La tercera projecció requerida pel propietari té quatre camps:
`UUID_FACTURA_RECTIFICATIVA`, `UUID_FACTURA_RECTIFICADA`,
`MODE_RECTIFICACIO`, `MOTIU`. El seu [diagnòstic SELECT-only](https://github.com/orgmeriemprismacat-del/verifactu/blob/dd905b3f04d3baa5ed69561690adacf43d93ff2b/sif/database/diagnostics/2026_10_29_uc011_r_existing_lineage_readonly.sql) conserva totes
les files; no s'ha executat aquí sobre cap BD.

## Cobertura que continua pendent

El [dossier propietari12](https://github.com/orgmeriemprismacat-del/verifactu/blob/dd905b3f04d3baa5ed69561690adacf43d93ff2b/documentacio/04-casos-us/UC-011/12-r-lineage-multiples-originals-2026-10-29.md)
documenta 145 relacions existents per a 143 UUID de R, amb dues R que tenen
dues originals cadascuna. Aquestes xifres provenen de la seva revisió del
snapshot; aquest lot no torna a analitzar el dump ni les valida al hosting.

El [preview de #1410 amb 126b](MIGRACIO-UC011-RECTIFICATIVES-HANDOFF-2026-10-29.md)
va retornar 143 `ALREADY_LINKED_BY_SOURCE_ID` entre les 436 R, amb tots els
gates tancats. Això acredita vinculació tècnica per origen, no que cada R
tingui una sola original ni que s'hagin revisat totes 145 relacions. No s'ha
aprovat importar, reconstruir, corregir o eliminar cap d'aquests 145 vincles.

Les dues originals d'una R existent no es poden col·lapsar en una única
entrada de writer. L'ampliació futura del handoff hauria de conservar totes
les files d'un mateix tall SIF, amb SHA/provenance i exclusió de qualsevol
escriptura. El reconeixement read-only d'una relació existent no autoritza
una R nova amb múltiples originals ni acredita l'original material.

## Canvi de representació reproduït

A la ref dd905b, el
[foreach de relacions](https://github.com/orgmeriemprismacat-del/verifactu/blob/dd905b3f04d3baa5ed69561690adacf43d93ff2b/sif/src/Service/HistoricalRectificationCandidateIndex.php#L139)
reutilitza `$parent` per guardar el UUID escalar de cada original. Després
el [retorn de l'ítem](https://github.com/orgmeriemprismacat-del/verifactu/blob/dd905b3f04d3baa5ed69561690adacf43d93ff2b/sif/src/Service/HistoricalRectificationCandidateIndex.php#L233)
el publica com `candidate`.

S'ha reproduït amb un harness privat PHP8.4 que requereix únicament la classe
pura exacta de cada ref, sense autoload, xarxa o DB. El fixture conté només
documents sintètics, dues originals i una R ja vinculada.

| Crida sintètica | Tipus de `candidate` | Estat |
| --- | --- | --- |
| 126b, quatre arguments | `null` | `ALREADY_LINKED_BY_SOURCE_ID` |
| dd905b, quatre arguments | `null` | `ALREADY_LINKED_BY_SOURCE_ID` |
| dd905b, una relació en el cinquè argument | `string` amb el UUID de l'original | `ALREADY_LINKED_BY_SOURCE_ID` |
| dd905b, dues relacions en el cinquè argument | `string` amb l'últim UUID recorregut | `LINKED_R_MULTIPLE_ORIGINALS_REVIEW` |
| dd905b, les mateixes dues relacions en ordre invers | `string` diferent, amb el nou últim UUID | `LINKED_R_MULTIPLE_ORIGINALS_REVIEW` |

El conjunt de relacions d'entrada es conserva al bundle i l'estat múltiple
es detecta. El problema reproduït és la forma del camp de sortida: passa de
`array|null` a un UUID escalar i, amb múltiples originals, representa només
l'últim recorregut. Un consumidor que esperi la forma anterior pot rebre
informació incompleta o interpretar malament aquest camp. La prova no
demostra cap explotació fiscal: en tots els casos `mode=null`, `reason=null`,
`import_authorized=false` i `ready_for_import=false`; zero escriptures fiscals
o de pagaments.

Les proves propietàries noves llegides cobreixen estats, recomptes de
lineage i gates, però no comproven el tipus o la invariància d'ordre de
`candidate`. Aquí no s'han executat les seves suites completes ni cap
integració MySQL; s'han executat dues instàncies del harness mínim, una per
classe, amb contenidors PHP8.4 `--network=none`, límit 256 MiB, fonts muntades
en lectura i SHA revalidats després de cada execució.

## Evidència de fonts i execució

| Font / evidència | SHA256 |
| --- | --- |
| Classe pura 126b seleccionada | `1f8a0ac3f2b2ff6609ede8e4c2435c95fe2c65867a5a6c33defbf5d5d67efe72` |
| Classe pura dd905b comparada | `267dd4b9c6bddb81d2665e7ec372a0e924f78b227480e6b2ea9c8658c7920543` |
| Builder R dd905b | `fef4109d24de0ad56b6a2a19e66fbd9a625682e34f899dd0b31c4e0e46b9a1ff` |
| CLI de preview dd905b | `0ecabb52d91acb058e65944919b57954f71f7885d6537143b9a63a31f77a2091` |
| Diagnòstic de relacions existents dd905b | `106d6a4c3ad1c2258b083b4dbaba7490dee7ae4a9a27ed177902964504f883f9` |
| Harness sintètic privat | `a5094df3f7e7000394481c496063fa1fb61601bf1c74e0f3ff533d3b8fc8a08f` |
| Resultat privat 126b | `87705bc987e6d8afe467ff89eca41978f30e72040c1ec3143f153ef60ef8e3c0` |
| Resultat privat dd905b | `67e81f96ec26fd355d4a0373d4e9a420d2ddd66a568925171bd20e0dcf8463af` |
| Agregat privat de reproducció | `5406595b91673158dc176964c21bcb7be94409a657d5c89fd463779d622ae800` |

El blob GitHub de la classe dd905b és
`651c21c31accfe0e5b41934cc0744371b70dd653`; s'ha verificat també contra el
contingut descarregat pel connector. L'agregat només conté formes, estats,
booleans i SHA del fixture sintètic. No es publiquen UUID o documents reals.

## Acció conservadora

Es conserva 126b per a la preparació i reproducció ja acreditades, amb la
manca de cobertura de lineage explícita. Abans d'adoptar un perfil posterior
cal aclarir o corregir al propietari la representació de `candidate`,
comprovar-ne la regressió i revisar exactament el contracte de la tercera
entrada. Després es podria preparar una ampliació acotada que reutilitzi
les eines propietàries, sense copiar el classificador ni el writer.

No s'ha fet cap patch al propietari, substitució de perfil, SQL sobre BD
reals, activació, importació, desplegament, merge o comentari extern. La
revisió tècnica no altera decisions fiscals ni aprova cap dels 145 vincles
existents o les 436 rectificatives per importar.

## Continuació15: suport seleccionat i evolució propietària observada

Sota l'[acord15](../../00-control/01-governanca/EXEC-MIGRACIO-RECUPERACIO-CANONICA-ACOTADA-2026-10-29-15.md),
la correcció del component econòmic separa l'auditoria històrica e5de del
perfil `126b` seleccionat. S'han tornat a comprovar els 32 SHA de
`prepare_uc011_material_handoff.py::REVIEWED_OWNER_PROFILES` contra el checkout
privat revisat. Això només llegeix fonts; no carrega PHP o dades de files.

| Peça ja implementada | Evidència del perfil `126b` | Gate que es conserva |
| --- | --- | --- |
| R amb original revisada | Adaptador `prepare(invoice, links, evidence)` crida `HistoricalRectificationEvidence`; servei/repositori reconcilien el vincle dins la transacció propietària | Original UUID/source, tipus fiscal, mode, motiu i auditoria D quan escau, revisats per document |
| Data documental de pagament | Adaptador passa `invoice.data_pagament` a `raw.payment_date` amb `verifiedHistoricalPaymentDate` | Dates zero/incorrectes o divergents en revisió; no CHARGE o estat PAID inferit |
| Material original complet | Preparador privat #1410 conserva 24 camps de factura i 10 de relació, `evidence={}` i requisits pendents | Preservar font no aporta prova fiscal independent, payload elegible o autorització d'importació |

SHA seleccionats: adaptador
`5e0a3230529f17177470ed8e5d349ef722e7076c066c71e502f6617a8fba4fa3`,
evidència R
`46094ccc2f5f1009a36a6c50b349cec289ebebbdbf46e966197f46a4d1f70fea`.
Els 32 pins i els tres indicadors de capacitat es conserven al perfil existent;
no s'afegeix una altra font, writer, classificador o selecció per defecte.
La còpia administrativa de factures continua `PRESERVE_EXISTING_READ_ONLY` i
la taula continua `OWNER_HANDOFF`; no s'amplia cap allowlist d'escriptura.

També es completa la destinació condicional `sif_dev.factura_rectificacio` al
component econòmic i a `data_transformations.json`. El compilador la manté
com a entrada externa (`source_fields=[]`), amb quatre camps:
`UUID_FACTURA_RECTIFICATIVA`, `UUID_FACTURA_RECTIFICADA`, `MODE_RECTIFICACIO`
i `MOTIU`. No associa cap columna legacy directament amb aquests camps.
El UUID de la R s'ha de resoldre mitjançant el seu claim canònic ja vinculat
a l'ID original; original UUID, mode i motiu exigeixen la prova independent
del propietari. Grup, `FACTURA_RELACIONADA` i IDPAG no determinen l'original.

La regla conserva `UC011_OWNER_REVIEW_ONLY` i `automatic_data_write=false`,
amb el contracte d'una original del perfil126b. L'evidència de font referencia
les classes propietàries existents i els SHA seleccionats; no les copia ni
les executa. El mapa reconeix una destinació que faltava descriure, sense
implementar un altre INSERT o autoritzar la importació. Les dues proves de
contracte comproven que el compilador manté els quatre camps externs i que
cap acció d'una columna legacy deriva aquest vincle; la còpia directa i el
runner no fiscal continuen sense autoritat per escriure aquesta taula.

La PR propietària #870 s'ha observat exactament a
[`2562697e2990cceebb0dbe9c0cbd37a452e3bcc4`](https://github.com/orgmeriemprismacat-del/verifactu/commit/2562697e2990cceebb0dbe9c0cbd37a452e3bcc4),
DRAFT i sense fusionar. La comparació 35a99→2562697 té 35 commits i 26 fitxers,
sense retard. Hi ha canvis materials que el perfil `126b` no acredita:

- El propietari admet 2–20 originals revisades en `rectification.originals`,
  ordenades per UUID, i compara el conjunt persistit complet en reintents.
- Builder i repositori exigeixen UNKNOWN per a noves importacions històriques;
  la data documental no és una prova bancària ni modifica història existent.
- El preflight propietari comprova també lineage R existent, estat AEAT i
  origen material de línies; claims/ledger/esquema no es donen per conciliats
  només per existir la taula.
- El seu `TransactionRunner` torna a reutilitzar el mateix blob de main/#1410,
  amb error davant BEGIN/COMMIT no confirmats.

**SUPERADA PARCIALMENT** qualsevol lectura genèrica d'aquest dossier que digui
que el writer propietari només admet una original: aquella afirmació pertany
al tall dd905b/126b. La capacitat múltiple existeix en la ref `2562697` observada;
no implica selecció d'aquell perfil, validació fiscal dels casos, proves MySQL
o autorització d'importar des de #1410. Els informes antics conserven els seus
pins i resultats, sense qualificació retroactiva.

En canvi, el classificador, builder CSV i CLI de preview R continuen amb els
mateixos blobs dd905b/35a99. `HistoricalRectificationCandidateIndex.php` manté
blob `651c21c31accfe0e5b41934cc0744371b70dd653` i SHA
`267dd4b9c6bddb81d2665e7ec372a0e924f78b227480e6b2ea9c8658c7920543`.
El defecte de forma/ordre de `candidate` descrit més amunt no està corregit;
no es repeteix el harness sense canvi de font ni se selecciona el consumidor
del tercer CSV. La projecció privada de 145 files conserva totes les relacions.

La custòdia es manté separada: la ref observada exigeix bytes PDF/XML reals
al servei propietari després de la importació; metadades declarades o un PDF
reconstruït no són un original custodiat. El seu CLI de trial connecta a les
dues BD fins i tot sense `--execute-dev`: no és una ordre offline executable
en aquest encàrrec. No s'ha invocat cap CLI, writer o servei propietari.

Les 73 proves PHP pures del dossier 17 són resultats declarats pel propietari;
no s'han executat en aquesta revisió. Aquell mateix dossier deixa MySQL 8 i
integració material pendents. Aquesta actualització acredita lectura de fonts,
pins i correcció de metadades; cap SQL a BD reals, perfil nou, dada divergent
aprovada, efecte fiscal, activació, desplegament o merge.

## Reconsulta de la branca propietària al tall16

PR #870 continua oberta/DRAFT i sense fusionar a
`7563c3b4605cc8a6db2c9bed32eb896e47ba635f`:16 commits/16 fitxers des del
HEAD2562697 anterior. Revisats38 blobs i comparats els punts del contracte.
CandidateIndex conserva exactament el blob
`651c21c31accfe0e5b41934cc0744371b70dd653` i SHA
`267dd4b9c6bddb81d2665e7ec372a0e924f78b227480e6b2ea9c8658c7920543`;
la incidència prèvia de representació no s’ha corregit. Writer, adaptador,
CSV/descriptor R, lineage i preflights són byte-idèntics al tall2562697.
Els canvis nous són privadesa de resum/CLI i conservació al lector econòmic.
No obliguen a canviar el handoff seleccionat126b;32 pins revalidats amb el
lector existent, sense perfil nou o invocació PHP/SQL propietària.
El trial encara connecta BD en un preview vàlid i no s’ha invocat.
Les proves declarades pel propietari no s’han comptat com executades aquí.
El backfill d’identitats de #1410 continua diferent de la importació fiscal.

Reconsulta final del mateix tall: HEAD observat
`480e4b14072e534d8b2ef7c9b7fb3421477865fa`, encara oberta/DRAFT i sense merge.
Dos commits i quatre fitxers des de7563c3b; cinc blobs de HEAD verificats.
El delta reforça la validació de rutes privades del lector econòmic abans de
llegir CSV o crear carpetes, amb prova sense BD i documentació. No modifica
DDL, runner, writer, adaptador, material, lineage o preflights. CandidateIndex
conserva el mateix blob/SHA defectuós anterior. No cal adaptar el handoff per
aquest delta: perfil126b conservat, cap CLI/PHP/SQL propietari executat.
El tip real de `main` reconsultat continua a
`bb95be488c51ab96be01252af434f083fad696b6`; el `base_sha` de la comparació de la
PR no s’ha tractat com el HEAD actual de `main`.

## Reconsulta de la branca propietària al tall17

HEAD observat `303a40f227605cfa996912589e784b1ea7bcdb1d`, encara oberta/DRAFT
i sense merge. Tres commits/sis fitxers des de480e4b1: publicació atòmica
exclusiva de JSONL/manifests privats del lector econòmic, amb proves i dossier.
Set blobs actuals verificats amb Git SHA1/SHA256. Cap canvi de DDL, writer,
adaptador, CSV material/R, lineage o preflights; CandidateIndex manté el
mateix blob/SHA defectuós documentat. Perfil126b i contracte de handoff
conservats, sense invocar PHP, CLI, SQL o serveis propietaris. Resultats de
proves declarats pel propietari no es compten com executats aquí.
