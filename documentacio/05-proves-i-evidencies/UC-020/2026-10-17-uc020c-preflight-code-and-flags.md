# UC-020c — Consolidació del codi i preflight offline (17/10/2026)

**Repo:** orgmeriemprismacat-del/verifactu. **Àmbit:** només fonts UC-020c i dependències d'emissió manual/Redsys, exemple d'entorn DEV i manifest PAY/WEB. **Estat:** implementat en la branca de la PR #978; encara no integrat, migrat ni desplegat.

## Nou control d'imports manuals

`TemporalCourseManualAmountGuard` ara rebutja **tots els floats** per a matrícules `TIPUS_DESC` 11–99 o amb origen `PROMOCIO_TEMPORAL`: PHP pot haver perdut la representació decimal original abans d'una comprovació de cèntims. Manté imports exactes com cadenes decimals o enters; altres tipus de matrícula no canvien.

Prova **executada realment** amb PHP CLI **8.4.24** al model de contenidor local:

| Fitxer, exacte al repositori | SHA Git blob local == GitHub | Prova |
| --- | --- | --- |
| `sif/src/Exception/SifException.php` | `666b776e462322f5112b52908a178e9a026cc979` | `php -l` PASS |
| `sif/src/Service/TemporalCourseManualAmountGuard.php` | `43584eea62326e2d35e68435165148804d631f58` | `php -l` PASS |
| `sif/tests/Offline/Uc020cTemporalManualAmountOfflineTest.php` | `3fe6c8a7a940963ac6ffd9f072b1ec082265e035` | `php -l` PASS, **26/26 PASS** |

Comanda nativa executada: `php sif/tests/Offline/Uc020cTemporalManualAmountOfflineTest.php`. No fa cap consulta a BD, emet cap factura, envia correus ni contacta Redsys/AEAT.

## Paritat dels flags WEB/PAY i release

Als exemples versionats, **sense carregar ni activar flags reals**:

- `web/inc/development-php-process.environment.example.txt`: `WEB_COURSE_PROMO_FISCAL_BRIDGE_CONFIRMED=0` i `WEB_COURSE_TEMPORAL_PROMOTION_ENABLED=0`.
- `sif/config/environments/development.runtime-secrets.example.ini`: `SIF_COURSE_PROMOTIONAL_SNAPSHOT_READ_ENABLED="0"` i `SIF_COURSE_TEMPORAL_SNAPSHOT_READ_ENABLED="0"`.
- `sif/config/pay-domain-deployment.json` preserva el servei nou de `main` `RedsysGenericIntentSourceGuard.php` a més de les quatre classes SIF i dos helpers WEB propis d'UC-020c.

**12/12 comprovacions estàtiques PASS** sobre els sis blobs GitHub de configuració, consumidor i constructor FTP. El test `web/tests/uc020c_dev_gate_defaults_contract_test.cjs` està versionat; **no hi ha una execució Node d'aquest test sobre un checkout complet acreditada en aquest tall**.

## Preflight offline aïllat

`sif/scripts/preflight-uc020c-code-release.cjs` (SHA `ddafab17ac92c522c21d92780369b92a7a2abee2`) ofereix una única comanda:

```bash
node sif/scripts/preflight-uc020c-code-release.cjs
```

- 19 proves PHP/Node **individuals** en processos separats; una prova mysqli usa expressament `php -n`.
- Llança processos amb un entorn reduït sense claus/credencials SIF, WEB, Redsys ni AEAT. `readyToDeploy: false` és immutable a la sortida.
- Registra el resultat i els errors per cada test, retorna exit code 1 si falta una font o falla una comprovació, sense FTP, MySQL, HTTP o canvis d'estat.
- El workflow `.github/workflows/uc020c-temporal-offline.yml` el crida addicionalment. **Aquest preflight complet no s'ha executat** en l'entorn actual; només se n'ha verificat sintaxi JS i la presència dels 19 scripts (19/19 existents).

**9/9 comprovacions de sintaxi JS PASS** sobre les fonts exactes recuperades de GitHub; no equival a executar les 19 proves. GitHub Actions havia retornat `failure` amb passos inexistents o no visibles; no es dóna per acreditada la CI.

## Dependències no tancades / NO-GO

Precedència `TIPUS=15`, interpretació de `PERCENTATGE` i acumulacions **PENDENT DECISIÓ FUNCIONAL**; coordinació del guard/preview amb PR #963; esquema `web_dev` real i proves InnoDB de dues sessions/phantoms; desplegament de les dues migracions i triggers sota verificació DBA; permisos SQL mínims; intents Redsys, factura real, AEAT i E2E WEB/PAY PRE. Aquest informe no converteix els PASS locals en validació fiscal o de producció.

**Cap merge, FTP, bandera activada, migració real, ALTER/UPDATE/DELETE a BD ni desplegament executats en aquest tall.**
