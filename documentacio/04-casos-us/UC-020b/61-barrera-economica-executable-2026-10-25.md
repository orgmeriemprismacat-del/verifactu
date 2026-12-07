# UC-020b · Barrera econòmica executable abans del repricing

**Data:** 25/10/2026, Europe/Madrid. **PR:** #1317. **Baseline fixat:** HEAD `7880b15daa1e6f1e1716e9be25f987288c8714d7`, main `175bb506144a2b13223f310a83e5a79e8eb4536f`, reconsultats abans dels canvis. **Commit de codi:** `308bd54d6fb5e1c737176c0d8320352ab5bc6963`.

Llegits AGENTS, registre de decisions, fitxes/dossiers i dependències del tall anterior. No hi ha nova aprovació de negoci: el canvi implementa la comprovació d'absència d'efectes econòmics ja exigida pel circuit pendent de #973/#1304. Es conserven els callbacks privats obligatoris i la denegació per defecte.

## Implementació nova connectada al circuit

`sif/src/Service/SensitiveDiscountEconomicEffectGuard.php` comprova les fonts canòniques del SIF independentment dels camps `UUID_INTENT`, `UUID_PAYMENT` i `UUID_FACTURA` nuls de l'operació:

| Consulta existent d'esquema, només SELECT | Àmbit de correlació |
| --- | --- |
| `redsys_payment_intent` | Matrícula, orígens CURS/INSCRIPCIO/UC116_DOC. |
| `enrollment_fund_movement` | UUID d'operació o matrícula d'origen/destí. |
| `fact_rels` | Origen acadèmic INSCRIPCIO. |
| `payment_transaction` | IDPAG reservat de la fila WEB, quan és positiu. |

Qualsevol fila provoca 409/reconciliació abans de canviar el preu o completar la projecció. No s'ignoren automàticament intents antics, reversions o vincles fiscals: la seva reconciliació no és una autorització implícita per reprendre repricing. Cap valor d'import/saldo del navegador es consulta per decidir-ho.

Prepare/execute/fetchColumn/SQLSTATE tècnics fallen tancats amb 503 neutre; SQLSTATE desconegut no prova absència. `00000` i `02000` són els estats de lectura buida acceptats. Identificadors i tipus d'origen es validen abans de consultar. Tots els paràmetres s'envien amb bindings. En transacció s'afegeix `FOR UPDATE`; les consultes no inicien ni confirmen transaccions alienes.

Connexió efectiva:

- **Preflight:** rellegeix `PAGAMENT` WEB i consulta els quatre ledgers quan correspon, a més de requerir el callback privat `no_economic_effects`.
- **Writer de projecció:** sota lock WEB rellegeix `PAGAMENT`/`IDPAG` i comprova els ledgers abans de CAS i rebut immutable. El callback `payment_fence` continua obligatori; no se'n dedueix l'èxit d'una consulta buida.
- **Finalitzador:** comprova els ledgers vinculats a matrícula/operació abans de marcar DONE; conserva fence privat, oferta fresca i rebut verificat. La consulta per IDPAG quan cal és responsabilitat de la font WEB verificada i del provider, no s'inventa un pagador al finalitzador.
- **Intake WEB existent:** denega una matrícula amb PAGAMENT diferent de zero o absent/malformat, abans d'associar-la a un expedient documental.

**IDPAG reservat no és cobrament:** el preflight anterior tenia una fixture amb IDPAG=901. Es conserva aquest cas quan PAGAMENT=0, i es comprova el ledger del pagador. La matrícula provisional nova continua amb IDPAG=0. No s'ha introduït una prohibició general dels IDPAG reservats ni un adaptador provisional→checkout.

El verificador de rebut i la recuperació de notificació post-DONE no s'han sotmès a una exigència general de saldo zero: han de poder verificar un rebut després d'un cobrament legítim posterior. No es reexecuta el finalitzador de preu en aquella recuperació.

## Proves natives i defectes reproduïts

PHP 8.4.27 i Node 24.19.0. PHP en contenidor **sense xarxa**, SIF_ENV=test, sense credencials de negoci. La baseline utilitza les quatre classes de producció exactes de `7880b15...` i els mateixos tests ampliats que el candidat, en un arbre temporal separat.

| Runner afectat | Baseline anterior | Final |
| --- | --- | --- |
| Preflight | 53 PASS / **7 FAIL** | **60/60 PASS** |
| Writer CAS WEB | 61 PASS / **12 FAIL** | **73/73 PASS** |
| Finalitzador SIF | 49 PASS / **6 FAIL** | **55/55 PASS** |
| Intake WEB | 39 PASS / **3 FAIL** | **42/42 PASS** |
| Guard econòmic nou | No existia | **105/105 PASS** |

Els negatius d'integració utilitzen callbacks privats sintètics que retornen true: demostren que una comprovació privada permissiva no pot saltar-se la nova barrera. Verifiquen que no s'intenta CAS/INSERT de rebut ni es marca cap feina DONE davant dels efectes detectats.

**Bateria final:** `php sif/tests/run-uc020b-offline-suite.php`, **41 runners PASS / 0 FAIL**. **Node:** 27 runners UC020 PASS / 0 FAIL. **Lint:** els 11 PHP del delta passen. **Selftest del runner:** 7/7 PASS. No es repeteixen ni se sumen aquí les bateries d'altres UC del tall anterior; els **49 paths protegits de main** continuen byte-idèntics.

[SHA de cada fitxer, fonts de baseline i resultats](../../05-proves-i-evidencies/UC-020b/2026-10-25-economic-effects/provenance-and-results.json). [Logs de baseline i final](../../05-proves-i-evidencies/UC-020b/2026-10-25-economic-effects/).

## Límit exacte

La barrera implementa una **condició necessària** de seguretat del repricing. No demostra per si mateixa un fence de tots els canals ni absència de carreres entre servidors. Per això els callbacks existents continuen obligatoris: no s'han activat, reemplaçat per true ni declarat completats.

Segueixen pendents les set polítiques privades aprovades, consentiment, contracte provisional→checkout, mapa de rols/grants, elegibilitat/prova documental, retenció, notificació neutra i fiscalitat de #1304. MySQL físic/isolament/locks/COMMIT reals, HTTP/HMAC/TLS/navegador, SOAP, Redsys, SMTP, factura/PDF/QR/AEAT i E2E no s'han executat.

**IMPLEMENTAT EN BRANCA / PROVAT EN DESENVOLUPAMENT. MAIN / VERIFICAT EN ENTORN / DESPLEGAT: NO.** No hi ha merge, DDL, activació de flags, FTP o desplegament.
