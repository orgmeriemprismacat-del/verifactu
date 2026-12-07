# UC-074 — implementació del circuit comú, 26/10/2026

Implementació autoritzada a [DEC-UC074-IMPLEMENTACIO-CIRCUIT-2026-10-26-02](../../../00-control/01-governanca/DEC-UC074-IMPLEMENTACIO-CIRCUIT-2026-10-26-02.md), sobre els [criteris de tancament acordats](uc074-criteri-tancament-i-processos-20261026.md). Branca `feat/uc074-common-workflow-20261026`, base `7b29731d544cb33d945731b5d9a22ca4e6efe74a`. Complementa els lots 1–6; el seu estat anterior de proposta/confirmació absent queda actualitzat per aquest lliurament.

## Circuit implementat

La mateixa API canònica `sif/public/api/factures/classify-correction.php` incorpora `propose_case`, `confirm_case` i `case_status`. No es crea una taula fiscal a JavaScript ni un segon endpoint classificador. `FiscalCorrectionCaseRuntime` compon magatzem, font, política existent i adaptadors d’execució. Les regles de tipus/mode/imports de rectificació continuen en `FiscalCorrectionClassifier`, els builders i UC-005; les transicions de registre en UC-075/076.

`FiscalCorrectionCaseRepository` desa snapshots successius només a la taula existent `sif_audit_event`, recurs `FISCAL_CORRECTION_CASE`. No cal una migració nova. No actualitza snapshots anteriors. El lock funcional de proposta vincula actor, entorn i `operation_request_id`; el de confirmació vincula `case_uuid`. La seqüència és PROPOSED o REVIEW_REQUIRED → CONFIRMED → EXECUTION_STARTED → COMPLETED o EXECUTION_UNCERTAIN. Les transaccions fiscals pertanyen als executors: no s’emboliquen dins una transacció exterior incompatible.

Proposta: factura SIF, font d’operació, causa, fets, fonament i detalls tipificats. Imports sempre strings decimals; el backend rebutja floats, camps extra, rols, plans i arbres AEAT injectats. La factura, el registre immutable i l’estat de cua s’obtenen al servidor. La pantalla de revisió força `source_type=INVOICE_REVIEW`, amb `source_id` igual a la factura: no pot afirmar que és una baixa o un canvi de curs.

Confirmació: només `case_uuid`, `proposal_fingerprint` i `confirmed=true`. Política, caducitat de 15 minuts, propietari, entorn, fets/font i permisos es comproven de nou. La proposta pública mostra factura, receptor corregit, concepte, quantitat, base/IVA/total, tipus/mode i efecte fiscal net quan són aplicables. El total original de l’efecte de substitució surt de l’alta AEAT immutable, com a l’executor canònic; no de cobraments o sumes del navegador.

Execució: referència estable `UC074:<case_uuid>`, claus/hashes canònics i confirmació humana abans de qualsevol efecte. La consulta d’estat només recupera evidència: mai executa. Davant resposta perduda es reconcilia el resultat canònic abans de considerar el canvi de font produït per aquella mateixa execució. No es genera una referència nova ni es reintenta una emissió a cegues. El resultat fiscal persistit no acredita PDF preparat, cobrament o acceptació AEAT.

## Sortides i límits concrets

| Cas/font suficient | Resultat i servei reutilitzat | Abast d’aquest lliurament |
| --- | --- | --- |
| Correcció de receptor d’una factura apta | RECTIFICATION → UC-005 | Regla ja canònica R4/SUBSTITUCIO, import econòmic neutre; receptor i dades emeses validades pel builder existent. |
| Rectificació amb criteri jurídic explícit de persona autoritzada | RECTIFICATION → UC-005 | Via manual existent R1/R3/R4, DIFERENCIES/SUBSTITUCIO; snapshot congelat i validat. No s’inventa una correspondència automàtica causa jurídica→R. |
| Registre improcedent | ANULACIO → UC-075 | Mode NORMAL/RECHAZO_PREVIO/SIN_REGISTRO_PREVIO derivat de registre/cua; preview/transicions i creació canònics. No retorna diners. |
| Nou registre de subsanació amb dades emeses immutables | SUBSANACIO → UC-076 | Reutilitza íntegrament el contingut de l’alta i regenera flags/cadena amb el servei canònic. El resum humà no modifica receptor, concepte, quota o document. Correccions de contingut requereixen el seu lector autoritatiu i revisió d’UC-076/tractament pertinent. |
| Tancament de revisió documental sense cap canvi | NO_FISCAL_EFFECT → UC-074 | Productor #1313 i verificador concret del cas documental persistit, amb motiu DOCUMENT_REVIEW_UNCHANGED i operació INVOICE_REVIEW. No serveix de prova per executar una baixa/canvi. |
| Nova ordinària declarada des d’una revisió de factura | REVIEW_REQUIRED, destí UC-001 | Una referència comercial no conté necessàriament receptor postal ni payload fiscal complet. No clonar total/receptor ni deslligar pagament/cobertura dels fluxos propietaris. L’adaptador d’execució UC-001 existeix i valida scope/payload; aquest iniciador no produeix una proposta executable sense font autoritativa. |
| Emissió abans de cobrament | REVIEW_REQUIRED, destí UC-004 | UC-004 pendent segons la responsable; no se simula execució. |
| Causa/font insuficient o transició fiscal en conflicte | REVIEW_REQUIRED, destí UC-008/081 quan pertoqui | Traça durable i cap efecte alternatiu. No s’obre una incidència fictícia: els seus UC estan en desenvolupament. |

Els adaptadors de baixes UC-027/072 i canvis UC-026/071 han de proporcionar les seves proves i dades autoritatives i consumir aquest contracte. No estan implementats per aquest front. No s’accepta la mera etiqueta de baixa/canvi com a regla de rectificació o no efecte. L’emissió ordinària continua al productor propietari d’UC-001: aquesta dependència de negoci no és una prova ajornada del hosting.

## Consumidor Intranet i permisos

`factura-tractament.php` manté la consulta existent i carrega el mòdul fiscal només amb disponibilitat de configuració/dependències. `InvoiceFiscalCaseAccess` refresca sessió/rols i comprova `apartats.ROLS_EDITAR` real per `/alumnes/factura/`. El POST `ajax/alumnes/sifCasFiscal.php` exigeix mateix origen, AJAX, token CSRF amb finalitat `uc074_workflow` i JSON acotat. El client dedicat signa cos, actor i rols amb l’HMAC existent cap al path fix; sense redirecció ni reintent automàtic. Destí de desenvolupament PAY-DEV; loopback només en fixture explícita.

SIF deriva independentment l’scope UC-074 de la seva allowlist; per executar exigeix també el permís propi UC-005, UC-075/076, no efecte o UC-001. Un permís de lectura o un literal «Secretaria» del navegador no concedeix aprovació. Proposta i resultat públics ometen plans interns, proves privades, referències bancàries, XML i secrets. La pantalla invalida la proposta si canvien fets/factura i exigeix una casella desmarcada; evita respostes antigues i permet recuperar el mateix cas. La recuperació de sessió només desa identificadors, no fets ni dades fiscals. Una proposta caducada o no executable encara no iniciada permet preparar explícitament una proposta nova conservant l’esborrany; un cas confirmat, incert o completat no regenera automàticament la identitat funcional.

## Dependències, SHA i defectes de contracte corregits

Es consumeixen selectivament #1296 `77adaea33b8486e056159073189d4f3dee6d2c5c` (guard de política a `rectify.php`) i #1313 `7039d528ede10dc7e7fee99a364fef8d7d8ed7d2` (productor no efecte, política, scope, interfície/verificador i proves), sense merge. El manifest d’aquest lliurament registra blobs i SHA-256 finals i distingeix port exacte d’extensió. #880 continua sent la dependència propietària d’UC-005.

La prova del recorregut real UC-005 ha detectat també que `RectificationCommandService::prepare()` descartava el `source_fingerprint` verificat pel resolver estricte. L’adaptador ara conserva exclusivament aquest hash amb format validat fins al control dins del commit; no modifica el classificador ni les regles de tipus. La prova comprova emissió, graf, auditoria, document jobs, hash congelat i represa sense dobles escriptures. És una correcció necessària de frontera amb #880, no una reimplementació d’UC-005.

L’aprovació alternativa ara desa `correction`, necessari perquè el lector pugui verificar el fingerprint. El lector projecta NO_FISCAL_EFFECT amb el seu contracte tipificat, sense exigir camps de rectificació ni habilitar UC-005. Es conserva `operation_description`, camp admès pel productor que cal preservar per al hash. L’API classificador acota 128 KiB abans de configurar/obrir BD i normalitza errors inesperats. La via directa antiga de no efecte conserva el verificador no disponible de #1313; només el circuit de cas aporta aquí una font documental concreta.

El diagnòstic històric (1 PASS/2 FAIL) i les seves evidències no s’esborren. La seva descripció del tall anterior no és l’estat del nou runtime; els runners nous proven les correccions i declaren l’abast exacte de cada fixture.

## Escriptures i errors

| Component | Escriptures possibles | Recuperació |
| --- | --- | --- |
| Cas UC-074 | Append d’auditoria per proposta, acceptació i resultat | Locks funcionals, hashes i consulta del mateix cas. |
| UC-005 | Aprovació/traça i graf fiscal de rectificativa, document job segons servei existent | Mateixa referència, hash de payload i recuperació del document ja compromès. |
| UC-075/076 | Registre immutable, cadena/cua AEAT i projecció d’estat de factura segons servei canònic | Mateixa referència + request_hash, verificats abans de nova creació. |
| NO_FISCAL_EFFECT | Esdeveniments operacional i d’auditoria | Mateixa aprovació i proves de font/actor/entorn. Cap document fiscal nou. |

No hi ha escriptures noves a pagaments, banc, inscripcions, Moodle, correu o notificacions. Els executors rebutgen payment/refund/credit en plans fiscals. Una fallada abans de confirmar no genera efecte; després d’iniciar conserva EXECUTION_UNCERTAIN/STARTED recuperable i no exposa l’error SQL privat. Un canvi de font/política o caducitat exigeix una proposta nova abans d’un efecte nou.

## Configuració lliurada, sense activació

Els flags queden OFF i les allowlists buides. Configuració declarativa: SIF_UC074_CLASSIFICATION_ENABLED, SIF_UC074_WORKFLOW_ENABLED, SIF_UC074_POLICY_VERSION, SIF_UC074_CLASSIFICATION_WRITE_ROLES; SIF_UC074_RECORD_WRITE_ROLES per registres; flags/rols UC-005 i UC-001 existents; SIF_UC074_NO_EFFECT_ENABLED/WRITE_ROLES/REASON_CODES/OPERATION_TYPES per no efecte. Intranet: SIF_UC074_WORKFLOW_UI_ENABLED i URL/HMAC interns, amb scope/pins de lectura ja existents. DOCUMENTAR aquests noms no activa cap flag ni configura rols reals.

**DOCUMENTAT / IMPLEMENTAT en branca:** circuit comú i consumidor, amb les sortides suportades i límits anteriors. **PROVAT localment:** veure log i manifest d’aquest lliurament. **VERIFICACIÓ D’ENTORN AJORNADA:** sessió/rols reals, HMAC contra PAY-DEV, MySQL i concurrència real, AEAT/PDF efectius. **DESPLEGAT: NO.** Cap merge, FTP, migració, missatge a tercers o activació.

## Reproducció local

Amb PHP 8.4 i extensions del projecte, Node/Playwright i Chromium disponibles:

```sh
python3 sif/tests/run-uc074-common-workflow-local.py --php /workspace/cloud-setup/bin/php --output /tmp/uc074-local.log
```

Es pot substituir `--php` pel binari PHP de la màquina. El runner només fa proves pures, SQL FakePDO i HTTP loopback sintètic; no invoca els runners MySQL que refan esquema. Els resultats versionats són `uc074-circuit-proves-20261026.log` i `.json`. El manifest de fonts registra la identitat exacta del codi provat.

## Resultat local final del lliurament

- **PASS:** 22 suites del runner agregat, 646 comprovacions PHP, 79 grups de navegador i 141 comprovacions HTTP. Resolver estricte addicional: 14 PASS (total PHP 660). Lint: 41 fitxers PHP; sintaxi JS: 2 fitxers; diff-check PASS.
- **FAIL:** 0 en l’execució final. Els 2 FAIL del diagnòstic anterior continuen en els seus logs històrics; ara hi ha regressió amb productors reals que prova la reparació, no un simple canvi d’expectativa.
- **NO EXECUTAT:** runners MySQL que refan esquema, persistència/locks/concurrència de processos reals, sessió i rols de PrisMa, credencials efectives PAY-DEV, AEAT i generació PDF operativa.
- **PROVES D’ENTORN AJORNADES:** verificació al hosting quan la responsable pengi el codi. Cap migració ni activació feta per passar proves.

El SQL FakePDO comprova que els serveis reals escriuen i recuperen el graf/registre/cua/auditoria esperats, però no certifica transaccions o locks MySQL. El loopback HTTP comprova el canal real amb sessió/política i domini SIF sintètics; no certifica credencials/rols/hosting de PrisMa.

Publicació confirmada de la branca, commit de codi `534d61271c0cab6cfb70948c55cb67ed169fab20`. PR draft intentada però no creada: API GitHub denegada amb Forbidden; [estat de publicació i enllaç de comparació](publicacio.md).

## Addenda de fusió

La responsable autoritza ara la fusió amb main: [DEC-UC074-FUSIO-2026-10-26-03](../../../00-control/01-governanca/DEC-UC074-FUSIO-2026-10-26-03.md). El nou main `2743b689...` s’ha combinat amb la branca; registre resolt preservant ambdues aportacions. Nova execució: **22 suites PASS / 0 FAIL**, amb hashes i logs propis `uc074-fusio-*`. Es mantenen els límits funcionals, flags OFF i verificació d’entorn ajornada. El tall anterior de no fusió queda superat exclusivament per aquesta autorització.
