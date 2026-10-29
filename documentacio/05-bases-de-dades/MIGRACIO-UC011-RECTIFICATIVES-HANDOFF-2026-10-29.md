# UC011: handoff tècnic al builder de candidats R existent

Continuació de #1410 segons l'[acord11](../../00-control/01-governanca/EXEC-MIGRACIO-POSTFLIGHT-FK-I-GUARDS-2026-10-29-11.md).
La implementació UC011 segueix sent de la PR [#870](https://github.com/orgmeriemprismacat-del/verifactu/pull/870).
La font seleccionada i revisada aquí és
[`126b54e3f1051af3ef550e44be46d2d2eb60da3c`](https://github.com/orgmeriemprismacat-del/verifactu/commit/126b54e3f1051af3ef550e44be46d2d2eb60da3c).
Aquesta ref concreta no acredita integració a main, execució al hosting o
evidència fiscal/material. No es declara que sigui un HEAD futur.

## Eines existents i composició

| Existent | Construït a #1410 | Justificació | Acció posterior |
| --- | --- | --- | --- |
| Adaptador UC011 `prepare(invoice, links, evidence)`, builder i writer del propietari | Material original complet amb `evidence={}` i gates tancats | Preservar les 24 columnes de factura i 10 de relació sense substituir el propietari | Acreditar i revisar l'evidència material independent; cap importació en aquest procediment |
| Exportador tècnic de quatre CSV de #1410 | Provenance d'origen i SHA de la implementació al seu report | Coordinar els CSV amb el material de la mateixa font aprovada | Preparar de nou quan canviïn inputs o implementació; no reetiquetar reports antics |
| `scripts/migration/build_uc011_r_review_bundle.py` a la ref propietària | `prepare_uc011_rectification_handoff.py`: dos CSV i descriptor pinat | Els quatre CSV tècnics previs no contenien `entitat`/`factura_relacionada` ni la projecció LEFT JOIN exigida pel builder R | Invocar explícitament el builder existent, fora del preparador, sobre el checkout revisat |
| `HistoricalRectificationCandidateIndex` i `preview-uc011-rectification-candidates.php` del propietari | Cap classificador nou | Conservar estats, criteris de paginació i límits de la implementació propietària | Preview privat de candidats; no convertir el resultat en original verificat, mode/reason o autorització |
| MigrationRunner i ledger canònics | Cap executor SQL ni entrada de ledger nova | El handoff només transforma fitxers privats; no aplica estructura ni dades | Els prerequisits canònics de claims/estructura continuen al procediment propietari |

El nom «R» no implica que tots els registres de sèrie R siguin elegibles.
El builder propietari existeix en aquesta ref; qualsevol diagnòstic anterior
que n'indiqués l'absència s'ha de llegir amb el seu pin temporal. No s'ha
portat a #1410 el classificador, el builder fiscal o el writer de #870.

## Perfil de font i contractes conservats

`prepare_uc011_material_handoff.py` afegeix un perfil explícit de 32 fitxers.
Conserva els perfils 335c85c7, 90b2a1e2 i 3cd6e2c6, els tres indicadors de
capacitat i l'API de l'adaptador. No canvia la constant de selecció anterior.
Els 20 fitxers del perfil 90b2 es tornen a contrastar contra els bytes de 126b;
s'hi afegeixen els repositoris/preflight/index afectats, el builder R, la seva
dependència de parser, diagnòstics SELECT-only, CLI de preview, proves i dossier
de retorns PDO silenciosos. Els SHA exactes són al mapa versionat del helper.

El propietari comprova ara `prepare()`/`execute()` de PDO i recomptes de claims
amb més rigor. Revisar el seu codi és compatible amb conservar els bloquejos:
un retorn PDO fals no es tracta com absència de dades ni com inserció vàlida.
El guard de claims real, el ledger, l'estat de les BD i les proves del servei
amb MySQL no es reimplementen ni es certifiquen aquí.

La selecció del perfil exigeix checkout privat i SHA complets explícits.
Canviar/ometre un fitxer requerit bloqueja la preparació. Les refs anteriors
no es poden utilitzar per atribuir-se el nou builder R.

## Entrada, sortida i límits

L'API és `prepare(material_dir, technical_dir, owner_checkout, owner_ref, out_private)`.
No obre dumps ni connexions. Consumeix el paquet material i els quatre CSV
tècnics ja preparats, amb els reports vinculats a font/implementació. Comprova:

- Inventari complet, SHA i mida de tots els membres materials; SHA, capçalera
  exacta i recompte dels quatre CSV, inclòs `claims.csv` encara que no s'exporti.
- Pins originals GESTIO/SIF acceptats, perfil propietari32 i SHA de les
  implementacions; concordança multiconjunt `id/num/tipus/any/ordre` entre
  material complet i CSV legacy. Un diccionari amb «l'últim guanya» no resol
  ni amaga duplicats.
- Rutes fora del checkout, sense traversal ni symlinks, output nou, identitat
  dels directoris i deriva d'inputs/codi abans i després d'escriure. Els fitxers
  privats es creen amb 0600 i el directori amb 0700, sense sobreescriure.
- Límits del propietari: 120.000 files per CSV, 100 MiB per CSV i 64 MiB per JSON
  de preview. Una expansió del JOIN que els superi es bloqueja sense truncar.

Emet únicament aquests fitxers, sempre fora de Git:

| Fitxer | Contracte |
| --- | --- |
| `legacy-r-candidates.csv` | `id,tipus,entitat,factura_relacionada,num`; projecció A/R de totes les factures materials, amb duplicats preservats |
| `sif-r-origins.csv` | Les nou columnes exactes requerides pel builder R; només orígens `HISTORIC_WEB_FACTURES`, totes les relacions i totes les coincidències d'UUID |
| `owner-builder.json` | Comandes amb placeholders i SHA de la font propietària; no executades pel preparador |
| `handoff-report.json` | Pins, SHA, recomptes, exclusions, orfes, duplicats i gates tancats |

La unió utilitza els bytes d'UUID exportats i conserva relacions sense factura
amb els camps SIF buits. No assumeix equivalència de col·lacions MySQL ni
canvia majúscules/espais/identificadors per obtenir coincidències. S'explicita
a `join_policy`; els casos no coincidents segueixen en revisió.

Els CSV fan servir cadena buida per NULL, igual que l'exportador tècnic
existent; el material original complet preserva NULL. No s'inclouen CIF,
adreces, imports, conceptes o secrets. `entitat`, identificadors i relacions
continuen sent material privat. No es dedueix l'original per grup o IDPAG.

Si no hi ha cap A/R, el builder no pot treballar i es bloqueja abans d'emetre.
Si no hi ha orígens SIF, el report ho marca i la comanda normal del propietari
els rebutjarà. El preparador no afegeix `--allow-empty-sif-for-review`.

Els SHA acrediten integritat i coherència dels artefactes preparats: no són
signatures, aprovació humana ni prova d'un original/PDF o de contingut fiscal.
`ready_for_import`, elegibilitat, reconciliació històrica i aplicació es
mantenen falses; no s'infereixen `mode`/`reason` ni s'omple `evidence`.

## Ús ordenat fora de les BD

Després de preparar material/CSV amb el pin i la implementació vigents:

```sh
python3 scripts/migration/4bd-2026-10-29/prepare_uc011_rectification_handoff.py \
  --material-dir /privat/preparat/uc011_material_handoff \
  --technical-dir /privat/preparat/uc011_review_csv \
  --owner-checkout /privat/uc011-126b-revisat \
  --owner-ref 126b54e3f1051af3ef550e44be46d2d2eb60da3c \
  --out-private /privat/uc011-r-handoff-nou
```

El descriptor indica com invocar el builder Python existent i, després, el
preview PHP existent. La sortida del preview conté IDs d'origen: redirigir-la
a un fitxer privat. El preparador general pot compondre aquest pas de
preparació; no executa cap de les comandes propietàries. Una entrada antiga
sense provenance completa es torna a preparar, no s'adopta manualment.

## Proves executades localment

Font propietària 126b exacta; 29/10/2026. Sense BD real, activació o xarxa del
contenidor PHP. Les proves no acrediten el paquet complet ni el hosting.

| Prova | Resultat executat | SHA256 del log privat |
| --- | --- | --- |
| Helpers de material i handoff R | 40 PASS: 21 material +19 projecció/guards | `203f5c3ae0b45925809c41176a0be5998a8580f477bccc579557a84dcd786ef9` |
| `test_build_uc011_r_review_bundle.py` del propietari | 10 PASS | `375fe17998e3a6a39e7b2dff29bcc6e4bc212502c673d59e94afa8a3c7b27550` |
| PHP8.4 propietari, Docker `--network=none` | 69 PASS: readiness 17, inspector amb PDO simulat 14, retorns PDO falsos 18, candidats R 20 | `e68fbe7f4a4976bd4b6e14e6f91cd7aaf8a0bfe938bc218492cbf00070697148` |
| Material sintètic → nou handoff → builder propietari → preview propietari | 2 factures, 1 R, 1 origen; 1 candidat en revisió; importació falsa i mode/reason nuls | `ccd589b08c433254a00bc14829c327732c1462c52bd0c89e0aaafbf37533bd40` |

Les 19 proves noves inclouen duplicats d'ID/UUID, LEFT JOIN orfe, SHA absent o
alterat, pins/codi divergents, canvi d'identitat legacy amb SHA renovat,
gates alterats, paths i symlinks, substitució del directori durant escriptura,
inputs canviants, exclusions A/R i límits. Les proves PDO utilitzen dobles
sintètics; no exerceixen un importador amb una BD real.

### Preparació completa i preview privat dels snapshots aportats

El preparador general s'ha executat de nou amb els sis dumps, política explícita
`preserve-legacy` i perfil126b. Ha preparat64.472 factures,436 R i63.977 orígens
SIF, sense duplicats d'ID/UUID ni orígens UUID sense parella observats en aquesta
projecció. Això no acredita que totes les dades materials siguin correctes.

S'han invocat explícitament el builder Python i el preview PHP del propietari
sobre aquests CSV, fora del preparador i sense BD/xarxa. El preview ha retornat
les 436 R en una sola pàgina, `has_more=false` i `pagination_safe=true`:

| Estat retornat pel classificador propietari | Files |
| --- | ---: |
| `ALREADY_LINKED_BY_SOURCE_ID` |143 |
| `ISSUER_IDENTITY_MISSING_REVIEW` |1 |
| `MULTIPLE_ORIGINAL_CANDIDATES` |17 |
| `SINGLE_ORIGINAL_CANDIDATE_REVIEW` |275 |

Totes les 436 mantenen `mode=null`, `reason=null` i `import_authorized=false`.
Una coincidència per SOURCE_ID no certifica un original material verificat.
Inputs,32 fitxers propietaris i SHA del bundle es revaliden després del preview.
L'agregat privat final té SHA256
`50e085bc212ee1215c5c8df3994cd08a798d74bbfec4bd0037737ea3936492bc`.

**Límit d'entorn observat:** el primer preview amb PHP128MiB ha fallat per
memòria a `json_decode`; no es registra com PASS. La repetició ha passat amb
`php -d memory_limit=512M` en un contenidor limitat a 1 GiB, sense xarxa. Aquesta
opció s'ha aplicat només al procés de prova, sense modificar el codi propietari
o configuració de hosting. La pàgina de500 no redueix la memòria de decodificar
el bundle complet. Capacitat i límits del hosting continuen per acreditar.

No s'han executat migracions o importacions històriques a les BD reals,
`HistoricalInvoiceMigrationServiceTest` amb MySQL, reconstrucció d'originals,
conciliació fiscal ni E2E WEB/SIF. Originals materials, política D, dates,
claims aplicats i coherència del conjunt resten al propietari i a l'aplicació
controlada posterior del [procediment consolidat](MIGRACIO-PROCEDIMENT-CONSOLIDAT-2026-10-29.md).

## Preview privat sobre els snapshots complets, preparació r2

Després de la preparació completa r2 s'han executat manualment el builder R
Python i el preview PHP del propietari 126b. El preparador general no els
invoca. S'han consumit 64.472 factures originals A/R i 63.977 files d'origen
SIF; el classificador ha examinat i retornat les 436 R en una pàgina segura,
sense més pàgines pendents.

| Estat tècnic propietari | Recompte |
| --- | ---: |
| `ALREADY_LINKED_BY_SOURCE_ID` |143 |
| `ISSUER_IDENTITY_MISSING_REVIEW` |1 |
| `MULTIPLE_ORIGINAL_CANDIDATES` |17 |
| `SINGLE_ORIGINAL_CANDIDATE_REVIEW` |275 |
| Total |436 |

En totes 436, `mode` i `reason` són NULL i `import_authorized=false`.
`ready_for_import=false`, `historical_reconciliation_complete=false` i
`application_allowed=false` es mantenen. Un únic candidat o una relació per
ID d'origen no acrediten la identitat fiscal ni el contingut de l'original.
No s'ha importat ni modificat cap factura, cobrament, registre AEAT o hash
fiscal; no s'ha obert cap connexió a les BD.

En aquesta projecció concreta hi ha zero duplicats d'ID legacy i d'UUID SIF,
zero relacions d'origen sense UUID de factura coincident i zero exclusions
de tipus diferents d'A/R. Aquests zeros descriuen aquest handoff; no són un
postflight general de FK ni conciliació material del conjunt. La unió manté
la política de bytes exactes d'UUID i preservació de duplicats/orfes.

El primer preview de r1 amb el límit PHP per defecte 128 MiB **va fallar** per
memòria esgotada durant `json_decode`; no es comptabilitza com PASS. La
reexecució explícita amb `php -d memory_limit=512M`, en un contenidor PHP8.4
limitat a 1 GiB i `--network=none`, va passar. El mateix assaig 512M s'ha repetit
correctament amb r2. El límit 64 MiB del fitxer JSON del propietari no equival
a la memòria necessària per descodificar-lo en arrays PHP. Per reproduir
aquest conjunt complet cal aplicar l'override 512M a la comanda de preview
del descriptor; aquest paràmetre no canvia la política d'importació.

Abans i després del builder/preview r2 s'han revalidat els SHA de 720 fitxers:
membres materials, quatre CSV tècnics, reports, implementacions, 32 fonts
propietàries i l'autoload exacte de la mateixa ref. Els dos CSV propietaris
i el JSON produït són idèntics byte a byte als de r1; els quatre recomptes
també coincideixen. Aquest assaig manual comprova els artefactes preparats i
els pins originals del report final. No torna a llegir ni recalcular el SHA
dels dumps originals: aquesta comprovació correspon al preparador complet.

| Evidència privada r2 | SHA256 |
| --- | --- |
| `aggregate-evidence.json` del preview propietari | `425343e83b51eb20042b107fe7e2ee8654e005669b2134375b575e5b499d18fc` |
| `preparation_report.json` complet | `ca417f7d1cd51641914755825aca6ab66df5697b1d9719176fb64bf0b6a07f58` |
| `handoff-report.json` R | `1f15e8dbfe1044bf58b651c73f6d021cf6e56ddea5b03623c6cdfdcc55f2f5ec` |
| JSON produït pel builder propietari | `dd290a99a6e9da5506d1b45989e6ed4a0d3a21503adab121e515ba32ca099df8` |
| Preview propietari 512M | `18a7ba0a1e2a5febdaedf7afc4297850043cde072893cd8e10d2aa3cb0380e4a` |

El JSON complet, IDs de candidats, CSV, logs i snapshots romanen fora de
Git. Només es publica aquest agregat sense identificadors personals. La
prova és local i offline sobre els snapshots aportats; no acredita l'estat
actual del hosting, aplicació de claims, originals aprovats o elegibilitat
de les 436 rectificatives.
