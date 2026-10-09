# UC-003 — Evidències, riscos i gates d'integració

**Tall verificat estàticament:** `main eda2f15fb6dc3bef8a3d78313e5f86b4d905e660` i caps consultats de PR #211 (`0dad7c5fafd7e0a0c6becdae94e21fa0c290003c`), #209 (`4bcb7e51bae15f01c386db33a49d6ed273af7db8`), #156 (`d254a2e569a8f4c1dcf26c68310a962c63de4c14`), #267 (`c389be5e06c79288e8e2fa5b261c9a78450cb08d`). La diferència temporal dels caps obliga a refer el compare si qualsevol branca o main avança.

## 1. Resultats i qualificació rigorosa

- **Auditoria de rutes, classes, mètodes, mapeig SQL i SHA:** feta per lectura GitHub del commit anterior; **verificació estàtica**, no dinàmica.
- **Tests existents de main:** `sif/tests/Integration/RedsysCallbackWorkerTest.php`, `RedsysCallbackTest.php`, `RedsysAsyncFlowTest.php` i múltiples regressions per canal; presència acreditada, **execució d'aquest lot: NO**.
- **Suite candidata #211:** `sif/tests/run-uc003-tests.php`, `.github/workflows/uc003-sif-checks.yml` i noves proves `RedsysCoveredInvoiceWorkerContractTest`, `RedsysCourseCoveredInvoicePaymentTest`, `RedsysVariantCoveredInvoiceReuseTest`, `RedsysMultiOriginCoveredInvoicePaymentTest`. **No existeixen a main** al tall consultat; testos escrits no equivalen a testos passats.
- **Evidència històrica recuperada #211 (08/10):** workflow dedicat sense execució real del job (`runner_id=0`, `steps=[]`), documentat en `documentacio/07-uml-integrat/uc-003-auditoria-tracabilitat-2026-10-03.md` de la branca. No es presenta com a PASS.
- **GitHub Actions general:** l'estat anterior incloïa fallades globals de baseline, no atribuïbles automàticament a UC-003. Cal nova execució postmerge en runner funcional.
- **PRE/PROD:** sense accés ni manifest signat de runtime/versió/BD/deployment en aquesta passada: **NO VERIFICAT**.
- **Canvis d'aquest PR:** només docs; cap codi fiscal, migració, workflow, configuració, SQL productiu ni fitxer `original/` modificats.

## 2. Riscos a tancar abans de code merge

| Clau | Severitat | Evidència | Resolució / prova exigida |
|---|---|---|---|
| UC003-P0-01 | P0 | `main Worker L29–32`, `QueueRepo L98–122` | Port selectiu `assertCompletedResult` de #211; 0 falsos `PROCESSED` sense UUIDs |
| UC003-P0-02 | P0 | `main QueueRepo L98–155` | Fencing generacional `LOCKED_BY + ATTEMPTS` de #267, amb integració de control d'identitat; prova de reclaim A/B |
| UC003-P0-03 | P0 seguretat | `original/web/realitzaPagamentAutomatic.php L46` | Verificar rotació/revocació de clau llegat sense imprimir-la ni tocar original |
| UC003-P0-04 | P0 fiscal | #211, #221, #215, #240 i variants comparteixen Invoice/Payment | Reconciliar abans de portar reutilització UC-004: no doble factura, parcials, sobrepagament, PACK/GRUP/USOC, multi-origen |
| UC003-P0-05 | P0 release | #211 mergeable=false/draft; #209 i #156 divergents | No merge de PR històrica sencera; port mínim revisat contra main més nou |
| UC003-P1-01 | P1 | Còpies `codi-drive` no són runtime acreditat | Obtenir manifest desplegat, host, flags cutover, callback Redsys i reversió |
| UC003-P1-02 | P1 | Tests #211 no executats per runner | Runner operatiu + execució MySQL 8.4/PHP 8.4 i registres |
| UC003-P1-03 | P1 | Dependències #267, #240, #221, #215 | Verificar compatibilitat de signatures dels mètodes de Queue/Worker, InvoiceService i PaymentService |

## 3. Conjunt de proves d'acceptació mínima

| ID | Escenari i oracle | Estat |
|---|---|---|
| T-01 | Signatura/merchant invàlid: 0 notificacions/jobs/cobraments vàlids | PENDENT EXECUCIÓ |
| T-02 | Intenció existent: import/moneda/terminal correctes; job únic i correlació exacta | PENDENT EXECUCIÓ |
| T-03 | Callback duplicat exacte: mateix job i factura/pagament, sense segon registre | PENDENT EXECUCIÓ |
| T-04 | Callback contradicció: 409 + incident, sense cobrament | PENDENT EXECUCIÓ |
| T-05 | Resposta no autoritzada: `ERROR` sense job fiscal | PENDENT EXECUCIÓ |
| T-06 | Processador retorna `ok=false` o no aporta UUIDs: no `PROCESSED` | PENDENT PORT #211 |
| T-07 | Worker A caduca i B reclama: A no pot marcar `PROCESSED/RETRY/INCIDENT`; `ATTEMPTS` i `LOCKED_BY` determinen propietat | PENDENT PORT #267 |
| T-08 | Cues concorrents i múltiples callbacks mateixa ordre: un sol claim/factura/cobrament | PENDENT EXECUCIÓ |
| T-09 | UC-004 factura prèvia: cobrament complet i parcial sense doble emissió ni sobrepagament | PENDENT PORT/VALIDACIÓ #211/#221 |
| T-10 | PACK/GRUP/USOC: mateixa cobertura fiscal inequívoca i cap divergència comercial | PENDENT #211/#240 |
| T-11 | Processador falla després de commit econòmic: idempotència en retry i consistència projecció llegat | PENDENT EXECUCIÓ |
| T-12 | Recuperació worker/monitoratge: retry, error terminal, redacció, health i correlació `DS_ORDER` | PENDENT EXECUCIÓ |
| T-13 | PHP syntax, suite UC003 dirigida, MySQL real i CI per SHA final | PENDENT EXECUCIÓ |
| T-14 | PRE amb callbacks Redsys reals (aprovat/denegat/duplicat), certificat/host/flags, rollback i evidència per DS_ORDER fictici | PENDENT, MAI PROD |
| T-15 | Validació de codi/BD desplegats, versions i manifests: només llavors columna DESPLEGAT | NO VERIFICAT |

## 4. Protocol concret de reconciliació de PR

1. Capturar SHA de `main` i de #211/#267/#221/#240/#215 just abans del treball. Fer `compare main...head`, revisar fitxer per fitxer i comprovar superposicions.
2. Des de branca funcional nova i específica, **portar selectivament** el contracte `assertCompletedResult` (#211) i `StaleRedsysJobClaimException` + `LOCKED_BY` + `ATTEMPTS` + `--ds-order` (#267), preservant els signatures i comportaments de main; no descartar hardening de PR paral·leles.
3. Validar testos nous de fals `PROCESSED` i claim caducat, després callback i variants, i només llavors traslladar gradualment lògica de factures prèvies #211 amb mutex/orígens i migració.
4. Redactar evidències de proves amb comanda, entorn, SHA, timestamp, resultats (pass/fail/skip), noms de test, DB de prova, migrations i regressions; separar CI de runner absent.
5. Obrir PRs funcionals **petites** contra main, amb merge únicament després de tests i checks suficients; no fer desplegament.
6. Tancar amb PRE i operació real en un procés separat de release autoritzat (aquesta auditoria no desplega).

## 5. Condició d'entrega

**AUDITORIA: PARCIALMENT VALIDADA. UC-003: BLOQUEJADA PER INTEGRACIÓ/PROVES/PRODUCCIÓ NO VERIFICADA.** La part documental present es pot revisar independentment i no implica que #211 ni #267 s'hagin integrat. Codex pot començar des d'aquest baseline/PR i reprendre només els P0 realment pendents, no tornar a crear duplicats.

**Cap merge funcional ni desplegament autoritzat per aquest document.**
