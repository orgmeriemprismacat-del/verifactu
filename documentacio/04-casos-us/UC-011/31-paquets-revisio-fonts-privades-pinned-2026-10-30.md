# UC-011 — Integritat dels paquets privats de revisió R i de destinació

**Data:** 30/10/2026. **Propietari:** PR #870, codi de partida `112b9a7aea3566f758e0aa8f3b72e45d0b45a657`. **Main observat:** `25d45eeb2ac412a3871e9df3c0c547c65ac31360`. **Interdependència estructural:** PR #1410, sense canvis en aquest lot.

## Defecte reproduït

Els dos generadors read-only `scripts/migration/build_uc011_target_review_bundle.py` i `scripts/migration/build_uc011_r_review_bundle.py` feien `Path.resolve()` abans de comprovar el perímetre privat. Un symlink situat en un **directori pare** del CSV podia quedar ocult després de la resolució. De la mateixa manera, una ruta de sortida accessible per un symlink sota el checkout podia redirigir-se a un destí privat i superar el control de la ruta original.

El processador també calculava `source_sha256` **després** de publicar el JSON. Si un CSV es modificava en plena lectura, es podia publicar un paquet amb bytes i un digest que no corresponien al mateix estat de font.

## Correcció sobre el codi propietari

- `build_uc011_target_review_bundle.py` centralitza les comprovacions `private_csv_source()` i `private_json_destination()` perquè el generador R comparteixi exactament el mateix contracte, sense introduir un tercer importador.
- Rebutja rutes relatives, `..`, enllaços simbòlics a la font o qualsevol pare, i fitxers dins del checkout. La carpeta física de sortida ha de ser privada (sense permisos per grup/altres); les fonts/paquets no es guarden mai en `public`.
- `read_csv_pinned()` calcula SHA-256 dels **bytes exactes que llegeix el mateix descriptor** mentre el `csv.DictReader` interpreta el CSV. Verifica els atributs del fitxer i els bytes consumits abans/després de l'escaneig. Un canvi detectat retorna `CSV_SOURCE_CHANGED_DURING_READ` i **cap fitxer de sortida no s'ha creat**.
- `write_private_bundle()` crea amb `O_CREAT|O_EXCL`, mode `0600`, sincronització `fsync` i verificació SHA-256; no sobreescriu paquets existents. Si falla, només elimina el fitxer que és propi de l'intent i conserva els d'altres processos.
- El R continua admetent el CSV opcional `sif_rectifications` i preserva el contracte `REPO_ROOT`, `digest` i `read_csv` per als consumidors anteriors. **Dues originals continuen sent dues files**, no s'atribueix motiu/mode fiscal per inferència.
- Els paquets segueixen explícitament `read_only=true`, `ready_for_import=false`, sense `CHARGE`, factura, compensació, claim o saldo fiscal.

**Límit substantiu:** el SHA acredita cada export individual. **No acredita un snapshot transaccional simultani entre GESTIO i SIF**, no verifica la custòdia dels PDFs ni converteix els candidats de rectificació en prova fiscal. Un administrador encara ha de congelar físicament les fonts i conciliar-les abans de cap importació.

## Verificació exacta

Executat localment amb Python 3.13.5, sense xarxa ni BD, contra els tres fitxers de codi versionats exactament:

| Peça | Git blob SHA |
|---|---|
| `build_uc011_target_review_bundle.py` | `5566091502c00075277287cd51689d6bb2e20c2b` |
| `build_uc011_r_review_bundle.py` | `d89cfd061be08b7572d330131a50571d5e024da0` |
| `test_uc011_review_bundle_private_snapshot.py` | `5f0905566913e6006c3d40bf996942246f76f47d` |

**37/37 unittest PASS, 0 FAIL**; `compileall` dels dos productors i suite PASS. Tests amb fonts i sortides per symlink, intents dins el repositori, permisos de carpeta, mutació deliberada d'un CSV entre `readinto()` i `stat()`, cap sortida parcial, integritat SHA, BOM/CSV entre cometes, doble original R, no deduplicació, compatibilitat de tres símbols i subprocess de dos CLI amb arguments reals.

L'acta no conté NIF, nom, email o bytes de factures reals: [evidència JSON](../../05-proves-i-evidencies/UC-011/2026-10-30-private-review-bundle-source-integrity-37.json).

## Estat de desenvolupament i gates

**Implementat i provat localment:** generadors de paquets privats de revisió, transport i verificació SHA per font, amb les regressions indicades.

**No s'ha fet:** test MySQL8, acceptació de snapshots GESTIO/SIF reals del servidor, revisió fiscal individual de les 293 rectificatives R i les A pendents, reconeixement de les originals/PDF, aplicació del prefix de migracions de #1410, fusió amb `main`, FTP, activació de flags o cutover. Aquest lot no aixeca cap gate de producció ni declara la UC-011 completada.
