# UC-074 — revisió acotada del circuit comú

**Data:** 26/10/2026 (Europe/Madrid). **Encàrrec:** acabar la revisió d’UC-074; UC-005/075/076 es revisaran posteriorment. **Base de la branca:** `6af451dafdce42539a04ead44adf78aa6b5c2fbd`; **main:** `0c7449ca7bbe28617bc52069cd2c8d7279f95809`. [Criteri de tancament aprovat i addenda de la responsable](../../../00-control/01-governanca/DEC-UC074-TANCAMENT-CIRCUIT-COMU-2026-10-26-01.md).

**Veredicte:** revisió de codi i contractes d’UC-074 lliurada amb troballes i proves locals. La implementació del circuit general continua **PARCIAL**: el productor existent aprova rectificatives, però no ofereix encara el recorregut complet de cas → proposta general → confirmació → derivació → resultat recuperable. Aquests són pendents de codi/integració, separats de la verificació d’entorn ajornada.

## 1. Dependències segons la responsable

| Cas d’ús | Estat informat | Tractament en aquesta revisió |
| --- | --- | --- |
| UC-001 | **IMPLEMENTADA**, segons la responsable | Reutilitzar-la com a sortida; no reobrir-ne l’auditoria ni acreditar-ne noves proves aquí. |
| UC-004 | **PENDENT D’IMPLEMENTACIÓ** | Registrar la dependència i representar la via com no disponible/revisió mentre no es connecti; cap simulació d’emissió. |
| UC-008 / UC-081 | **EN CURS** | Mantenir la frontera de revisió/incidència sense desenvolupar aquests UC en paral·lel. |
| UC-005 / UC-075 / UC-076 | **REVISIÓ POSTERIOR** | Comprovar només la frontera necessària d’UC-074; no certificar ni revisar íntegrament els executors. |
| Baixa UC-027/072 i canvi UC-026/071 | **FORA DE L’ABAST ACTIU** | Futurs consumidors del mateix contracte fiscal. Economia UC-006 separada. |

No s’equiparen aquests estats informats a validació independent del hosting, proves o deploy.

## 2. Codi existent que s’ha de preservar

| Bloc | Evidència | Estat real |
| --- | --- | --- |
| Productor dedicat de rectificació | `classify-correction.php:39–123`, `FiscalCorrectionClassifier::approveRectification` | Flag, HMAC/nonce, scope fiscal propi, transacció, font bloquejada, preflight d’executabilitat, fingerprints, auditoria i reutilització equivalent. **IMPLEMENTAT a main**, sense ser el classificador general de totes les vies. |
| Scope fiscal independent | `InternalFiscalCorrectionScopeResolver.php:11–56` | Scope derivat d’una allowlist de rols autenticats; no hereta un permís enviat pel navegador ni el permís d’execució UC-005. **IMPLEMENTAT**, amb configuració/validació de l’entorn separades. |
| Protecció de la font | `FiscalCorrectionSourceGuard`, `FiscalCorrectionSourceFingerprint` | Coherència de registre/font i empremta immutable. **IMPLEMENTAT** per a les vies cobertes; no convertir un rebuig d’aquesta via en una autorització automàtica d’una altra. |
| Consum de decisió aprovada | `FiscalCorrectionDecisionResolver`, frontera signada de `rectify.php` | Coincidència de factura, entorn, política, correcció i font; la frontera configurada exigeix fingerprints. **IMPLEMENTAT** en aquesta frontera, sense revisar ara tot UC-005. |
| Consulta Intranet | `InvoiceTreatmentReviewRuntime`, `InvoiceTreatmentReview`, proxy i JS propis | Lectura, context, documents, última classificació i esborrany temporal dels lots 1–6. **IMPLEMENTAT/PROVAT LOCALMENT**, però no envia fets ni aprova. |

No es modifica cap d’aquests serveis en aquesta revisió. Una aprovació no crea per si sola una R, un registre d’anul·lació/subsanació, un cobrament o una devolució.

## 3. Troballes i accions necessàries

| ID / prioritat | Troballa reproduïble o observada | Acció i propietari |
| --- | --- | --- |
| **UC074-R26-01 / P0** | `classify-correction.php:89–92` admet només `approve_rectification`; `FiscalCorrectionClassifier.php:334–370` fixa `decision=RECTIFICATION` a partir de tipus/mode/motiu aportats pel caller. No hi ha un contracte general de proposta per causa/cas ni un expedient de proposta vigent amb confirmació. | Completar el contracte canònic UC-074 de cas/proposta/confirmació/resultat, sense classificador a la UI ni API fictícia. Les altres sortides aprovades necessiten una frontera tipificada pròpia, no un fallback a R. |
| **UC074-R26-02 / P1** | La via alternativa `rectify.php?action=approve_classification` de main rep la versió de política del caller sense exigir coincidència amb la configurada. | **Ja corregit en #1296**, però no integrat al main observat. Consumir aquella correcció; no implementar-ne una altra aquí. Guard provat localment sobre el SHA de la PR. |
| **UC074-R26-03 / P1** | `FiscalCorrectionApprovalService.php:149–157` desa classificació/fingerprints/evidència però omet el snapshot `correction`. `InvoiceQueryService.php:180–195` necessita aquest snapshot per comprovar el fingerprint i marcar la decisió com disponible al consumidor existent. Una aprovació per aquesta via queda sense `ready_for_uc005_ui`, encara que la consulta retorni la classificació. | Reconciliar la persistència i la projecció entre les dues vies d’aprovació, amb regressió de productor/consumidor al front propietari. No relaxar la comprovació del fingerprint ni fabricar una proposta a partir de l’històric. |
| **UC074-R26-04 / P1** | #1313 desa `NO_FISCAL_EFFECT` sense `correction_fingerprint`, que no és un payload rectificatiu. El projector actual exigeix aquest camp abans de distingir el tipus de decisió (`InvoiceQueryService.php:167–172`), de manera que retornaria `null` i ocultaria aquest esdeveniment. | Projecció tipificada per decisió i proves del productor `NO_FISCAL_EFFECT` amb el lector. És un buit d’integració; el productor està actualment bloquejat per la troballa següent. |
| **UC074-R26-05 / P1** | #1313 instancia `FiscalNoEffectSourceUnavailableVerifier`, que rebutja 409 incondicionalment. El productor no és operatiu amb la font actual encara que s’activi el flag. | Connectar un verificador autoritatiu de l’operació, aportat pel seu propietari, amb versió/font/evidència i control de canvis. No substituir-lo per un booleà o una declaració del navegador. |
| **UC074-R26-06 / P2** | L’endpoint de classificació llegeix `php://input` sense límit abans de configuració/autenticació (`classify-correction.php:30`). | Límit de cos i rebuig abans de processar al **front propietari de l’endpoint #1313**; preservar el contracte i evitar una ruta competidora. Observació estàtica; no s’ha fet cap prova de càrrega. |
| **UC074-R26-07 / P1** | `InvoiceTreatmentReview` accepta només UUID/número; `InvoiceTreatmentReviewRuntime` exposa lectura. Els botons de proposta/confirmació continuen deshabilitats i no es crida cap executor. `SifInternalApiClient::approveFiscalCorrection` apunta a **`rectify.php`**, no al productor dedicat. | Connectar el consumidor al contracte canònic completat: fets autoritatius, proposta, confirmació backend, derivació i consulta/represa del resultat. No habilitar els botons només perquè existeixi un mètode d’aprovació parcial. |

Les troballes 03/04 es comproven amb el projector real sobre formes sintètiques dels esdeveniments; no s’ha executat la persistència dels productors. El lector actua de manera restrictiva davant evidència incompleta: el defecte és el contracte no reconciliat, no una execució fiscal indeguda demostrada.

## 4. Separació dels productors

| Via | Entrada / servei | Què cobreix | Diferència pendent |
| --- | --- | --- | --- |
| A | `classify-correction.php` → `FiscalCorrectionClassifier::approveRectification` | Aprovació humana de `RECTIFICATION`, R1/R3/R4, diferències/substitució; política del servidor i preflight específic de la correcció. | No és una proposta general basada en causa. |
| B | `rectify.php?action=approve_classification` → `FiscalCorrectionApprovalService::approve` | Aprovació amb evidència jurídica/fets, request funcional, lock per petició i fingerprints. | Guard de política de #1296; snapshot de correcció absent a la persistència. No s’ha acreditat paritat de totes les regles amb A. |
| C | Acció `approve_no_fiscal_effect` de #1313 | Política, scope i guard d’evidència de no-efecte fiscal. | Font real no disponible; lectura del resultat no tipificada al main observat. |

No es crea un tercer classificador per superar aquestes diferències. El treball de reconciliació correspon a UC-074 i als propietaris dels fitxers/PR identificats.

## 5. Proves locals i límits

S’han executat sis runners **existents**, sobre snapshots independents `git archive`, muntats només lectura i amb Docker `--network none`; PHP 8.4.27 amb mbstring/openssl/pdo_mysql. [Manifest de SHA i comandes](uc074-revisio-fonts-i-proves-20261026.json), [evidència consolidada](uc074-revisio-proves-20261026.log).

| Snapshot | Prova existent | Resultat |
| --- | --- | --- |
| Main `0c7449ca…` | Scope UC-074 | **7 PASS / 0 FAIL** |
| Main `0c7449ca…` | Guards fiscals de la frontera, incloses unitats de tipus/càlcul del runner existent | **27 PASS / 0 FAIL**; no és revisió completa d’UC-005. |
| Main `0c7449ca…` | Resolver estricte UC-074→UC-005 amb FakePDO | **14 PASS / 0 FAIL** |
| #1296 `77adaea3…` | Versió de política | **7 PASS / 0 FAIL**; prova la PR, no integra el guard. |
| #1313 `7039d528…` | Política/scopes de no-efecte | **13 PASS / 0 FAIL** |
| #1313 `7039d528…` | Evidència de font | **11 PASS / 0 FAIL**; no és un verificador d’operació real. |

**Total dels runners existents: 79 PASS / 0 FAIL.** Aquest resultat no valida el circuit general absent ni resol les troballes de productor/consumidor.

**Sonda addicional: 1 control PASS i 2 FAIL de contracte reproduïts**, exit 1: [diagnòstic offline](../../../intranet/tools/business-method-audit/uc074-reader-contract.php). Invoca el projector canònic pur amb les formes sintètiques fixades de les dues vies i #1313; no executa el constructor del lector ni cap productor/BD/HTTP. El productor dedicat amb snapshot passa; el productor alternatiu deixa `ready_for_uc005_ui=false`; el resultat de no-efecte queda `null`. És un diagnòstic explícit de l’auditoria, no una suite verda ni una nova política fiscal. Els pins de font detecten fixtures obsolets amb exit 2; si es corregeix un productor, cal revisar les formes fixades abans de reutilitzar-lo. Lint del diagnòstic **PASS**.

```sh
php intranet/tools/business-method-audit/uc074-reader-contract.php
# Exit 1 al tall auditat: 1 control PASS / 2 FAIL de contracte.
```

**NO EXECUTAT:** persistència real dels productors, transaccions/MySQL, HTTP/HMAC, concurrència distribuïda, flux fiscal complet, AEAT/PDF/SMTP i revisió interna completa d’UC-005/075/076. **PROVES D’ENTORN AJORNADES:** per quan la responsable pengi el codi; no s’exigeixen per continuar programant. No s’ha executat el runner general `run-uc005-tests.php`, que inicialitza una BD de test.

## 6. Tancament de la revisió i continuació de codi

**REVISIÓ ACOTADA:** acabada i traçable amb els límits anteriors. **IMPLEMENTACIÓ GENERAL UC-074:** encara parcial. Per completar-la, el lot propi següent és reconciliar/definir el contracte de cas/proposta/confirmació, la persistència/projecció tipificada de decisions i el consumidor amb resultat recuperable. Les correccions dels fitxers d’altres PR s’han de portar als seus fronts, sense duplicar-les.

**UC-001 implementada, UC-004 pendent i UC-008/081 en curs** es mantenen com ha indicat la responsable. La revisió posterior d’UC-005/075/076 continua separada d’aquesta conclusió; no es requereix reauditar-les ara per identificar el que manca a UC-074.

**DOCUMENTAT / PROVAT LOCALMENT:** fonts, conclusions i proves delimitades. **VERIFICAT EN ENTORN / ACTIVAT / DESPLEGAT:** no. Cap merge, migració, FTP, flag o canvi als serveis fiscals. Refs #1296 `77adaea33b8486e056159073189d4f3dee6d2c5c`, #1313 `7039d528ede10dc7e7fee99a364fef8d7d8ed7d2`, #880 `ce3f64160f71cb7ff30f89475e36744d76fcb600` reconsultades sense canvi. La ref no acredita estat OPEN; l’inventari global de PR continua limitat per l’accés API.
