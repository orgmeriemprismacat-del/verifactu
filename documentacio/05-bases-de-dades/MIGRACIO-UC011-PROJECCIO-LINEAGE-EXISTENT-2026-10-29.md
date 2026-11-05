# UC011: projecció privada de totes les relacions rectificatives existents

Implementació de l'[acord13](../../00-control/01-governanca/EXEC-MIGRACIO-DDL-POBLAT-I-HISTORIC-ADMIN-2026-10-29-13.md),
dins #1410. El helper
`scripts/migration/4bd-2026-10-29/prepare_uc011_existing_lineage_projection.py`
prepara el CSV tècnic que ja defineix el propietari UC011 per a
`factura_rectificacio`. Preserva totes les files i les multiplicitats.

La preparació queda separada de la selecció o execució d'un consumidor.
El perfil 126b i el seu descriptor de dos CSV conserven el seu contracte.
La [revisió del contracte de lineage](MIGRACIO-UC011-REVISIO-LINEAGE-CONTRACTE-2026-10-29.md)
acredita el canvi de representació de `candidate` del consumidor posterior;
la preparació d'aquest fitxer no l'adopta ni el corregeix.

## Reutilització i contracte

L'API és `prepare(sif_snapshot_path, out_private) -> manifest`.

| Peça existent | Ús en aquest helper |
| --- | --- |
| `sif_snapshot.open_sql` | Llegeix SQL UTF-8 o un ZIP d'un únic SQL sense extreure'l |
| `build_table_migration_plan.inventory` | Comprova CREATE físic i rebutja CREATE duplicat amb el parser existent |
| `reconcile_current_references._require_columns` | Comprova les quatre columnes al CREATE i a totes les capçaleres INSERT |
| `generate_private_commercial_delta.stream_dump_rows` | Llegeix totes les files de la taula amb la gramàtica existent |
| `nonfiscal_batch_runner.decode_sql` | Descodifica els quatre literals sense inferir relacions, modes o motius |
| `private_io` i guards de fitxer/directori | Exigeixen output privat nou, sense sobreescriptura, amb 0600/0700 |

El contracte de camps prové del builder R i del diagnòstic SELECT-only de
la ref propietària `dd905b3f04d3baa5ed69561690adacf43d93ff2b`. Els seus bytes
continuen iguals a la ref observada `35a99ab9f570690cf3efe928e8e7815c5bb7861f`.
El manifest en registra paths, refs i SHA com a contracte de columnes
revisat. No carrega ni executa aquestes fonts propietàries.

Els camps són exactament `UUID_FACTURA_RECTIFICATIVA`,
`UUID_FACTURA_RECTIFICADA`, `MODE_RECTIFICACIO`, `MOTIU`. Cada fila original
produeix una fila CSV, encara que repeteixi UUID de R, parent o contingut.
Les parelles repetides i les multiplicitats es compten i queden en REVIEW;
cap hash o diccionari substitueix files per l'última coincidència.

## Paquet privat i guards

El directori nou conté tres fitxers:

- `sif-rectifications.csv`: quatre columnes compatibles amb el builder R
  propietari. Es conserven ordre, majúscules, espais, modes i motius.
- `source-literals.jsonl`: ordinal i quatre literals SQL originals per fila.
  Preserva la diferència entre NULL i cadena buida, que el CSV del contracte
  propietari representa com a cadena buida. També conserva els escapes originals.
- `manifest.json`: SHA de font/codi/artefactes, cobertura de columnes,
  recomptes, límits, referència del contracte i gates tancats.

`MOTIU` és text privat i pot contenir dades personals. CSV i JSONL han de
quedar fora de Git i de DocumentRoot. Els agregats públics només contenen
recomptes, booleans, noms de camps i SHA; no publiquen UUID o valors de motiu.

La font ha de coincidir amb un fingerprint SIF acceptat al manifest canònic,
amb un pin propi per a cada lliurament SQL/ZIP. Es comproven identitat del
fitxer i SHA de font, helper, mòduls reutilitzats i pins abans i després de
llegir i escriure. Rutes amb symlinks, deriva, sortides existents o dins del
checkout es rebutgen. Les escriptures s'ancoren al descriptor del directori
creat; substituir-ne la ruta no redirigeix fitxers a un altre directori.

Límits: 120.000 files i 100 MiB per artefacte de dades, sense truncar. Una
taula creada buida produeix capçaleres i recompte zero amb revisió explícita;
DDL absent o INSERT incomplet no es tracten com absència de files.

`consumer_selected_for_this_handoff=false` i `owner_code_invoked=false`.
El camp `selected_consumer_supports_third_csv=false` està qualificat només
al descriptor 126b conegut; no atribueix capacitats a altres refs.
`ready_for_import`, elegibilitat, aplicació, aprovació dels vincles existents,
reconciliació històrica i generació de payload fiscal continuen falses.

## Ús offline

```sh
python3 scripts/migration/4bd-2026-10-29/prepare_uc011_existing_lineage_projection.py \
  --sif-snapshot /privat/sif-pinada.sql \
  --out-private /privat/uc011-lineage-nou
```

El preparador general pot compondre aquesta API després de validar la font.
Els quatre CSV històrics i el descriptor 126b continuen independents. El nou
helper no invoca el builder, el preview, un reconciliador fiscal o el writer.

## Proves executades

18 proves pures PASS cobreixen SQL/ZIP, pins alternatius, cobertura
CREATE/INSERT, CREATE duplicat, inputs malformats, NULL i buit, modes i text
exactes, files repetides, multiplicitats, privadesa, no-overwrite, symlinks,
deriva de font/codi, substitució de directori i límits de recursos.

L'assaig real offline s'ha executat sobre el lliurament SQL SIF alternatiu
amb fingerprint propi acceptat. Resultat comptat pel parser:

| Indicador | Recompte |
| --- | ---: |
| Files d'origen / CSV / JSONL | 145 /145 /145 |
| UUID de R no buits diferents | 143 |
| R amb múltiples files de relació | 2 |
| Files extra de parella child/parent duplicada | 0 |
| Files extra exactament duplicades | 0 |
| NULL o cadenes buides en aquests quatre camps | 0 |

El CSV té el mateix SHA que la projecció privada documentada pel propietari.
La coincidència de bytes no aprova les relacions ni l'original material.
En aquest assaig no s'ha executat cap consumidor propietari, SQL o connexió
a les BD; no es verifica aquí cap parent orfe contra la taula `factura`.

| Evidència | SHA256 |
| --- | --- |
| Helper executat | `1c801a2fa105c0284701d586a512ed75feee129bc6c6d9e564de1951570c3428` |
| Log de les 18 proves pures | `c4f1bb98f6fb2d5fd965af989882f96cef44fc6491150c7e69b592b54cecc283` |
| Log agregat de l'assaig real offline | `8d6cef125409bd3a5fed4a32b10883963cf4b95f53b9d6472727e0871f5ebb41` |
| `manifest.json` privat real | `7cb63f4fd4af788909537a306a98b094ab7ab5137a0ed2f697d4a6726710c1a2` |
| CSV privat de 145 relacions | `86ef63e49293262b030a7de89d0c1a62ca209766365c0fef84b76b3f90fc39b2` |
| JSONL privat de literals originals | `8f77a396bd5dcccdc933a3c5b7a0342e8dbfbd1d9771f865e716707f36896a2e` |

El recompte 145 és un resultat d'aquest snapshot, no una constant de l'API.
Les 145 relacions segueixen sense aprovació d'importació. La selecció d'un
consumidor posterior, la revisió del seu contracte, evidència material,
prerequisits canònics i aplicació controlada queden al procediment general
i als propietaris corresponents. Aquesta preparació no crea factures,
cobraments, registres AEAT, hashes fiscals o entrades al ledger.
