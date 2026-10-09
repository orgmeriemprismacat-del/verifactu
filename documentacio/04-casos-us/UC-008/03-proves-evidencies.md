# UC-008 · Pla de proves, evidències i bloquejos verificables

**Tall de referència:** main `eda2f15fb6dc3bef8a3d78313e5f86b4d905e660`; HEAD de la candidata #236 consultat `9ea52829f4b98d676e47fc973f17d45d3e8fd385`.

## 1. Resultats que es poden afirmar

| Font | Resultat | Classificació |
|---|---|---|
| PR #116, run `36943995075` | Informa 844 PASS / 0 FAIL, 74 PASS UC-008, 02/10/2026 | **Evidència històrica documentada**, no proves executades aquí ni garantia del codi actual |
| PR #123, runs `37153699701` / `37153699719` | Informa 920 PASS / 5 FAIL, les 5 incidències són PACK/UC-015; UC-008 PASS, 03/10/2026 | **Històrica sobre SHA anterior**, no CI global verda |
| PR #236, run `37793593091` | Job `sif-tests`: `completed/failure` amb `steps=null`. Check-runs del seu SHA reporten errors en múltiples suites | **CI NO EXECUTABLE/NO ACREDITADA**. No es pot atribuir PASS o FAIL funcional a UC-008 sense logs de passos |
| Aquesta auditoria 09/10/2026 | Consultes GitHub de main, branques, PRs, blobs PHP/JS, DDL, fitxa històrica i referències de tests; comparació divergida | **Revisió estàtica realitzada. Cap suite PHP/MySQL, prova HTTP E2E, desplegament ni validació de menu executats aquí** |

## 2. Suites existents i cobertura proposada

| Suite o script | Condició a comprovar | Gate |
|---|---|---|
| `sif/tests/Integration/IncidentLifecycleTest.php` | Obrir, assignar, afegir evidència, tancar, descartar, reobrir, rol gestor, claus i payload divergent | Funcional/BD |
| `sif/tests/Integration/IncidentConcurrencyTest.php` | Dues peticions paral·leles i recuperació de duplicat 1062 després de rollback | Concurrència real |
| `sif/tests/Integration/IncidentPanelUiContractTest.php` | Llistat, detall, formularis, error feedback, enllaços reparació, dades exposades | UI/contracte |
| `sif/tests/Integration/IncidentPanelIntranetBoundaryTest.php` | Cap mutació per AJAX intranet, rutes same-origin, separació PROD/PRE | Seguretat |
| `sif/tests/Integration/InternalApiAuthenticatorTest.php`, `PanelLaunchSecurityTest.php` | Signatura HMAC, anti-replay, rols, launch signat, entorn i paths | Seguretat |
| `sif/tests/Integration/IncidentPanelPreflightScriptTest.php` | Rols/secrets/schema, límits de configuració i fallada tancada | Operació |
| `sif/tests/Integration/IncidentPanelEvidenceValidationScriptTest.php` | Evidence JSON, preprod, host, freshness, revisió git i contracte `menu.bridge` | Gate d'entorn |
| `sif/tests/Integration/AeatReviewReconciliationServiceTest.php` | Resolució d'incidències AEAT, reintents idempotents, locks i cicles antics | Integració compartida |
| `sif/tests/Integration/RedsysCallbackWorkerTest.php` | Deduplicació de callback i incidències d'error sense dades sensibles | Integració compartida |
| `sif/scripts/preflight-incidents-panel.php` | Validació read-only de runtime SIF preproducció | PRE |
| `codi-drive/intranet-actual/preflight-sif-verifactu-menu.php` i `preflight-sif-verifactu-bridge.php` (a #236) | Menú intranet-pre, `ALREADY_PRESENT`, bridge connectivitat i host exacte | PRE |
| `sif/scripts/e2e-incidents-panel.php` | GET/consulta i launch en `pay-pre` | PRE |
| `sif/scripts/verify-incident-manager-evidence.php`, `validate-uc008-evidence.php` | Gestor sintètic i quatre JSON coherents | PRE |

## 3. Execució reproduïble abans de proposar el merge de codi

**Només en còpia de treball de la candidata rebased/selectiva, amb PHP/Node/MySQL de proves; MAI en producció:**

```bash
# Comprovar la superfície local de canvi
git fetch origin main
git diff --name-status origin/main...HEAD
git diff --check origin/main...HEAD

# Syntax
find sif -type f -name '*.php' -print0 | xargs -0 -n1 php -l
node --check sif/public/sif/incidencies/app.js
node --check codi-drive/intranet-actual/js/sif-verifactu.js
php -l codi-drive/intranet-actual/sif-verifactu.php
php -l codi-drive/intranet-actual/SifInternalIncidentClient.php
php -l codi-drive/intranet-actual/SifPanelLaunchToken.php

# Test suite real amb variables SIF_DB_* apuntant NOMÉS a MySQL test
php sif/tests/run-tests.php
```

**Condició:** conservar en un artefacte de CI o evidència reproduïble `git rev-parse HEAD`, SHA `main`, versió PHP/Node/MySQL, configuració sense secrets, ordre executada, temps, passes/falles i logs rellevants. No repetir sense més l'antic 1343/0 del 04/10 per acreditar l'últim SHA.

**Avís CI:** el workflow `.github/workflows/sif-checks.yml` del main llegit té filtre de paths sobre `sif/**` i determinades rutes `codi-drive` i documentació històrica; **no inclou encara `documentacio/04-casos-us/**`**. Una PR només documental en aquesta carpeta pot no activar aquell workflow automàticament; cal revisar el trigger o activar `workflow_dispatch` quan es necessiti evidència CI.

## 4. Acceptació en PRE — pendent, mai executar a PROD

1. Verificar `SIF_ENV=preproduction`, fingerprint git instal·lat, versions BD, rols i secrets propis de PRE. Hosts: `pay-pre.prisma.cat` i `intranet-pre.prisma.cat`; prohibir `pay.prisma.cat` i `intranet.prisma.cat`.
2. Executar `php sif/scripts/preflight-incidents-panel.php` al runtime `pay-pre` i conservar-ne output read-only.
3. Executar `preflight-sif-verifactu-menu.php` i `preflight-sif-verifactu-bridge.php` a `intranet-pre` i verificar `status=ALREADY_PRESENT`, `environment=preproduction` i `bridge.ok=true`. Si el menú és absent, autorització explícita prèvia per a canvi BD; no forçar insercions des d'aquesta auditoria.
4. Executar `php sif/scripts/e2e-incidents-panel.php` amb actor de lectura sintètic, expected host `pay-pre.prisma.cat`.
5. Crear/gestionar **només** incidència sintètica de prova, sense dades fiscals reals: `ASSIGN → ADD_EVIDENCE → RESOLVE`. Comprovar timeline, motiu, evidència, resolució i anti-replay.
6. Conservar els resultats d'origen (sense edició manual): `uc-008-preproduction-evidence.json`, `uc-008-menu-evidence.json`, `uc-008-manager-e2e-evidence.json`, `uc-008-closure-validation.json`. Validar amb `sif/scripts/validate-uc008-evidence.php`, que ha de retornar `ok=true` i referir-se al mateix SHA i entorn.
7. Si qualsevol check falla, **STOP** i registrar incidència; no desplegar a producció.

El runbook històric existent és `documentacio-pendent-validacio/07-uml-integrat/10-acceptacio-operativa-uc-008-preproduccio-2026-10-03.md`; consultar-lo només com a antecedent, perquè la PR #236 ha ampliat el contracte de prova i pot haver-ne alterat els paràmetres.

## 5. Bloquejos i treball independent

| ID | Prioritat | Bloqueig / treball | Estat |
|---|---|---|---|
| UC008-P01 | CRÍTIC | Reconciliar #236 contra main: 193 behind / 221 ahead al tall; no barrejar renames documentals ni canvis d'altres UC | PENDENT |
| UC008-P02 | CRÍTIC | Extreure en PR petites la frontera entorn/URL/launch i provar compatibilitat amb intranet i menú | PENDENT |
| UC008-P03 | ALT | Analitzar correcció atòmica `openDetailedWithJournal` i canvis AEAT/worker amb altres PR | PENDENT |
| UC008-P04 | ALT | CI real sobre HEAD de codi selectivament integrat; investigar jobs amb `steps=null` | BLOQUEIG CI |
| UC008-P05 | ALT | Acceptació real `pay-pre/intranet-pre` i quatre evidències JSON d'entorn | NO VERIFICAT |
| UC008-P06 | MITJÀ | Verificar original/ + dependències intranet i només després copiar/traslladar fitxers modificats a `intranet/` | PENDENT |
| UC008-P07 | MITJÀ | Revisar paths/actions de GitHub workflows després de la reorganització `documentacio-pendent-validacio/` | PENDENT TRANSVERSAL |
| UC008-P08 | MITJÀ | Revalidar UML i fitxa contra SHA nou després d'integrar les correccions | PENDENT |

## 6. Signatura d'estat

- **DOCUMENTAT:** aquest primer tall GitHub de fitxa, inventari, UML i proves; històric preservat.
- **IMPLEMENTAT:** funcions identificades en `main` i candidate #236, **no** portades a PROD per deducció.
- **PROVAT:** existeixen suites i runs **històrics** documentats; **cap test executat en aquesta sessió**.
- **VERIFICAT:** existència de rutes, blobs, signatures de mètodes, migració, PR/diff, CI job metadata. **No** es verifica el funcionament dels canvis pendents.
- **DESPLEGAT:** **NO VERIFICAT**.
- **LLIURAMENT:** **PARCIALMENT AUDITAT / REVISIÓ I ACCEPTACIÓ PENDENTS**.

No fusionar PR de codi fins tenir una candidata reduïda, sense conflictes amb `main`, protegida per CI executable i proves que corresponguin.
