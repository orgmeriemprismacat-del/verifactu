# Conciliació de la còpia administrativa de factures històriques

Continuació de #1410 segons l'[acord13](../../00-control/01-governanca/EXEC-MIGRACIO-DDL-POBLAT-I-HISTORIC-ADMIN-2026-10-29-13.md).
**DOCUMENTAT / IMPLEMENTAT / PROVAT localment.** Cap SQL, connexió a les BD
reals, modificació de factures, importació, activació o desplegament.
La implementació fiscal UC011 continua sent de la PR #870.

## Eines existents i buit concret

La separació aprovada conserva les factures llegades a GESTIO. El guard INTRA
llegeix `factura_relacionada` de `factures` amb `ConnexioGestio`, i les matrícules
amb `ConnexioWeb`. Que el material UC011 provingui de l'original no acredita
la còpia administrativa `gestio_dev.factures` pels 24 camps originals.

| Existent | Límit | Composició afegida |
| --- | --- | --- |
| `generate_private_commercial_delta.build()` | Compta factures però fa `UC011_REVIEW_ONLY` abans de comparar-les | Només reutilitzar helpers purs de parseig, PK i comparació |
| `reconcile_current_copy_targets.py` | Exclou `gestio_dev.factures` de les projeccions copiables | Report separat sense modificar l'exclusió o autoritzar còpia |
| `prepare_uc011_material_handoff.INVOICE_COLUMNS` | Preserva 24 camps per al propietari, sense comparar aquest destí | Reutilitzar el contracte i la PK `id` del mapa verificat |
| Conciliació UC011 per SOURCE_ID/UUID | Identitat llegat→SIF, no mirall administratiu complet | Cap substitució, classificador o writer fiscal nou |
| Copiador PHP antic | Exigeix destí buit i verifica recomptes | No s'invoca sobre el destí poblat ni es força com a conciliador |

[`reconcile_administrative_invoice_history.py`](../../scripts/migration/4bd-2026-10-29/reconcile_administrative_invoice_history.py)
no crida `commercial.build()`, no buida `UC011_REVIEW_ONLY`, no amplia allowlists
i no produeix SQL corrector. La regla existent és `PRESERVE_EXISTING_READ_ONLY`.
Qualsevol còpia material dels absents continua sota el propietari UC011.

Fonts: [separació WEB/GESTIO/SIF](PROPOSTA-SEPARACIO-WEB-GESTIO-SIF-2026-10-11.md),
[classificació vigent](../../00-control/01-governanca/EXEC-MIGRACIO-CLASSIFICACIO-FONTS-2026-10-29-03.md)
i [routing dels consumidors](MIGRACIO-CONSUMIDORS-GESTIO-WEB-2026-10-29.md).
La frase històrica «la còpia administrativa existent es conserva completa»
expressa una regla de preservació; no prova que ja sigui completa o igual.

## Comparació i controls

API: `reconcile(original, target, expected_target_sha256, out_private)`.
Exigeix el SHA aprovat de l'original i un SHA extern explícit de l'export destí.
Inputs diferents, fora del checkout i sense symlinks. Es revaliden SHA,
identitat dels fitxers i codi abans/després. Un export nou no es reetiqueta
amb el pin inicial; frescor i identitat de servidor continuen sense acreditar.

CREATE i headers INSERT es contrasten amb les gramàtiques existents: taula
present una sola vegada, camps necessaris, noms no duplicats i cap header
incomplet. Un CREATE buit és diferent d'una taula absent. Aquesta cobertura
no prova que un export estructura-only inclogui totes les dades del servidor;
les absències comptades són respecte dels fitxers aportats.

`records_match` rep mapes de tipus buits: no accepta projeccions INT→TEXT,
arrodoniments, normalització d'espais, NULL, escapes o numeracions. Les PK
conserven els literals originals, sense certificar identitat/col·lació MySQL.
Les divergències són **EXACT_SQL_LITERAL_DIFFERENCE**, no prova de corrupció
o d'un import fiscal incorrecte. Un diagnòstic separat identifica literals
numèrics no citats amb igualtat Decimal exacta: mai float, mai rounding,
mai altera matching/divergent ni certifica la precisió emmagatzemada en FLOAT.

Els duplicats conserven tots els membres en grups ambigus, encara que siguin
idèntics. No hi ha «l'últim guanya» o parelles arbitràries. Les files amb PK
NULL queden en revisió sense clau; no es comparen com un mateix document.
Els balanços inclouen totes les files de tots dos costats.

`all_original_literals_match` només cobreix els originals i pot ser cert amb
files addicionals al destí. `raw_literal_one_to_one_mirror` exigeix una parella
per a totes les files de tots dos costats. Només comparen els 24 camps originals;
els camps addicionals del destí es declaren no comparats. Cap booleà acredita
originals/PDF, elegibilitat, precisió fiscal, esquema complet o hosting.

## Dos fitxers privats, sense autoritat de modificació

Carpeta nova `0700` fora del repositori; fitxers `0600` sense sobreescriure:

| Fitxer | Contingut |
| --- | --- |
| `administrative_invoice_history.json` | Agregats, pins, canvis de tipus base i inventari SHA/mida/comptatge del JSONL. `contains_personal_data=false` només descriu aquest JSON: cap PK, valor o digest individual |
| `administrative_invoice_history_review.jsonl` | PK per absents/només destí; només camps i literals divergents per mateixa PK; multiplicitats i literals diferents dels grups ambigus; ordinals per files sense PK |

El JSONL conté dades privades i **no es publica a Git, logs o stdout**.
Els casos absents només porten PK; el material complet ja existeix al paquet
original. Els literals són text JSON, mai instruccions SQL per executar.
L'ordre és determinista, sense triar autoritat entre origen i destí.

Es comprova readback del JSONL amb SHA, mida, comptatge i permisos; l'agregat
es compara amb els bytes exactes generats. Un tamper bloqueja el retorn.
Només es retira un receipt creat per aquest writer; un nom ocupat es conserva.
Un directori substituït es bloqueja sense seguir-lo: pot quedar evidència parcial
al directori reanomenat. No són signatures, aprovació humana o garantia
d'immutabilitat després del procés.

Límits explícits: un milió de files per costat i 128 MiB de JSONL; si se superen,
es bloqueja sense truncar. `review_required=true` sempre; aplicació, importació,
conciliació fiscal/històrica, esquema complet i cutover continuen desautoritzats.

## Assaig real amb els snapshots aportats

Python offline, 29/10/2026; cap postflight live o prova funcional del hosting.

| Recompte dels fitxers | Files |
| --- | ---: |
| Original `gestio.factures` |64.472 |
| Còpia administrativa `gestio_dev.factures` |64.407 |
| Coincidències exactes dels 24 camps |64.376 |
| Originals absents a l'export destí |65 |
| Mateixa PK amb literals diferents |31 |
| Només destí / duplicats / PK NULL |0 /0 /0 |

Les 31 files divergents tenen 36 camps diferents: `num`:17, `data_pagament`:5,
`forma_pagament`:4, `observacions`:3, `data`:2, `factura_relacionada`:2, `ordre`:2
i `import`:1. Cap d'aquelles 31 files queda explicada només pel diagnòstic
Decimal de literals. Això no decideix una correcció ni l'autoritat material.

`import` té tipus base FLOAT a l'original i DECIMAL al destí, separat en revisió:
no s'arrodoneix o modifica. L'inventari de tipus base no compara tota la
precisió, defaults, índexs, FK o restriccions del DDL.

El JSONL final té **96 casos i 12.199 bytes**: 65 absents i 31 divergents.
Cap factura s'ha completat, sobreescrit, reemès, importat al SIF o vinculat
automàticament amb UUID, grup, cobrament o registre fiscal.

## Proves i reproducció

**32 proves pures PASS, 0 omissions**, compilació de dos Python i assaig real
dels dos dumps. Balanços, duplicats/NULL, literals monetaris, Decimal exacte,
CREATE/INSERT, SHA/deriva, límits, permisos, JSONL privat, Unicode, tamper,
directori substituït, receipt ocupat i reproducció idèntica en carpetes noves.
No s'han executat proves SQL/BD per a aquest compositor offline.

La revisió independent va detectar el readback pendent de l'agregat i la
retirada d'un nom ocupat després de fallar O_EXCL. Ambdós estan corregits
i tenen regressions; veredicte final sense defectes bloquejants.

```sh
python3 scripts/migration/4bd-2026-10-29/reconcile_administrative_invoice_history.py \
  --legacy-gestio /privat/originals/gestio.sql \
  --gestio-dev /privat/exports/gestio-actual.sql \
  --gestio-dev-sha256 SHA256_REVISAT_DE_L_EXPORT \
  --out-private /privat/revisio-admin-factures-nova
```

Exit0 significa diagnòstic produït, sempre en revisió; no autoritza cap acció.
Exit2 bloqueja inputs/contractes/artefactes incompatibles. Stdout només conté
comptatges i estat. El preparador pot compondre l'API amb els hashes validats,
indicant explícitament el paper del snapshot inicial.

La conciliació material, eventual còpia dels absents i contrast amb les
factures fiscals continua sota UC011 i els seus gates. Aquest report no
s'incorpora als executors no fiscals ni resol les divergències observades.
