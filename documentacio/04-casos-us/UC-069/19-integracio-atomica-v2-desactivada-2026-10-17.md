# UC-069 — Candidata integradora del contracte V2 i acceptació fiscal atòmica
**Data:** 17/10/2026. **Base de treball:** `main@489c2bcff4a1dae1b95c369c171e817f199a1142`.

## Estat i abast

**CODI CONSOLIDAT EN BRANCA, NO MERGED / NO-GO d'activació.** Aquesta és la composició selectiva de:
- #1064: client intern signat `UC004-V2` i test HMAC (derivat de #852 **sense** `manageGroupSchoolPayer` F-03).
- #1072: validador/inputs SIF UC004-V2 i punt d'entrada signat (derivats de #944).
- #944: preparació d'inscripcions/receptor, comprovació de preview, consentiment fiscal, callback transaccional, persistència/auditoria i replay; proxy, comandament, sessió i vista INTRANET.

L'assembleur de precisió monetària UC004 de #871, guard fiscal pur UC087 de #1063 i registre de decisions de #1065 **ja són a main i es preserven**, no es substitueixen. `InvoiceService.php` de main (**blob `c3fa418373b14752b1ad90b1e86c2776dfcd6127`**) ja admet el callback `beforeCommit`; **no** se n'ha importat una versió antiga de #852 o d'altres fronts.

## Codi i cadena de confiança proposats

1. El formulari construeix un preview basat en inscripcions i receptor verificat del servidor; país, província, tipus i document fiscal explícits són distingits i no s'infereixen de la residència. La UI no és autoritat de total, emissor o beneficiari.
2. El normalitzador INTRANET conserva l'array JSON real, comprovació d'actor/sessió, literal `confirmed_fiscal_snapshot === true` i context fiscal. `SifUc004IssueCommand` lliura l'ordre al client signat, sense reconstruir consentiment a partir del fingerprint.
3. El client HMAC #1064 transmet `UC004-V2`, la selecció, el fingerprint i el context confirmat; el receptor SIF #1072 revalida les dades i incorpora `actor_role`/`request_id` obtinguts de l'autenticació interna.
4. `InvoiceBeforePaymentCommandService` torna a preparar des de fonts autoritatives i compara el fingerprint; `InvoiceBeforePaymentFiscalConfirmation::fromPreview` exigeix receptor complet, procedència i actor/rol. En dades obsoletes retorna conflicte, sense crear una nova factura.
5. `InvoiceBeforePaymentService` impedeix emissió amb callback absent fora de proves CLI sintètiques; delega en el `InvoiceService` compartit amb callback **abans de COMMIT**. El callback registra un `billing_profile_history` immutable i un `sif_audit_event` lligats al UUID real i verifica el hash contra el payload d'emissió.
6. El replay exacte exigeix versió 1, hash i auditoria únics. Si hi ha una factura anterior sense evidència, discrepància o auditoria absent/duplicada, **no es fabrica consentiment retrospectiu**: conflicte/revisió.

**No s'ha activat cap endpoint**: en aquesta integració es conserva literalment el **503 incondicional original de main** a sis entrades HTTP INTRANET (pàgina, token, entitats, cerca, document i emissió), malgrat preparar-ne el codi que hi ha a continuació. Ni tan sols `SIF_UC004_INTRANET_HTTP_ENABLED=1` pot saltar aquest bloqueig sense un canvi posterior revisat i explícit.

## Procedència i absència de competència

| Tram | Font propietària | Estratègia |
|---|---|---|
| Signador `intranet/SifInternalApiClient.php` | #1064, blob `deb314ccf7842eb019d75688805e5485aff4e4af` | Promogut literalment, no inclou F-03 |
| Receptor SIF i verificació de JSON original | #1072/#944, `InvoiceBeforePaymentHttpInputValidator.php` blob `bf1823e4205f8900d11cb9afe017b7f24e8b2436` | Promogut literalment |
| Persistència fiscal | #944, `InvoiceBeforePaymentFiscalConfirmationRepository.php` blob `a9ec5a15c73132ce6278ec5548192f48fee67658` | Nou fitxer; evidència exacta abans de COMMIT |
| Consentiment fiscal | #944, `InvoiceBeforePaymentFiscalConsentGate.php` blob `34931684362d06c39f271065af90eb626f49f66d` | Nou fitxer |
| Servei d'emissió UC004 | #944, `InvoiceBeforePaymentService.php` blob `b01cc950b036ec6fdf7b335b6bdad7cc0d5143e8` | Canvi acotat a la capa UC004; motor compartit main intacte |
| Proxy, formulari i entrades INTRANET | #944 + portes 503 literals de main | Codi de darrere del gate del propietari, però bloqueig 503 preservat en lloc del seu flag activable |

`original/` i `codi-drive/` no es toquen. No es dupliquen #942/#945 en la normalització fiscal PAY, #856 multireceptor ni les modificacions bancàries/escolars de #852.

## Proves disponibles i NO executades

S'han importat literalment regressions de #944 per contracte HTTP, consentiment, actor, preparació, persistència/replay, emisor, sessió/INTRANET i del #1064 per HMAC. Afegits:
- `intranet/tests/uc069_integrated_boundary_static.cjs`: comprova 503 incondicional i les fronteres principals **només estàticament**.
- `.github/workflows/uc069-integrated-atomic-v2-offline.yml`: PHP 8.2/8.4, lint selectiu, Node i runners sense BD, xarxa ni secrets.

**Verificat realment en aquest tall:** lectura de refs i blobs GitHub, promocions selectives reconsultades per hash, preservació byte a byte dels preàmbuls 503 de `main` i de la resta del cos de la branca propietària. **NO EXECUTAT / NO ACREDITAT:** runners PHP/Node sobre checkout complet; MySQL 8 (taules, índexs, locks, dues connexions, callbacks i rollback), HTTP/TLS/HMAC real, permisos/sessions/CSRF reals, PDF/QR/XML/AEAT/SMTP, Redsys, PRE/PROD/DEV, migracions i concurrència.

## Condicions de tancament

No fusionar sense revisió del diff i prova nativa del conjunt; comprovar abans el DDL físic exacte de `billing_profile_history` i `sif_audit_event`, el callback dins de la mateixa transacció i l'evidència en reusos. En el pas d'activació caldrà acordar i executar proves autoritzades d'entorn amb els gates en OFF fins a GO explícit. La classificació `IDOtro` continua OFF i el suport N factures / 1 CHARGE de #856 no està implementat. Les decisions internacionals i multireceptor no s'aproven aquí.

**Conclusió:** integració de codi coherent **preparada en una única PR**, no prova ni deploy, i UC-069 global encara **PARCIAL / NO-GO**.

## Correcció posterior — consentiment literal a la frontera de comanda

**Defecte detectat el 17/10/2026, no presentat com a prova d'explotació:** el validador HTTP comprovava `confirmed_fiscal_snapshot === true` però l'eliminava del context normalitzat; `InvoiceBeforePaymentCommandService::confirm()` no l'exigia quan un caller PHP el cridava directament amb un fingerprint correcte. El proxy HMAC no era l'única frontera possible del domini.

**Correcció executable a aquesta PR:**
- El receptor `InvoiceBeforePaymentHttpInputValidator` només propaga el boolean literal `true` després d'haver-lo validat al missatge signat V2.
- El servei `InvoiceBeforePaymentCommandService::confirm()` **el torna a exigir abans de cap lectura SQL**. Valors absents, `false`, `1`, `"true"`, `null` o arrays es rebutgen amb 422.
- L'acceptació s'exclou del `preparationContext` abans de reconstruir el payload. Per tant, no altera el fingerprint ni les relacions/quantitats congelades; es manté al context de l'acceptació i auditoria.
- El preview consultiu no incorpora consentiment ni emet.
- Nou `sif/tests/run-uc069-direct-command-consent-no-db.php`, regressió de domini amb la preparació **real i final** i un `PDO` sentinella sense connexió, **9 comprovacions programades, NO executades** en aquesta sessió; test HTTP i fixtures d'integració adaptats. Workflow integrador ampliat.

**Validació efectuada:** les 8 invariants estàtiques del contracte d'entrada/servei/runner verificades contra els blobs publicats, totes satisfetes; **no equivalen a PASS de PHP natiu ni de BD**. El workflow `UC069 integrated atomic V2 offline` del HEAD intermedi tenia `failure` amb els dos jobs `steps=[]`; cap execució PHP acreditada. Cal reconsultar CI al HEAD definitiu.

**Bloqueig de release inalterat:** els sis `503` INTRANET continuen abans de dependències/config/sessió; no merge, SQL, flags, FTP ni desplegament.


## Continuació 17/10 · contracte transaccional i replay real dins de la seam de proves

- S'ha ampliat `sif/tests/run-uc069-persistence-no-db.php` de **20 a 23 casos definits**, verificant per construcció tres trams addicionals amb el **`TransactionRunner` de producció** i un `PDO` fals estricte que implementa `inTransaction()`: (1) commit de perfil + auditoria + postcondició; (2) excepció de l'auditoria que provoca rollback; (3) replay amb auditoria absent que preserva l'estat històric. Codi del runner blob `5f74249f76f4d06d2508c64fe6c46c7718529134`. **No s'han executat els 23 casos**.
- Nou `sif/tests/uc069_atomic_sql_contract_static.cjs` (blob `611fc40282c38fe6157f181166eade3596ca5cb1`) fixa onze invariants de declaració SQL, índex subjecte/versió, audit hash, locks, recompte d'auditoria, rol del `TransactionRunner`, callback de `InvoiceService` i presència dels casos reals. Les **11/11 inspeccions equivalents executades directament sobre el text i els SHA de GitHub** van donar resultat favorable; no és execució Node del checkout.
- El workflow inclou ara el control JS anterior, més el runner PHP de persistència ampliat i les regressions de consentiment de domini ja preparades. Últim run observat `38992250651`: PHP 8.2 job `117276963540` i PHP 8.4 job `117276963699` van fallar amb **`steps=[]`**; cap pas PHP ni Node executat.
- La migració `2026_09_15_000003_add_functional_audit_control.sql` de `main` defineix les dues taules i el `UNIQUE(SUBJECT_TYPE,SUBJECT_ID,VERSION_NO)`. **No hi ha acreditació que estigui aplicada** ni test MySQL8/concurrència/rollback real. Les proves natives i d'entorn continuen requisit del GO.

Aquests resultats **no substitueixen** el bloqueig incondicional dels sis endpoints INTRANET (`503`), ni impliquen merge, DDL, flags, AEAT, SMTP o desplegament.


## Continuació 17/10 · tancament de la frontera HTTP SIF

**Troballa:** els sis accessos INTRANET tenien un `503` incondicional, però `sif/public/api/factures/before-payment.php` conservava el recorregut signat executable directament. Un client intern autoritzat podria evitar els gates d'INTRANET; no és una prova de desplegament ni d'abús efectiu, però tampoc era un bloqueig total de release.

**Correcció publicada en aquesta PR:** el propi endpoint SIF retorna ara `503` incondicional amb `UC069_SIF_HTTP_RELEASE_PENDING` **abans** d'autoload, sessió, autenticació HMAC, configuració, connexions SQL o emissor. Cap variable d'entorn activa la ruta de manera accidental. El codi fiscal V2 segueix versionat **després** del `return` i necessita un canvi de release revisat posteriorment. La resta d'endpoints INTRANET romanen igualment bloquejats; **7 fronteres en total**.

**Proves afegides, no executades:** `sif/tests/run-uc069-sif-http-gate-no-db.php` cobreix GET, POST i POST amb variable d'activació `1`, exigeix 503 i cap dependència carregada; workflow de PHP 8.2/8.4 ampliat. Control estàtic JS ampliat. **7/7 inspeccions directes de fonts GitHub PASS**, però ni PHP ni JS han estat executats en un checkout complet en aquesta intervenció.

**Per continuar:** l'eventual prova integrada HTTP/HMAC/MySQL requereix autorització de test i canvi de gate, limitat a entorn separat sense dades o workers productius. Aquesta modificació no es pot confondre amb desplegament, prova bancària ni homologació AEAT.


## Continuació 17/10 · correcció dels runners i diagnosi SQL read-only

**Defecte de proves corregit a #1073:** el primer runner de consentiment intentava `extends InvoiceBeforePaymentLegacyPreparationService`, però la classe productiva està declarada `final`; PHP hauria rebutjat la definició abans de qualsevol assert. La nova versió (blob `5a0846616fc92c50885a4b9fcd34861a7346d1de`) instancia **la classe final real** i un `PDO` sentinella sense connexió que compta l'entrada a la primera consulta; comprova sis negatives abans de SQL, transport del `true` i preview consultiu. **9 casos preparats, NO executats contra el checkout complet**.

**Defecte potencial del workflow detectat localment:** en PHP 8.4 amb `php -n`, l'extensió PDO pot desaparèixer (`class_exists('PDO') === false`), tot i que la prova sigui «no-DB». Cinc runners usen classes `PDO`/`PDOStatement` per a la seam; ara s'executaran amb `php` normal i extensió `pdo_mysql` habilitada (workflow blob `680d0a3a6581b711adb0bb129fb095f6fade7e0a`). Es conserva `php -n` només als tests que no necessiten PDO, especialment el signador HMAC sense cURL. En runtime PHP 8.4 local s'ha comprovat el funcionament **del doble PDO mínim** (intercepció d'una crida `prepare`), **no** el runner integrat del repositori.

**Nova diagnosi física preparada, sense execució:** `sif/database/diagnostics/uc069_fiscal_confirmation_schema_readonly.sql` (blob `28eb5d154919783196cb049a3e9408ad6f57be48`). Retorna vuit comprovacions de `information_schema` per a taules InnoDB, columnes fiscals/auditoria, JSON, hashes i índex únic de `billing_profile_history`. **No** efectua DDL ni DML, no prova integritat de dades i no afirma que cap entorn tingui les migracions aplicades.

**Control estàtic renovat:** les vuit propietats principals de coherència de runner/final/PDO/workflow/diagnòstic s'han verificat sobre el codi actual de GitHub. La matriu Actions encara requereix runner real i passos executats; no hi ha PASS PHP 8.2/8.4 ni MySQL acreditat. Els 7 gates HTTP incondicionals continuen intactes.


## Continuació 17/10 · regressions de preview i Unicode

**Codi funcional ja consolidat a #1073:** la comparació amb #944 confirma que no queda cap fitxer de runtime propietari de #944 fora de la candidata. S'han incorporat els dos runners JS de #944 `test-uc069-preview-boundary.cjs` (blob `30110faf16c94374e082e3d3dd47c85bbaf4fbd0`) i `test-uc069-preview-runtime.cjs` (blob `f8bc670e38ab0d9c99af8d4da04b75249b24a948`), sense modificar-los: preview de receptor, invalidació de consentiment, rèpliques asíncrones obsoletes i edició documental. **No executats al checkout integrat.**

S'han incorporat també el runner de client V1 antic (corregit per incloure el `billing_country='ES'` obligatori abans del 503 de capacitat), la dependència `Date`, la regressió de SAPI de consentiment i la versió de l'asset JS V2, adaptada al `503` incondicional d'aquesta candidata. Tots connectats al workflow; no són PASS fins a execució real.

**Nou defecte compartit corregit:** `InvoicePayloadValidator::assertTraceMetadata()` a `main` i a #942 usava `mb_strlen` sense comprovar la seva presència. El recorregut UC-069 hi arriba amb `request_id` i `actor_role` explícits. Aquesta PR aplica **un únic hunk additiu** al validador compartit (blob nou `bbab9fe1a2c88afec1203a556309fec4547df543`), amb recompte UTF-8 exacte per `preg_match_all('/./us')` quan manca `mbstring` i rebuig de cadenes UTF-8 malformades. **No** es transfereixen les modificacions de validació fiscal internacional de #942 ni s'aprova IDOtro.

Runner nou `sif/tests/run-uc069-trace-unicode-no-mbstring.php` (blob `fe4a4670b494ec98f031852ad90d7987767997be`) amb 11 casos, invocat amb `php -n` al workflow. Prova local **només del patró UTF-8 de fallback** feta amb PHP 8.4 `-n`: `mbstring_loaded=false`, 80 caràcters comptats com 80, 81 com 81 i UTF-8 invàlid rebutjat. No prova el runner complet del repositori, `InvoiceService` ni SIF desplegat.

La substitució del fitxer compartit `InvoicePayloadValidator.php` a l'hora d'integrar #942 ha de conservar aquest guard sense `mbstring`. **No merge ni activació fins que es puguin executar les suites reals**; 7 gates HTTP incondicionals preservats.


## Continuació 17/10 · dependències compartides HMAC, registre i AEAT sense mbstring

**Revisió transversal de la mateixa cadena UC069:** després de la correcció del camp de traça fiscal a `InvoicePayloadValidator`, s'han identificat tres usos addicionals de `mbstring` sense protecció al recorregut real de factura:
- `sif/src/Service/InternalApiAuthenticator.php`: validació de l'actor signat amb `mb_strlen` incondicional. Corregit amb verificació UTF-8 i comptatge de caràcters exacte per PCRE quan falta l'extensió, mantenint límit de 120 i error 401.
- `sif/src/Repository/InvoiceRepository.php`: `mb_substr` incondicional sobre l'identificador de correlació en crear `factura_registre_control`. Ara valida UTF-8 i preserva els primers 120 caràcters complets per PCRE si cal. No canvia la numeració ni la cadena fiscal.
- `sif/src/Aeat/FiscalMapper.php`: límit de caràcters dels camps AEAT amb `mb_strlen` incondicional. Ara valida UTF-8 i compta Unicode sense mbstring. El cas de longitud superior conserva el missatge de validació anterior; el cas UTF-8 malformat s'informa separadament. **No** s'han importat els canvis internacionals de #942 ni s'ha habilitat IDOtro.

**Blobs del tall:** `InternalApiAuthenticator.php@23b43d847d8781e746d6571bc7c6f7dc31424ada`, `InvoiceRepository.php@00638065ba0d4d29d428172a344ccf1dbe3d0232`, `FiscalMapper.php@a0b56530be7573c3c60828609d4cdd7a4149fe36`. El canvi compartit a `FiscalMapper` i `InvoicePayloadValidator` és estrictament d'Unicode: **coordinar amb #942** en el futur merge, sense substituir cap mapper propi de la seva PR.

**Runners nous:** `sif/tests/run-uc069-aeat-unicode-no-mbstring.php` (sis casos de `FiscalMapper::textLength` real amb `php -n`, NO EXECUTATS) i `run-uc069-trace-unicode-no-mbstring.php` (onze casos de `InvoicePayloadValidator`, NO EXECUTATS). Al control estàtic s'afegeixen quatre invariants de text HMAC/registre/AEAT, i al workflow lint dels tres fitxers compartits més el runner AEAT.

**Execució local estrictament acotada:** PHP 8.4 `-n` confirma que 121 caràcters Unicode es poden truncar als primers 120 preservant UTF-8, i que els comptadors fallback de 80/81 caràcters rebutgen la longitud incorrecta; no és test de `InvoiceRepository`, `FiscalMapper` complet ni emissió real. No es fa cap DDL ni desplegament; la UC roman DRAFT/NO-GO per manca d'execució PHP integrada, MySQL, HMAC/HTTP/PDF/AEAT i prova d'entorns.


## Reconsulta concurrent de main · UC-019

Mentre es corregien els helpers transitius, `main` ha avançat de `489c2bcff4a1dae1b95c369c171e817f199a1142` a `013171efcc02ba0974211900107cf104375399a1` amb **15 commits** del front UC-019. Comparació GitHub de les llistes completes: **48 fitxers nous/alterats a main, 0 coincidències de ruta amb els fitxers modificats a #1073**. La reconsulta posterior mostra #1073 `mergeable=true`, però **això no certifica regressions semàntiques**: Redsys/CURS, el check de cobertura abans de cobrar i el worker de cobrament han de repetir-se en checkout integrat un cop CI funcioni.

No s'ha rebasat ni fusionat la branca, ni s'han sobreescrit les novetats d'UC-019. La PR roman `draft` amb set gates HTTP `503`; aquesta reconsulta no implica GO fiscal, MySQL, AEAT, Redsys ni PRE/PROD.
