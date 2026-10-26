# UC-074 · Entrada signada d'aprovació/executar registre · 24/10/2026

**Base de la candidata:** `main@175bb506144a2b13223f310a83e5a79e8eb4536f`. Branca `feat/uc074-fiscal-record-approval-boundary-20261024`, sense merge ni deploy.

## PHP executat realment

**Entorn:** PHP CLI 8.4.24, `/mnt/data/uc074-record-local` (còpia temporal aïllada) amb autoloader local mínim i excepció del repositori. L'autoloader és l'única infraestructura recreada; cap MySQL, HTTP ni AEAT.

**Hash Git SHA-1 de cada fitxer PHP comprovat byte-idèntic a GitHub:**

- `sif/src/Exception/SifException.php`: `666b776e462322f5112b52908a178e9a026cc979`
- `sif/src/Service/FiscalRecordUc074ApiRequest.php`: `da0f030b198126effc3b25c14fffd6f3609e8bc7`
- `sif/src/Service/InternalFiscalRecordExecutionScopeResolver.php`: `d330984ad48e5fad40d000dd09c651160cbbb9fb`
- `sif/tests/run-uc074-fiscal-record-http-contract-no-db.php`: `5a199b59f4e493e331060361b2625fbaa70cfb99`

**`php -l`: 5/5 PASS** de dos serveis, runner, endpoint complet i configuració dedicada, tots comprovats contra els SHA publicats a GitHub. **Runner oficial: 15/15 PASS, 0 FAIL**.

```text
[PASS] approve_record accepted with normalized mode
[PASS] execute_record keeps UUID binding
[PASS] unknown action denied
[PASS] native AEAT field denied
[PASS] native corrected fields denied
[PASS] unverified subsanation HTTP denied
[PASS] unknown root field denied
[PASS] unknown cancellation mode denied
[PASS] approval cannot bring execution event
[PASS] execution cannot bring approval evidence
[PASS] execution must reference approved event
[PASS] invalid invoice UUID denied
[PASS] executing roles must be configured
[PASS] execution and approval roles stay separate
[PASS] forged execution role denied
UC-074 fiscal record signed API: 15 PASS / 0 FAIL
```

**NO EXECUTAT:** l'endpoint `sif/public/api/factures/fiscal-record-correction.php` complet en HTTP/HMAC, la configuració efectiva en hosting, MySQL8, suite d'UC074/075/076, dos processos, AEAT TEST, recuperació després d'ACK perdut, navegació d'Intranet, FTP, migracions, flags o dades reals. No convertir el PASS del contracte d'entrada en validació de l'executor.

## Controls de release

- `fiscal_record_correction.approval_enabled` i `execution_enabled`: OFF per defecte.
- Rols d'aprovació i execució independents, codis reals d'Intranet per configurar.
- Tipus/motius fiscals: allowlists buides per defecte, sense cap valor pressupostat.
- Una petició `SUBSANACIO` des de l'API signada es rebutja explícitament amb 503 fins que la font `corrected_fields` sigui interna i verificable; les entrades de servei en branca no acrediten cutover.
- Els scripts antics de fiscal record encara no han estat retirats ni reconduïts; auditar abans d'activar.

**NO-GO operatiu.**


## Lint i configuració dedicada (addenda)

- `sif/public/api/factures/fiscal-record-correction.php` = SHA Git `9c8cadda55bde14c531f32d1781fa8649df2ff89` — **php -l PASS**.
- `sif/config/uc074-fiscal-record.php` = SHA Git `adb8b54b1783397ec11a77f8b1e4c381fff0b16e` — **php -l PASS**.
- Execució PHP de la configuració sense cap variable UC074 configurada: `approval_enabled=false`, `execution_enabled=false`, rols/tipus/motius buits — **PASS**.
- `sif/config/sif.php` canònic **preservat exacte** (blob `0d258c927044dcd265a0d4a4af2aa2524963d4bc`); evitada la col·lisió amb PR #1313.
