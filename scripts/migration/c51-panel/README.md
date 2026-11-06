# Adaptador d’invocació C51 per a panell PHP

Codi auxiliar de #1410. No és un migrador nou ni una còpia de MigrationRunner. La distribució generada s’afegeix al paquet privat complet; els originals i runtime no es desen aquí.

Generació des d’aquesta carpeta, amb Python >=3.11 i Bash per comprovar la sintaxi:

```
python3 build.py /ruta/GUIA-EXECUCIO-C51.md /ruta/pymysql-1.1.2-py3-none-any.whl
```

La guia ha de ser la còpia literal del document GUIA-EXECUCIO-C51-LLIURAMENT-DIRECTE-2026-11-06.md publicat a 05e1aecf3c9904a48d932c19325c0d77241c2215. SHA i dependència fixats a dependency-lock.json. El wheel oficial és un input temporal; no es versiona. El build verifica SHA, extreu dependència, transforma explícitament els 32 blocs revisats en 38 fases, comprova Bash i vincula helpers/steps/vendor amb hashes. Genera les entrades PHP; no canvia el runtime fiscal. No accedeix a BD.

Proves sintètiques: `C51_TEST_PHP=/ruta/php python3 tests/test_adapter.py`. No requereixen mysql ni creds; els importadors de les proves són substituts explícits sense SQL. El test natiu PDO s’acredita separadament al dossier. Per executar les proves, PHP ha de tenir les funcions estàndard de processos i l’extensió hash.

La plantilla de config, engine, helpers, guia i diagnòstics són font. Entrades, scripts de fase, manifest i vendor són productes del build i queden fora de Git. Els rebuts, dumps, credencials i paquets generats també queden fora. La distribució es lliura per l’espai privat ja autoritzat. Mai publiquis el config efectiu.

## Càpsula reduïda per al preflight SIF del prefix90 (issue #1604)

`prepare_readonly_sif_review.py` empaqueta les fonts **traçables d'un únic commit**
sense les dades privades del transport complet. Inclou `sif/src/`,
`sif/database/`, el punt d'entrada canònic i, obligatòriament,
`scripts/migration/structure-2026-10-29/sif_dev/pending_baseline.json`
amb SHA-256 `c71011cdf859077aa965232a55d9999e8e6c08fd62cb87078dd1f1d7869a76f5`.
L'omissió d'aquesta dependència provocava `Dashboard25 original plan changed`.

Exemple amb **checkout net** i `sif_pending_plan.json` privat **fora del repositori**:

```shell
python3 scripts/migration/c51-panel/prepare_readonly_sif_review.py \
  --checkout /ruta/checkout-c51-revisat \
  --reviewed-plan /ruta/privada/sif_pending_plan.json \
  --expected-plan-sha256 SHA256_EXACTE_DEL_PLA \
  --expected-source-commit SHA40_DEL_COMMIT_REVISAT \
  --out-private-zip /ruta/privada/c51-review-sif-v5.zip
```

El generador comprova el commit, l'absència de canvis locals en les fonts, els
149 SQL i els 91 SHA del pla, el fitxer auxiliar immutable i tots els fitxers
empaquetats. Cap fitxer `sif_pending_plan.json` no es publica a Git.

Aquesta càpsula és únicament per a **revisió de només lectura**. El codi de
correcció posterior al build original **no hereta** l'homologació immutable del
runtime C51 `1ab5b649...`, ni qualifica el paquet privat de les quatre BD.
No cridar `--execute`, no construir permisos aprovats ficticis, no tocar
`sif_schema_migration`, no substituir el SIF desplegat ni considerar
superada l'acceptació del MySQL real pel fet de passar els tests sense BD.

Test de regressió sense connexió MySQL:
`php sif/tests/run-dashboard-dev-preview-authority-no-db.php`.
L'autoritat es passa només als guards del *prefix* explícit, no al migrador
ordinari; l'entorn PROD i DEV sense autoritat continuen bloquejats.
