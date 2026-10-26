# UC-074 · Guard d'identitat original AEAT (endureixement)

**Data:** 25/10/2026. **Base:** `main@175bb506144a2b13223f310a83e5a79e8eb4536f`, candidata de PR #1316, sense merge. **Estat:** codi en branca, comprovacions PHP locals executades, MySQL/HTTP/AEAT reals NO EXECUTATS.

## Defecte i correcció

El primer `FiscalRecordUc074AeatOriginGuard` només exigia la presència superficial de `aeat_original.type=RegistroAlta`, `header`, `record.IDFactura` i `SistemaInformatico`. Una estructura que existís però pertanyés a **una altra factura** podia arribar a autoritzar una aprovació de registre. Per tant, **SUPERADA PER AQUEST ENDURIMENT** la conclusió que «snapshot existent» era suficient.

El guard actual té la signatura `assertOfficial(array $recordPayload, array $invoice)` i exigeix:

- `RegistroAlta` amb `header.ObligadoEmision.NIF` i `record.IDFactura.IDEmisorFactura` no buits i **exactament iguals**.
- `record.IDFactura.NumSerieFactura` exactament igual a `factura.NUM_VISIBLE` de l'original SIF llegida amb `FOR UPDATE`.
- `FechaExpedicionFactura` amb forma `dd-mm-aaaa` i data calendàrica vàlida, sense caràcters NUL ni dates impossibles.
- `SistemaInformatico` en mode VERI*FACTU exclusiu: `TipoUsoPosibleSoloVerifactu=S`, `TipoUsoPosibleMultiOT=N` i `IndicadorMultiplesOT=N`.
- Absència/mismatch -> `SifException::conflict` (409), abans de crear una nova decisió fiscal o un registre.

`FiscalRecordUc074ApprovalService` i `FiscalRecordService` passen explícitament la factura bloquejada al guard. Només afecta les **entrades noves aprovades per UC074**; no es modifiquen per aquest fet els registres històrics ni els mètodes legacy de l'executor.

**Límit:** el guard comprova la coherència de l'original AEAT amb el número SIF i l'emissor dins del snapshot; **no certifica per si sol** el contingut fiscal de la factura, la resposta remota AEAT ni l'autenticitat externa del registre. Es conserva el fingerprint de font i la validació AEAT del pipeline existent. No s'ha implementat aquí una verificació d'emissor contra una nova font de configuració desconeguda.

## Proves executades i preparades

Prova PHP 8.4.24 sobre còpia local **byte-idèntica** al blob GitHub de `sif/src/Service/FiscalRecordUc074AeatOriginGuard.php` `fcd0421f80497dd361fd2a6b1743ff899a7f0ac3`, amb `SifException.php` blob `666b776e462322f5112b52908a178e9a026cc979`: `php -l` **PASS**; harness local de **14/14 PASS, 0 FAIL** (original correcte, absència, tipus incorrecte, NIF buit/discordant, número discordant, data impossible o malformada/NUL, falta d'identitat i marcadors VERI*FACTU incompatibles).

El runner versionat `sif/tests/run-uc074-aeat-origin-no-db.php` ha estat actualitzat amb aquests mateixos límits; **no s'ha executat encara amb el bootstrap íntegre del checkout**, perquè la validació local ha utilitzat un smoke harness aïllat. `FiscalRecordUc074BoundaryTest::testForeignAeAtInvoiceNumberCannotAuthorizeThisSifInvoice` és una nova regressió MySQL amb snapshot sintètic corromput, encara **NO EXECUTADA**.

**Altres pendents:** connexió amb la font corregida autoritativa de subsanació, entrada UI/HTTP real, els altres callers directes del servei, les tres PR #1296/#1313/#1316, tests MySQL8 i AEAT TEST. Sense merge, DDL, flags, FTP ni desplegament.
