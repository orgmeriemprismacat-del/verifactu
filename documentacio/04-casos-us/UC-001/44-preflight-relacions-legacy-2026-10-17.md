# UC-001/007 · Preflight agregat de relacions llegades (#444)

> **AMPLIACIÓ ACORDADA · 18/10/2026 — [DEC-UC001-FACTREL-COMPARTIDA-2026-10-18-02](../../../00-control/01-governanca/DEC-UC001-FACTREL-COMPARTIDA-2026-10-18-02.md):** tant `factures.factura_relacionada` com `inscripcions.FACTURA_RELACIONADA` comparteixen **el mateix contracte**. `NULL`, `''` i `0` són absència legítima de factura relacionada i de pagament al registre legacy; `abc`, `-7`, desbordaments i altres valors invàlids són **error 503**. **SUPERADES PER la nova decisió** les notes històriques que deixaven la columna de factures o el tractament de malformats pendents; el diagnòstic de dades i les proves d'entorn continuen ajornats. La primera consulta SIF per origen es manté obligatòria.


> **Actualització funcional aprovada 18/10/2026 — [DEC-UC001-INSC-FACTREL-2026-10-18-01](../../../00-control/01-governanca/DEC-UC001-INSC-FACTREL-2026-10-18-01.md):** SQL `NULL`, `0` (numèric/textual) o `''` a `inscripcions.FACTURA_RELACIONADA` indiquen **absència legítima de factura relacionada i de pagament al legacy**; NO són errors i NO han de provocar 503. **SUPERADA PER aquesta decisió, només en aquest subcas**, qualsevol afirmació posterior d'aquest dossier que el significat de `NULL`/0/buit a la columna d'inscripcions fos pendent. Les dades realment malformades i `factures.factura_relacionada` continuen sota #444. La primera comprovació SIF per INSCRIPCIO no s'omet.


**Data:** 17/10/2026. **Base revalidada:** `main@8ce3e93b8b6cca89db204e952d8ac9e22f120f49`. **Estat:** implementació en PR draft #1015, sense merge ni activació. Aquest document complementa el dossier [43](43-guard-lectures-mysqli-fail-closed-2026-10-16.md). No substitueix les decisions fiscals aprovades ni els dossiers històrics.

## Necessitat i límit de la política

`SifLegacyInvoiceMutationGuard::legacyRelation()` encara retorna `null` per un valor WEB present però buit/zero/malformat. Això és el pendent funcional explícit de [#444](https://github.com/orgmeriemprismacat-del/verifactu/issues/444). No s'ha acreditat el tipus real de les dues columnes ni els valors de DEV/TEST. La correcció de lectura MySQLi silenciosa (503) i el control de rang dels **IDs d'entrada** de #1015 són canvis tècnics independents; no aproven què significa un valor històric emmagatzemat. Els casos amb dades fiscals incertes continuen **PENDENT VALIDACIÓ FISCAL** si el criteri els afecta.

## Codi executable, sense modificar dades

- `intranet/Uc001LegacyRelationProfile.php`: construeix **dues SELECT fixes** sobre `factures.factura_relacionada` i `inscripcions.FACTURA_RELACIONADA`, amb set categories agregades (total, null, empty, zero, positive dins rang, overflow, malformed). Comprova que la suma exclusiva = total; errors 503 en camps absents, valors negatius, overflow o partició impossible. Classifica també valors positius amb zeros inicials sense considerar-los corruptes.
- `intranet/cli/uc001-legacy-relation-profile.php`: **només CLI** i `--inspect` explícit; `SIF_ENV` estrictament `development` o `test`; lector `ConnexioWeb` preexistent (DSN i esquema del mateix entorn). `SELECT` agregades i metadades de les dues columnes amb `information_schema` i paràmetres preparats. Tanca cada statement i connexió. JSON únicament amb recomptes i tipus, sense DNI, ID, UUID, factures individuals, contrasenyes ni SQL/hostname en errors.
- `intranet/tests/test-uc001-legacy-relation-profile.php`: proves pures de queries fixes, prohibició d'escriptura, classificacions, partició i retorn 503. El runner `intranet/tests/run-uc007-legacy-relation-mysqli.sh` incorpora aquests tests i lints sense executar el diagnòstic de BD.

**Invocació FUTURA, només en un DEV/TEST preparat i autoritzat:**

```bash
SIF_ENV=development php intranet/cli/uc001-legacy-relation-profile.php --inspect
```

No executar en PRE/PROD. Cal tenir `SIF_LEGACY_DB_DSN`, usuari i contrasenya privats diferenciats ja configurats amb permisos SELECT; `ConnexioWeb` comprova `web_dev` a DEV i el seu esquema TEST restringit. Una BD buida o una columna absent produeix un error de lectura; **NO** es crea ni es migra cap taula. Les consultes de recompte poden requerir temps/recursos en una BD amb molts registres, i s'han d'executar de manera controlada.

## Proves realment fetes, no fetes i dependències

- **PASS local PHP 8.4.24:** 3 lints dels fitxers nous, **25 proves de consulta/partició**, errors de `--inspect` absent i flag invàlid exit 2, `SIF_ENV=production` exit 2 abans de carregar cap connexió. Blobs exactes: classe `81fca773a7fe7002ab56f721cc19b4f344125b06`, CLI `9b1f962c74b31aaff633f16c93cf64157e8c97eb`, test `e8693e422d5b6d2800b9565cd630bab6b00db907`.
- **NO EXECUTAT:** SQL en MySQL8 real, permisos reals/DSN/taules, exactitud dels comptatges amb dades i tipus efectius, dues connexions, consola hosting, HTTP/E2E i fiscalitat. El CI de GitHub presenta altres jobs que fallen sense passos; no es declara verd.
- **Dependència funcional:** resultats agregats de la fase de proves de dades + aprovació documentada del contracte `null`/buit/0/malformat de #444. No modificar el guard basant-se en un zero fictici ni deduir per absència de dades que no hi ha factures al SIF.
- **Fronteres propietàries no duplicades:** #879 política emissió, #936 client documental, #876 lectura, #939 candidata conjunta, #999 històrics; cap modificació a `original/`, `codi-drive/` ni als seus fitxers compartits.

**Separació d'estats:** DOCUMENTAT i IMPLEMENTAT EN BRANCA; PROVAT NOMÉS sense DB; DADES/ENTORN/VERIFICAT/DESPLEGAT no acreditats. UC-001 continua oberta.


## Continuació CI de només lectura

Workflow `.github/workflows/uc001-legacy-guard-no-db.yml` amb `contents: read`, PHP 8.4/mysqli/mbstring, cap secret ni BD, i només `bash intranet/tests/run-uc007-legacy-relation-mysqli.sh`. Sintaxi YAML local **PASS** (3 passos; 1 job). **Execució remota del workflow: NO ACREDITADA** fins que el runner executi passos; els errors generals de CI d'aquest repositori no són un FAIL funcional demostrat. Aquest workflow no autoritza desplegament, activació de flags ni proves d'entorn ajornades.


### Enduriment de recuperació — 17/10/2026

En una prova negativa amb runtime incomplet, un `require_once` fora del `try` imprimia la ruta local per warning abans del retorn. **SUPERADA PER aquesta correcció** només l'afirmació que la manca de dependència no podia emetre detalls: ara es verifica `is_file/is_readable` abans del require, totes dues dependències es carreguen dins el `try`, i `$connection` inicialitza a null. **PASS de prova local:** manca real de `ConnexioWeb.php` a l'overlay de proves → només `UC-001 relation profile unavailable; no changes performed.`, exit 1, sense warning ni traça. El fitxer canònic complet del repositori no es considera absent; es tracta d'una prova deliberada en overlay parcial. Blob PHP exactament `9b1f962c74b31aaff633f16c93cf64157e8c97eb`, sintaxi PHP 8.4.24 PASS. Continua sense executar-se cap consulta MySQL real.
