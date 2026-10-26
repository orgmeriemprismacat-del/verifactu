# Revisió de regressions de les UC en curs — 26/10/2026

**Actualització vigent:** [26 correccions més: idempotència d'intents, callbacks i fixtures USOC](continuacio-intents/README.md). **3.271 PASS / 93 FAIL**, cap fallada nova; 176 correccions acumulades a #1338.

**Fotografia anterior:** [25 correccions: aprovació i confirmació de rectificatives, CLI i projeccions](continuacio-rectificacio/README.md), 3.244 PASS / 119 FAIL.

**Fotografia anterior:** [58 correccions: compensacions, Redsys, cancel·lacions i proves de rebuts](continuacio-rebuts/README.md), 3.217 PASS / 144 FAIL.

**Fotografia anterior:** [37 correccions: CLI, payloads, evidència UC010 i proves UC008](continuacio-cli/README.md), 3.158 PASS / 202 FAIL. El cos següent conserva la primera fotografia d'aquest dossier.

**Traçabilitat:** EXEC-REGRESSIONS-EN-CURS-2026-10-26-01.

La responsable indica «doncs fes-ho» a la proposta de revisar les UC encara en
desenvolupament, corregir problemes aïllats de proves/infraestructura i contrastar
les dependències amb les branques propietàries.

**270 casos inicials classificats en 23 fronts / 109 fitxers o errors de càrrega.
30 fallades corregides, zero de noves en el mateix entorn.**
La suite candidata final retorna **3.119 PASS / 239 FAIL, exit 1**.
El triatge complet no acredita una auditoria funcional acabada dels 23 fronts.

## Què s'ha corregit

| Correcció | Casos abans FAIL ara PASS |
| --- | ---: |
| UC019: fixture WEB aïllat i inspector de serialització compatible amb metadades MySQL8.4 | 14 |
| UC106: taula d'inscripcions descartable compatible amb la consulta real i esquema complet | 7 |
| Revocació d'enllaç: doble PDO amb metadades explícites del ledger escolar opcional | 3 |
| Receptor GRUP: les proves negatives ara alteren realment ID i NIF | 2 |
| Literals PHP de proves UI UC010 i preflight PACK sense interpolació de variables | 2 |
| Paginació d'incidències: request_id del context autenticat de prova | 1 |
| Secrets runtime: fixture privat DEV complet sense heretar lectors TEST | 1 |

L'únic fitxer de producció modificat és
`sif/src/Database/UsocValidationSerializationSchemaInspector.php`.
MySQL8.4 retorna `GENERATION_EXPRESSION` amb cometes escapades, mentre que
`SHOW CREATE TABLE` presenta la mateixa expressió sense l'escapament.
L'inspector rebutjava l'esquema correctament migrat. Ara normalitza aquesta
presentació abans de comparar **l'expressió completa i exacta**.
Es mantenen columna STORED GENERATED, estat REQUESTED, clau ID_INSC i índex
únic d'una sola columna. No es modifica cap migració ni la regla de decisió.

La [regressió abans del canvi](schema-before.log) reprodueix el rebuig.
La [política després](schema-after.log) conserva els casos negatius i rebutja
l'estat incorrecte encara que les cometes estiguin escapades.
La [metadada nativa](mysql-schema-proof.json) mostra els cinc checks correctes.
Una prova MySQL nova comprova que dues decisions REQUESTED per la mateixa
inscripció donen duplicate key 1062, i que després de COMMITTED se'n pot crear
una altra. Les proves de dos actors, reintent, drift i dues connexions passen.

El guard de fixture WEB nou és separat del guard de reset fiscal:
`sif_legacy_test*` no passa a ser un destí admès per reinicialitzar el nucli
SIF. Dos nous mètodes de prova cobreixen noms/entorns/hosts rebutjats i la
separació. El tauler de fons, les factures i les matrícules de negoci no es
modifiquen per acomodar cap fixture.

## Comparació completa i reproduïble

| Execució | PASS | FAIL |
| --- | ---: | ---: |
| Fotografia històrica #1337 | 3.085 | 270 |
| Pare #1337 reexecutat amb el mateix entorn final | 3.086 | 269 |
| Candidata final | 3.119 | 239 |
| Selecció focal al pare | 50 | 40 |
| Selecció focal candidata | 83 | 10 |

Pare exacte `7dda753456ca73db6a1325c0f7aeda84f31ec87e` en un worktree separat,
**sense overlay ni canvi de codi**. PHP8.4.27 i dues instàncies MySQL8.4.13
independents: mateixes tres bases sintètiques, mateixos defaults de servidor
i esquema `utf8mb4_unicode_ci`, mateix runner aïllat.

El cas UC010 de concurrència que abans fallava amb barreja de col·lacions
passa també al pare en aquest entorn. Es conserva com a **SENSIBLE_ENTORN**,
separat de les 30 reparacions de codi/fixtures. No s'ha corregit ni qualificat
la política de versions a partir d'aquest PASS.

Comparació de noms exactes: **30 FAIL→PASS, tres mètodes nous PASS, cap nou
FAIL ni cas eliminat**. Ambdues suites globals continuen en exit 1.
Les 239 fallades restants continuen fallant; no s'han exclòs tests del runner.

- [Comparació i cada cas individual](review.json).
- [Suite pare completa](baseline-full.log) i [suite candidata completa](full-final.log).
- [Selecció pare](baseline-selected.log) i [selecció final](final-selected.log).
- [Política UC019: 16 PASS](schema-after.log); [frontera de credencials: 21 PASS](credential-guards.log).
- [Sintaxi de 12 PHP: PASS](lint.log); [manifest SHA256 de fonts](source-manifest.json).
- [Entorn pare](baseline-mysql-environment.log) i [entorn candidat](candidate-mysql-environment.log).
- [Ordres](commands.txt), [selecció](selected.json) i [helper executat](run-selected.php.txt).

## Pendents i ordre de treball

La [matriu completa](matriu.md) associa els 270 casos inicials amb ubicació de
prova, UC relacionades, prioritat, dependència i acció. `review.json` diferencia
RESOLT / PENDENT / SENSIBLE_ENTORN i el nivell de revisió. Els 239 pendents són
triatge i hipòtesis de diagnòstic; no se'ls atribueix un defecte definitiu sense
reproducció específica.

| Front pendent | Casos | Pas següent |
| --- | ---: | --- |
| Canvi de curs UC013/006/071 | 45 | Reconciliar mètodes/paths i els deltes de [#826](https://github.com/orgmeriemprismacat-del/verifactu/issues/826). |
| Correcció fiscal UC005/074/075/076 | 43 | Contrastar aprovació, font i consumidors amb [#1316](https://github.com/orgmeriemprismacat-del/verifactu/pull/1316). |
| Cobrament/fraccions UC002/023/047/058 | 22 | Rebut original, canal i assignacions segons la candidata conjunta [#1331](https://github.com/orgmeriemprismacat-del/verifactu/pull/1331). |
| PACK UC015 | 20 | Confirmació fiscal i cobertura amb [#1311](https://github.com/orgmeriemprismacat-del/verifactu/pull/1311). |
| GRUP UC016 | 16 | Productor/projecció i contractes de lector amb [#1099](https://github.com/orgmeriemprismacat-del/verifactu/pull/1099). |
| Altres fronts de la matriu | 93 | Acció concreta per grup; REGAL UC017/018 continua aparcat a [#837](https://github.com/orgmeriemprismacat-del/verifactu/pull/837). |

La [PR UC008 #1336](https://github.com/orgmeriemprismacat-del/verifactu/pull/1336)
ja conté les correccions de namespace PDO i nom de taula, més request_id en
altres fixtures. Se n'ha contrastat el diff, sense copiar ni substituir el seu
lifecycle en aquesta branca. Cinc casos pendents queden vinculats a aquella
integració. Les afirmacions de proves d'una PR oberta són informació d'aquella
PR, no execucions natives d'aquest increment.

[Metadades d'owners contrastades](owner-pr-metadata.json) i
[índex de referències](owner-reference-index.json). Les referències poden ser
antecedents integrats o fonts superades: #987 està tancada sense merge i té
successora #1004, integrada. No es pressuposa que totes siguin PR actives.
No s'han modificat les branques propietàries ni enviat missatges als seus autors.

## Estat

Branca `fix/remaining-suite-review-20261026` sobre #1337, que al seu torn depèn
de #1329 UC044. Publicada a la PR esborrany
[#1338](https://github.com/orgmeriemprismacat-del/verifactu/pull/1338) per revisió separada; sense absorbir les
integradores GRUP/PACK ni les PR fiscals en curs.

S'aplica el contracte existent
[DEC-UC019-SECRETARIA-DEV-2026-10-16-01](../../../00-control/01-governanca/DEC-UC019-SECRETARIA-DEV-2026-10-16-01.md).
No s'ha canviat cap decisió funcional/fiscal ni relaxat un guard per fer passar
la suite. `original/`, `codi-drive/` i el worktree de feina UC074 es conserven.

**DOCUMENTAT / IMPLEMENTAT EN CANDIDATA / PROVAT LOCALMENT.**
**VERIFICAT AL HOSTING: NO. DESPLEGAT: NO.**
Sense merge, DDL operativa, activació, enviament de correus ni accés a dades o
serveis bancaris/AEAT reals. GitHub Actions no acredita aquests resultats locals.
