# UC-011 — Conciliació íntegra de R amb originals múltiples (29/10/2026)

**Abast d'aquest lot:** reconèixer i preservar totes les relacions originals de les rectificatives històriques **sense nova emissió ni reassignació fiscal**. Branca propietària PR #870. `main@bb95be488c51ab96be01252af434f083fad696b6`, #870 inici `cfb5adfa178017e00685418dac857d39f7bbca6c`, #1410 actual observada `c3e6f49816bc320294b41c1280553af3bb5d1b21`.

## Defectes reals corregits

- **Contracte incomplet de l'export de R:** la consulta `sif_relations_csv_readonly.sql` només retorna SOURCE_ID/UUID; el classificador requereix també `NUM_VISIBLE`, sèrie i els tres estats fiscals de la factura SIF. Afegits els SELECT de GESTIO i SIF amb JOIN real sobre UUID, sense dades personals.
- **Candidata original no verificada:** ara un parent amb classe no `HISTORICAL/NO_VERIFACTU/MIGRACIO`, sèrie diferent A/D, tokens de relació no canònics, UUID duplicat/orfe o D d'arxiu sense auditoria externa queda en `REVIEW`; no es presenta com una A apta per importar.
- **Paginació amb ID duplicat:** reproduït amb dues R `SOURCE_ID=1` i `limit=1`: primer lot retornava 1, el segon saltava l'altra fila ID1. Corregit amb `pagination_safe=false`, `next_after_id=null`, `pagination_issue=INVALID_OR_DUPLICATE_R_SOURCE_ID` quan qualsevol ID R és buit, invàlid o duplicat. No es descarta cap fila silenciosament.
- **Rectificatives ja existents no sempre 1:1:** `factura_rectificacio` té **145 relacions però només 143 UUID de R**. S'han detectat dos documents amb dues originals cadascun. El classificador opcional compara ara **totes** les relacions per UUID de R, verifica parents i separa `LINKED_R_MULTIPLE_ORIGINALS_REVIEW`, `LINKED_R_ORPHAN_OR_SELF_PARENT_REVIEW`, `LINKED_R_MODE_INCONSISTENT_REVIEW`, `LINKED_R_D_ARCHIVE_PARENT_REVIEW`, duplicats i absències, sense modificar-les.

## Relacions existents que cal preservar

| R històrica | ID d'origen | Originals SIF existents | Estat |
|---|---:|---|---|
| `R2022/36` | 49947 | `A2022/1464` (46827), `A2022/1465` (46828) | 2 relacions `DIFERENCIES`, no eliminar-ne cap |
| `R2026/21` | 62506 | `A2025/3183` (62012), `A2025/3192` (62022) | 2 relacions `DIFERENCIES`, no eliminar-ne cap |

La vinculació **ja existeix al SIF**. No és una invitació a emetre/reemetre les R, ni a canviar les originals. El writer UC-011 actual per a **noves R** continua exigint evidència d'una original i un mode per document; qualsevol nova R multi-original necessita contracte explícit de revisió fiscal i prova transaccional pròpia. No s'ha estès automàticament el writer.

## Pipeline executable read-only incorporat

1. GESTIO: `gestio/database/diagnostics/2026_10_29_uc011_r_candidate_sources_readonly.sql` → CSV UTF-8 privat amb `id,tipus,entitat,factura_relacionada,num`. No confondre `factura_relacionada` amb vincle fiscal individual.
2. SIF: `sif/database/diagnostics/2026_10_29_uc011_r_candidate_originals_readonly.sql` → CSV privat amb `SOURCE_ID, UUID_FACTURA, NUM_VISIBLE, TIPUS_SERIE, ESTAT_FACTURA, ESTAT_AEAT, SOURCE_CHANNEL`, conservant relacions sense target amb LEFT JOIN.
3. SIF: `sif/database/diagnostics/2026_10_29_uc011_r_existing_lineage_readonly.sql` → CSV privat amb **totes** les files de `factura_rectificacio`.
4. Reutilitzar `read_csv` i `digest` del generador existent, sense ETL alternatiu ni facturador paral·lel. Exemple (rutes privades; fitxers fora del repositori i de DocumentRoot):

```sh
python3 scripts/migration/build_uc011_r_review_bundle.py \
  --legacy-csv=/private/invoices.csv \
  --sif-origins-csv=/private/sif_origins.csv \
  --sif-rectifications-csv=/private/sif_rectifications.csv \
  --out-private=/private/uc011-r-review.json --confirm-private-output

php sif/scripts/preview-uc011-rectification-candidates.php \
  /private/uc011-r-review.json --after-id=0 --limit=100
```

Repetir el CLI amb el `next_after_id` retornat **només si `pagination_safe=true`**. Si no s'aporta el tercer CSV, `existing_lineage_checked=false`: no afirmar revisió completa de les originals ja importades. El paquet privat és 0600, no sobreescriu sense control i no incorpora noms/NIF, dades bancàries ni moviments. Mai posar dades reals a GitHub.

## Resultat concret del dump 28/10 (no LIVE, no tall atòmic inter-BD)

| Indicador | Recompte |
|---|---:|
| `gestio.factures` originals | 64.472 |
| Orígens `HISTORIC_WEB_FACTURES` SIF | 63.977 |
| `factura_rectificacio` files SIF | 145 |
| R originals GESTIO | **436** |
| R vinculades per SOURCE_ID/UUID | **143** |
| D'aquestes, amb una original | 141 |
| D'aquestes, amb múltiples originals | **2** |
| R sense vincle SIF | **293** |
| — Una A candidata pel grup/emissor | 275 |
| — Diverses A candidates | 17 |
| — Emissor de R buit | 1 |
| Relacions rectificatives orfes del seu SOURCE_ID | **0** |

Totes les 145 files SIF existents tenen mode `DIFERENCIES`, però **cap de les 293 R pendents rep mode o motiu per inferència**. Les 143 R tècnicament vinculades tampoc no acrediten custòdia material del PDF antic.

## Validacions reals d'aquest lot

- **12/12 Python unittest PASS** sobre el blob exacte del nou generador i de la regressió GitHub, incloent dos parents diferents, privadesa, CSV incomplet, symlink i 0600.
- **18/18 proves PHP locals** de classificació/aliases/paginació, amb SHA exacta del classificador GitHub; **9/9 proves PHP addicionals** dels casos de lineage, motiu, modes, duplicats i orfes. Les bateries PHP són una prova local independent; les regressions equivalents s'han versionat al runner `run-uc011-rectification-candidates-no-db.php`, però no es dóna per executat el runner complet amb el checkout GitHub.
- **5 pàgines reals de 100** al CLI exactament versionat, 436 IDs únics, zero omissions i `ready_for_import=false`. Pipeline amb CSV→JSON→CLI sobre **64.472 + 63.977 + 145** files, sense escriptures a bases de dades.
- Del motor econòmic preexistent, reexecutades **21/21 + 10/10** proves no-DB sobre el ZIP de components originals i verificats amb blobs GitHub: no acredita saldos exigibles ni banca.

**No executat:** cap suite MySQL8, concurrència, importació de R real, ledger/backfill #1410, email/AEAT/PDF, producció/PRE, cap merge. El resultat no és GO fiscal.

## Coordinació #1410

La #1410 ha avançat a `c3e6f498...` i documenta el perfil de propietari `90b2a1e...`. És un snapshot **anterior** a aquest classificador. No canviar els pins sense confirmar fonts SHA i reexecutar proves; els fragments de claims/DDL continuen propietat de #1410 i de `MigrationRunner`. Les 143 R ja importades i els 17 àlies D aprovats no s'han de comptar com a noves factures.

**Estat:** classificador i export privats IMPLEMENTATS, proves locals/dumps contrastats, migració fiscal NO EXECUTADA, material R pendent revisió.
