# UC011: revisió del contracte de relacions originals existents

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
