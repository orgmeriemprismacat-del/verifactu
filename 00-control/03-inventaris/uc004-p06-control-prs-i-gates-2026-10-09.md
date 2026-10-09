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
- `codi-drive/`: **còpia d'evidència**, no és automàticament producció. Els SHA dels fitxers traslladats a `intranet/` estan a [05-p06-intranet-integracio-i-proves](../../../documentacio/04-casos-us/UC-004/05-p06-intranet-integracio-i-proves.md).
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
