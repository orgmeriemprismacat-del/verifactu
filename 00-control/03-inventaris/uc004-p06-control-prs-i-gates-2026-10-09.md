# Control transversal UC-004 · P06 — 09/10/2026

**Propòsit:** entrada de coordinació dels xats simultanis, Codex i PR. NO acredita desplegament ni homologació fiscal.

## Identificadors i dependències

| Lot | PR | Estat | Abast i criteri |
|---|---|---|---|
| Auditoria inicial | [#298](https://github.com/orgmeriemprismacat-del/verifactu/pull/298) | **FUSIONADA** | Quatre documents auditables sota `documentacio/04-casos-us/UC-004/` |
| Backend PDF fiscal SIF | [#317](https://github.com/orgmeriemprismacat-del/verifactu/pull/317) | **DRAFT / NO-GO** | Endpoint signat, projecció de job/document vigent, config `signed_path`, runner PHP sense MySQL |
| Client + pantalla intranet | [#343](https://github.com/orgmeriemprismacat-del/verifactu/pull/343) | **DRAFT / NO-GO** | Pàgina JS/PHP, consulta d'entitats, AJAX, CSRF, client documental, PDF binari, proves simulades i runner |
| Recuperació antiga de moltes UC | [#221](https://github.com/orgmeriemprismacat-del/verifactu/pull/221) | **DRAFT DIVERGIDA** | Només font de fragments P06; NO fusionar el lot massiu |
| Històric de revalidació | [#166](https://github.com/orgmeriemprismacat-del/verifactu/pull/166) | **OBERTA DIVERGIDA** | Evidència / treball antic, NO sobreescriure canvis de `main` |

## Fronteres de procedència (invariants)

- `original/`: **immutabilitat obligatòria**, base històrica. Mai moure-hi desenvolupaments.
- `codi-drive/`: **còpia d'evidència**, no és automàticament producció. Els SHA dels fitxers traslladats a `intranet/` estan a [05-p06-intranet-integracio-i-proves](../../documentacio/04-casos-us/UC-004/05-p06-intranet-integracio-i-proves.md).
- `sif/`: tot desenvolupat SIF, sense duplicacions ni moviments; PR #317 només toca l'endpoint/document/config/test SIF.
- `intranet/`: només codi nou/modificat per UC-004, sense sobreescriure `intranet/SifInternalApiClient.php` compartit.
- `documentacio-pendent-validacio/`: històric, no vigència automàtica. `documentacio/04-casos-us/UC-004/`: dossier contrastat, **amb pendents explícits**.

## Estat d'evidència per superfície

| Superfície | Documentat | Implementat en branca | Provada | Verificada integrada | Desplegada |
|---|---|---|---|---|---|
| Projecció PDF vigent + fallback | Sí | PR #317 | **Sí, 11 proves PHP dirigides amb SHA exacte** | No | No |
| Autorització/CSRF UC-004 | Sí | PR #343 | **Sí, 8 proves PHP dirigides amb SHA exacte** | No | No |
| UI PDF/polling/UUID | Sí | PR #343 | **Sí, 6 simulacions V8 amb mocks** | No | No |
| Endpoint signat P06/descàrrega privada | Sí | PR #317 | Test estàtic dissenyat; HTTP no executat | No | No |
| Pantalla→SIF→cobrament sobre mateix UUID | Sí, contracte | Components diferenciats | E2E pendent | No | No |

**Regressions corregides:** PDF antic quan `document_job` és buit (409); fallback `ARCHIVED` públic com `READY`; polling obsolet en canvi de UUID; rutes AJAX absolutes de producció substituïdes per URLs relatives en JS; contracte de `SIF_INTERNAL_UC004_DOCUMENT_SIGNED_PATH` explícit.

## Execució local del HEAD i gates

```bash
php sif/tests/run-uc004-p06-unit.php
bash intranet/tests/run-uc004-p06.sh
```

Aquests runners **estan creats, però no consta execució íntegra de les dues ordres en checkout amb totes les dependències**. Els tests dirigits es van executar en entorn PHP 8.4.24 / V8 aïllat, amb comprovació SHA de les classes PHP provades.

**NO-GO:** falten CI realment operatiu, validació de HMAC amb secret només d'entorn, sessió/CSRF/rol en servidor intranet, MySQL de prova/migracions, prova d'IDOR i PDF antic, generació PDF/QR, error de storage, traça d'auditoria, cobrament posterior i prova de no emissió duplicada. No desplegar producció.

## Estratègia d'integració

1. Recuperar i comparar `main` en el moment exacte del merge, especialment fitxers compartits i versions de les PR simultànies.
2. Validar PR #317 (contracte de PDF vigent) i #343 (consumidor intranet) **conjuntament** sobre entorn controlat abans de fer-ne el cutover.
3. Aplicar PR #317 abans de publicar el nou endpoint consumidor de #343. Cap dels dos merges és automàtic per ser `mergeable`.
4. Conservar les evidències de proves amb commit SHA, versió PHP/MySQL, paràmetres no secrets, horari i resultat; actualitzar tots els estats al dossier de la UC.
5. No fer ni assumir desplegament sense un GO/NO-GO explícit i acreditat.

## Addenda control PR — tercera represa 09/10/2026

Les PR #317 i #343 s'han tornat a reconciliar amb `main@52f520fbac6a07b9727f0e4183298c48f05e1131`, preservant exactament els canvis UC-004. **Cap merge ni deploy**.

| Control addicional | PR | Estat contrastat |
|---|---|---|
| `document_id` canònic sense casts permissius; `action` i `uuid_factura` strings | #317 + #343 | Implementat als dos endpoints i contrastat per lectura de blob; predicat executat amb PHP 8.4, però no HTTP |
| Resposta `status` vinculada al UUID i MIME JSON | #343 | Guard nou `SifUc004DocumentResponseGuard` |
| PDF: UUID, MIME explícit, tipus fiscal i signatura `%PDF-` | #343 | Guard nou SHA `f055b88398bd9f800755633669cb13492dd4fa4e`, `php -l` i 9 regressions dirigides PASS |
| Resposta d'estat amb redirecció/2xx diferent de 200 → 502 | #343 | Implementat, verificació de codi; HTTP real pendent |
| Actor/rol amb CRLF, comes o valors no textuals | #343 | Client signat endurit, 4 tests nous definits, execució integral pendent |

**Tests disponibles a branca:** PR #317: 8 unitats de projecció PDF + 4 contractes estàtics; PR #343: 13 proves PHP d'accés/client + 14 proves PHP guard/proxy (algunes estàtiques) + 6 simulacions Node/V8. **No sumar-les totes com a PASS**, perquè la suite íntegra i els runners locals no s'han executat al HEAD final. Proves dirigides executades: 8/8 unitats del selector PDF en represa anterior, 9/9 del guard nou amb SHA exacte, 6/6 JS V8 i matriu local de tipus d'ID. **No hi ha evidència de prova amb servidor, MySQL, HMAC real, PDF/QR real ni cobrament posterior**.

**Requisit de publicació:** per cada test cal guardar versió de checkout, dependències, logs i resultat; mantenir *NO-GO* fins a prova E2E dels dos canals amb un únic UUID, permisos/CSRF, document antic, reintents i no duplicació fiscal.
