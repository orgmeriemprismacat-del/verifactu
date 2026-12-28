# UC-004 — Emetre factura abans de cobrar

## Recuperació de publicació postcommit · 28/12/2026

**Correcció sobre #2553 i les decisions de cobertura i correu únic:** una resposta perduda després del COMMIT podia recuperar la F1 amb UC069/ALTA i decisió de correu originals, però saltava la publicació postcommit. Amb decisió NONE no hi havia ni tan sols el worker de correu que pogués reprendre-la. La classe de recuperació continua de només lectura; les dues sortides de confirmació recuperada del controlador criden el mateix propietari d'enllaços, només després de prova exacta, si F1 continua ISSUED/PENDING, fora de transacció i amb gates existents. WEB es carrega al vol; qualsevol error deixa el resultat fiscal acreditat i estat REVIEW_REQUIRED. No es revalida una factura ja pagada o rectificada per generar una invitació nova; no rota ni reobre una revocació, no publica bearer a la UI, no envia un segon correu. La pantalla distingeix enllaç revocat, pendent de conciliació i liquidat.

Decisions existents: [DEC-INTRA-UC004-LINK-COVERAGE-2026-12-25-01](../../../00-control/01-governanca/DEC-INTRA-UC004-LINK-COVERAGE-2026-12-25-01.md), [DEC-INTRA-UC004-CORREU-UNIC-2026-12-28-01](../../../00-control/01-governanca/DEC-INTRA-UC004-CORREU-UNIC-2026-12-28-01.md). Sense canvi de regla fiscal, flags, ACL, migració o secrets.

**Proves:** lint PHP WASM dels dos fitxers i runner; 15 comprovacions SQLite aïllades `uc004-recovered-link-sqlite.php` inclosa reutilització real de fila de custòdia, revocació i fallada de dependència; 13 proves Node de pantalla, línies i readiness. No s'ha publicat un enllaç real ni executat cap HTTP/SMTP/Redsys, ni MySQL de hosting.

**Auditoria de límit V7:** `Uc004MultilineModel::assertIssueSupported` encara rebutja expressament tota alta UC004_MULTILINE_V1 i els consumidors directes/preflight/InvoiceService preserven la guard. Hi ha model, journal i projecció, però `Uc004MultilineCommercialBinding::bindStaged` exigeix arrels ja materialitzades i preu complet; no és l'alta inicial de descompte addicional PACK/GRUP. `Uc004MultilineUsocQuota` exigeix cas finançat i quota acreditada. No es pot convertir aquests consumidors en emissors inicials ni retirar la guard sense lligar el productor comercial inicial, ACK de WEB amb leases i titularitats de totes les línies a l'emissió. Els casos sense atribució externa acreditada continuen REVIEW. No es declara UC004 multilínia tancada ni GO de DEV/PRE/PROD.

## Pantalla directa: correu i resultat · 28/12/2026

Correcció de paritat amb [DEC-INTRA-UC004-CORREU-UNIC-2026-12-28-01](../../../00-control/01-governanca/DEC-INTRA-UC004-CORREU-UNIC-2026-12-28-01.md) (#2486): PAY ja retorna `mail_previews` amb HTML i fingerprint; la pantalla directa només mostrava text pla. Ara mostra l'HTML canònic en un iframe sandbox sense permisos, no ofereix un destinatari si falta HTML o fingerprint vàlid, i exigeix triar explícitament el destinatari o `NONE` (també quan l'enviament està deshabilitat). El resultat separa reserva de correu, decisió sense correu, revisió i estat desconegut, i mostra l'estat de publicació de l'enllaç sense construir ni revelar cap URL bearer. No altera PAY, les reserves originals, les ACL, els flags ni la barrera V7.

**PROVAT LOCALMENT:** `node --check intranet/public/js/alumnes-genera-factura-abans-pagar.js` i `node --test intranet/tests/uc004-direct-mail-preview.test.cjs intranet/tests/uc004-line-draft.test.cjs`, 10/10 PASS (VM, manipulació UI aïllada i contractes de línies; cap AJAX). **PENDENT:** visual i HTTP a DEV, SMTP, MySQL, Redsys i desplegament; no GO operatiu. FAC-009.

## Cerca parcial i càrrega estable · 25/12/2026

[DEC-UC004-CERCA-PREFIX-2026-12-25-01](../../../00-control/01-governanca/DEC-UC004-CERCA-PREFIX-2026-12-25-01.md): prefix literal validat (3–32), SELECT preparat, mateix filtre de cobertura; indicador sota els resultats sense moure el bloc. Node 11/11, PHP WASM 12/12 i lint PASS; QA amb dades DEV pendent.

## Paritat visual amb l’original · 25/12/2026

[DEC-UC004-UX-PARITAT-2026-12-25-01](../../../00-control/01-governanca/DEC-UC004-UX-PARITAT-2026-12-25-01.md): shell nou conservat; classes específiques independents de la portada, capçalera blava, cerca ampla, llistes i formulari agrupat, previsualització estructurada. Node 9/9 i lint PHP WASM PASS; QA visual i operativa DEV pendent.

## Shell nou i cinc endpoints · 25/12/2026

[DEC-UC004-SHELL-2026-12-25-01](../../../00-control/01-governanca/DEC-UC004-SHELL-2026-12-25-01.md): corregides totes les inclusions post-sessió; shell compartit, alertes i modals natius, selector d’entitat i assets locals. Node 8/8 i lint PHP WASM PASS; QA DEV/FTP pendent, cap flag activat.

## Càrrega inicial i 503 · 25/12/2026

**Seguiment #2265:** log DEV amb stage RENDER i hook fallback; el bootstrap compartit sobreescrivia `$root` i generava `app/app/`. Includes UC004 ancorats al directori del controlador, fases de diagnòstic diferenciades; Node 10/10 PASS offline, prova PHP preparada NV, retest DEV pendent. Increment FTP només `app/ajax/mostrarMain.php` si la vista privada anterior ja hi és.

[DEC-UC004-INITIAL-VIEW-503-2026-12-25-01](../../../00-control/01-governanca/DEC-UC004-INITIAL-VIEW-503-2026-12-25-01.md): correcció del render inicial sense Intranet.php, diagnòstic segur `INTRA_UC004_INITIAL_VIEW_FAIL` i panell d'error visible. 9 Node PASS offline, PHP/hosting NV; cap canvi de flags, permisos ni emissor. #2234 ja fusionada (GitHub; no acredita QA). FTP dels quatre fitxers runtime pendent.

## Confirmació del correu · 24/12/2026

[DEC-UC004-CORREU-EMISSIO-2026-12-24-04](../../../00-control/01-governanca/DEC-UC004-CORREU-EMISSIO-2026-12-24-04.md): UC004-V4 permet seleccionar responsable, gestió o sense correu, revisar i confirmar amb l'emissió; reserva atòmica i worker DEV dedicat, PDF verificat. La previsualització continua sense efectes. QA ajornat, sense activació ni desplegament.

## UI, responsable i correu · 24/12/2026

[DEC-UC004-CONTACTE-CORREU-2026-12-24-03](../../../00-control/01-governanca/DEC-UC004-CONTACTE-CORREU-2026-12-24-03.md): mateix estil dels apartats nous; escriptor d'entitats de Factura manual reutilitzat, amb edició només de nom, cognoms i correu del contacte i historial persistent. La mostra de correu usa el compositor de Factura manual; la previsualització no envia ni reserva cap notificació. `INTRA_MANUAL_ENTITY_WRITE_DEV_ENABLED=1` i permís de Factura manual si cal desar. No es canvien dades fiscals ni es bloqueja l'emissor pel fet que el writer no estigui disponible. QA ajornat, no desplegat.

## Accés transitori DEV · 24/12/2026

[DEC-UC004-DEV-RELEASE-2026-12-24-02](../../../00-control/01-governanca/DEC-UC004-DEV-RELEASE-2026-12-24-02.md): la candidata #2234 substitueix els hard-503 UC004 per un únic switch `SIF_UC004_TRANSITIONAL_DEV_ENABLED=1` a INTRA i PAY DEV; PAY amb `SIF_AEAT_ENABLED=0`. Inclou menú, ruta, cerca, entitats, token, emissió i document. QA ajornat, sense desplegament, ni activació, ni GO de fiscalitat real. Les evidències antigues de 503 són històriques.

## Mode transitori · 24/12/2026 — E_FACT independent

[DEC-UC004-EFACT-TRANSITORI-2026-12-24-01](../../../00-control/01-governanca/DEC-UC004-EFACT-TRANSITORI-2026-12-24-01.md): una casella opcional desmarcada per defecte, mateix circuit i PDF, EMESA_ABANS_COBRAMENT sempre 1, E_FACT 0/1. Contracte signat UC004-V3, preview vinculat a la marca i ID d'operació inalterat; no crea CHARGE ni nou emissor. V1/V2 sense marca continuen compatibles. 40 comprovacions Node passades (parcials), PHP CLI/MySQL/HTTP no executats, hard-503 intacte. #1982 i #781 continuen amb validació funcional/fiscal i d'entorn pendents, format electrònic estructurat separat futur.

## Integració de codi sobre main — 21/12/2026

La responsable ha autoritzat integrar les PR pròpies de Generar factura abans de pagar abans de reprendre la revisió funcional. La candidata recupera #1143 (27 rutes: 26 blobs exactes i aquest README amb la present nota) sobre `main@65b1043f5dd5230880f2a7c4ce910f4533b70ab5` i la precisió documental #1436 de la UC-069. **NO-GO d'activació:** no es retiren hard-503/410 ni es canvien flags, fiscalitat, AEAT/QR, entorns o DDL. Les indicacions anteriors «en branca» són històriques i queden superades només pel resultat de fusió que es verifici a GitHub. Les proves passades del 18–24/10 són evidència històrica, no proves reexecutades el 21/12. [Dossier de conciliació](2026-12-21-integracio-1143-1436.md). #1982 queda obert per a la revisió funcional conjunta.


## Evidència conjunta 24/10/2026 — coverage exacta 15/15 PASS

`run-uc004-coverage-pdo-no-db.php` **11/11 PASS** més `run-uc004-coverage-id-no-db.php` **4/4 PASS**, tots dos executats realment amb PHP CLI 8.4.24 sobre blobs Git exactes. **8/8 PHP lint PASS**, sense MySQL. [Manifest 15/15](../../05-proves-i-evidencies/UC-004/2026-10-24-coverage-combined-15pass.json). **SUPERADA PER aquesta evidència**, únicament respecte del recompte de proves d'aquesta passada, la fotografia inicial d'11/11; el detall anterior es preserva. Cap aprovació per obrir 503, fusionar o desplegar; UC-004 global **PARCIAL / NO-GO**.

## Revisió 24/10/2026 — errors PDO excepcionals a cobertura UC-004 (EN BRANCA)

La PR #1143 amplia `InvoiceBeforePaymentCoverageRepository::findClaims()` per retornar **503** tant si el SELECT retorna `false` com si llança `PDOException` (prepare/execute/fetchAll). **No** atrapa `PDOException` a `claim()`, perquè el duplicat UNIQUE de coverage ha de continuar arribant a `InvoiceService` i generar el conflicte fiscal previst (409). No es modifica el contracte funcional, l'SQL, ni els bloquejos HTTP 503.

**Proves nadiues noves:** `run-uc004-coverage-pdo-no-db.php` **11/11 PASS**, `php -l` **6/6 PASS**, tots sis Git blobs exactes; PHP CLI 8.4.24 sense BD. [Auditoria/recorregut](2026-10-24-coverage-pdo-exception-reconciliacio.md) · [evidència](../../05-proves-i-evidencies/UC-004/2026-10-24-coverage-pdo-exceptions-11pass.json).

**SUPERADA PER aquesta fotografia**, només per cobertura PDO i execució de prova, la nota anterior de 7/7 del 18/10. Les altres evidències es conserven amb el seu HEAD. UC-069 #944 continua sent propietària dels gates HTTP, receptor i consentiment. **UC-004 global PARCIAL / NO-GO**; MySQL/E2E, PDF/QR i entorns pendents, crash PDF expressament ajornat.


## Estat vigent 21/10/2026 — selector PDO completat en aquesta branca

**PR #1143 OPEN/DRAFT, sense merge.** La selecció WEB tracta com a **503** errors PDO tant per retorn `false` com per excepció en `prepare/execute/fetchAll`; conserva **409** per selecció vàlida absent/inconsistent, IDs exactes, límit 200, consulta read-only i gates HTTP 503. Comprovació real PHP CLI sobre blobs Git exactes: **13/13 PASS** (9 casos PDO + 4 IDs), `php -l` **3/3 PASS**. S'afegeix `.github/workflows/uc004-core-pure.yml` per a futurs cinc runners sense BD; **CI no acreditada com a executada**.

[Recorregut, decisions, procedència, dependències i proves](2026-10-21-seleccio-pdo-failclosed-i-portes.md) · [Evidència 13/13](../../05-proves-i-evidencies/UC-004/2026-10-21-selection-pdo-exceptions-13pass.json). **SUPERADA PER aquesta revisió**, només quant a la cobertura d'errors PDO del selector i les proves, la fotografia de 10/10 documentada més avall; no se n'esborra l'històric.

La #944 continua sent la propietària del receptor/confirmació fiscal, gates HTTP 503 i recuperació COMMIT+timeout. MySQL, concurrència, P06, AEAT/Redsys, SMTP i proves d'entorn **NO EXECUTATS**; PDF crash **AJORNAT**. **UC-004 global PARCIAL/NO-GO**.

## Revisió 21/10/2026 — selector WEB fail-closed (EN BRANCA)

**Main contrastat:** `bf492db536817dd200d075a8308df656cd75fb84`. **PR #1143 OPEN/DRAFT**: el selector WEB diferencia `prepare/execute/fetchAll=false` (**503**) d'inscripcions realment absents o inconsistents (**409**). Mateix SELECT i contracte d'IDs (màxim 200), sense escriure fiscalment ni activar les entrades 503. Proves PHP executades sobre blobs exactes: **10/10 PASS** entre sis PDO simulades i quatre regressions d'ID; suite MySQL/HTTP/E2E no executada. [Recorregut, propietat, SHA i dependències](2026-10-21-seleccio-pdo-failclosed-i-portes.md) · [evidència](../../05-proves-i-evidencies/UC-004/2026-10-21-selection-pdo-failclosed-no-db.json).

**SUPERADA PER aquesta revisió només quant a la comprovació de fallades PDO del selector i els resultats d'aquest sublot** la fotografia del 18/10. #944 UC-069 conserva propietat de confirmació fiscal/HTTP i gates 503. PDF crash continua expressament ajornat. **UC-004 GLOBAL PARCIAL / NO-GO**; sense merge, DDL, flags, FTP ni desplegament.


## Revisió 18/10/2026 — SQL fail-closed i decisions ja a main (EN BRANCA)

La #939 està **fusionada a main** i les decisions `FACTURA_RELACIONADA` són canòniques: **SUPERADA PER aquesta nota**, només pel seu estat, la indicació «#939 pendent» dels antecedents. La #944 continua oberta. La #1143 també comprova `prepare/execute/fetchAll` a coverage perquè un error PDO silenciós no es confongui amb claim escrit o consulta sense cobertura. [Recorregut, dependències i prova](2026-10-18-zero-relacio-legacy-i-estat-main.md). Sense activar HTTP 503 ni fer DDL.

## Sisena passada 18/10/2026 — origen de cobertura UC-004 (EN BRANCA)

Es valida també el `SOURCE_ID` de la taula de coverage **abans** del DML. L'origen INSCRIPCIO rebutja desbordaments, formats coercitius i duplicats normalitzats, preservant els identificadors correctes i els tests del selector/assembler. [Detall i proves](2026-10-18-zero-relacio-legacy-i-estat-main.md). Sense activar UI, HTTP ni cap control fiscal. La PR #944 continua propietària del contracte UC-069.

## Tercera passada 18/10/2026 — ID de matrícula des de consulta WEB (EN BRANCA)

S'ha contrastat `InvoiceBeforePaymentSelectionRepository@94ac88033ede44567d1deed0c78e55812f087fc0`: `normaliseIds()` convertia cadenes decimales massa grans a `(int)` abans de la consulta; també convertia el `ID` retornat per WEB sense verificar-ne el valor original. Aquest és un segon camí de pèrdua d'identitat, anterior a l'assembler.

S'hi ha aplicat parsing decimal/rang estricte: preserva les representacions històriques amb zeros inicials i espais als extrems, però rebutja identificadors invàlids, desbordats i duplicats després de normalitzar; errors 422 per peticions, 409 per files WEB inconsistents. No s'ha modificat el SELECT ni el model de dades. La regressió unitària nova entra a la suite per descobriment i té runner propi sense BD: `php sif/tests/run-uc004-selection-id-no-db.php`. **Codi publicat, execució completa sobre el HEAD pendent**; el 503 HTTP continua inalterat. Aquesta peça no és propietat de la #944.

## Segona passada 18/10/2026 — tipus i rang d'identificadors (EN BRANCA)

**Revalidació contra `main@f6bb6fc926494f4ce4bb77bff9c37a749f186116` (sense solapaments de fitxers fins a `main@59e0ef56ade92a3cc46469a287441e8de6736ce9`):** els 23 commits nous des del baseline anterior no modificaven els quatre paths d'aquesta PR. El lot reagrupa la correcció del marcador `FACTURA_RELACIONADA` i afegeix un guard estrictament sintàctic: no convertir IDs, any fiscal, mes numèric o `IDPAG` fraccionaris, científics, booleans ni desbordats a un altre identificador. Es conserven els valors de no-`IDPAG` `NULL`, `''`, `0` i `'0'`; un `IDPAG` present però invàlid falla 422, no es descarta silenciosament. Les edicions de mes alfanumèriques continuen admeses segons el tractament legacy existent.

No es canvien `InvoiceService`, UI/503, el registre de decisions propietat de #939, ni el flux fiscal de #944. Afegits quatre mètodes de regressió al runner UC-004 existent; execució completa del HEAD i proves d'entorn continuen pendents. **SUPERADA PARCIALMENT** la classificació anterior d'identificadors com a pendents de revisar; no se supera el NO-GO operatiu ni es pressuposa cap desplegament.

## Revalidació acotada del 18/10/2026 — marcador legacy zero (EN BRANCA)

**Base examinada:** `main@6d7e5b1195bd6b6c7a79166f973bcdd3b176fec6`. [Nova auditoria i regressió de relació legacy](2026-10-18-zero-relacio-legacy-i-estat-main.md). La candidata modifica exclusivament l'assembler UC-004, el seu test unitari i aquesta documentació; **no està integrada a `main`** mentre la PR sigui oberta.

S'ha constatat que la condició integrada rebutja `inscripcions.FACTURA_RELACIONADA=0` o `'0'` com a factura existent. La regla funcional expressament aprovada està registrada en una **branca aliena, #939**; no se'n duplica el fitxer de governança ni se la declara publicada a `main`. El canvi tracta `NULL`, `''`, `0`, `'0'` com a absència de *relació legacy*, sense suposar que no existeix factura ni cobrament al SIF: continuen obligatoris els guards de cobertura, idempotència i confirmació fiscal.

**SUPERADA PARCIALMENT**, si aquesta correcció s'integra: la consideració de `0` com a factura relacionada en l'assembler. No supera els bloquejos HTTP 503, l'acceptació fiscal d'UC-069, el cobrament del mateix UUID, l'ACL/PDF, el claim intercanal o les proves d'entorn. Es conserven íntegres les fotografies del 09/10, 13/10 i 14/10 següents.

## Revisió del 14/10/2026

**Tall:** `main@78e6878c15b86092f80fc294c69df74a97a77d6c`. **Estat:** consolidació acotada en branca, no acceptació operativa.

[Auditoria, recorregut, procedència, proves i pendents del 14/10](2026-10-14-auditoria-consolidacio-precisio-i-retirada.md).

La #822 ja està fusionada; la UI i l'API documental específiques existeixen a main, però conserven bloquejos 503. Aquest lot corregeix la precisió monetària a l'assembler UC-004 i promociona el tombstone 410 de l'emissor retirat. No restaura cap writer fiscal legacy ni activa la UI. Proves locals: 13/13 mètodes nous, 2/2 del parser existent, 2/2 sondes CLI GET/POST; MySQL/E2E/entorns no executats.

**SUPERADA PER la revisió enllaçada, amb abast limitat:** la presència de peces i els estats d'integració de les fotografies del 09/10 i del [dossier 13/10](2026-10-13-consolidacio-factures-consulta-documents-703-816.md). No se superen globalment la fitxa ni els seus criteris funcionals, no s'esborren les evidències datades i es manté el PDF crash ajornat. Les candidates obertes continuen separades de main. **UC-004 NO ACABADA; cap merge ni desplegament autoritzat per aquest lliurament.**

<details>
<summary>Antecedent íntegre del 09/10/2026 — no és l'estat actual de les PR</summary>

# UC-004 — Emetre factura abans de cobrar

**Tall de contrast:** 2026-10-09 · `main@eda2f15fb6dc3bef8a3d78313e5f86b4d905e660`  
**Estat:** **PARCIALMENT AUDITADA EN EL NOU ARBRE · NO ACCEPTADA OPERATIVAMENT**. No equival a prova, desplegament, homologació AEAT ni GO de preproducció.  
**Branca de represa:** `audit/uc-004-represa-2026-10-09`. No alterar `original/` ni `documentacio-pendent-validacio/`.

## Fonts i treball anterior reutilitzats

1. PR [#70](https://github.com/orgmeriemprismacat-del/verifactu/pull/70), [#111](https://github.com/orgmeriemprismacat-del/verifactu/pull/111) i [#134](https://github.com/orgmeriemprismacat-del/verifactu/pull/134): **fusionades**. La implementació incorporada a `main` és la base; no recuperar els seus HEAD antics.
2. PR [#166](https://github.com/orgmeriemprismacat-del/verifactu/pull/166): oberta, divergència amb `main` (comparació 09/10: 111 ahead, 233 behind); no és una integració segura.
3. PR [#221](https://github.com/orgmeriemprismacat-del/verifactu/pull/221): esborrany obert, 88 fitxers al diff i divergència amb `main` (201 ahead, 193 behind). Conté treball candidat important d'A004-P06, dels controls cross-channel i d'UML. **No fusionar completament**. Alguns fitxers compartits pertanyen també a UC-003/014/016/019/020 i AEAT.
4. La fitxa, matrius i UML històrics es conserven a `documentacio-pendent-validacio/06-fitxes-funcionals/uc-004.md` i `documentacio-pendent-validacio/07-uml-integrat/`. La seva existència no els converteix en vigents.
5. Fonts de codi: `original/intranet/ajax/alumnes/generaFacturaElectronica_Factures.php`, `codi-drive/intranet-actual/`, `sif/public/api/factures/before-payment.php`, `sif/src/Service/InvoiceBeforePayment*.php`, `sif/src/Service/InvoiceService.php`, migració UC-004 i proves existents.

## Quatre estats que cal conservar separats

| Estat | Determinació |
|---|---|
| ORIGINAL | Existeix codi original històric: el POST llegat invoca `Intranet::generarFacturaElectronica_Alumnes()`; no s'ha acreditat que sigui el desplegat. |
| ACTUAL PRODUCCIÓ | **NO VERIFICAT**: no s'han llegit manifestos d'instal·lació, hash de runtime, configuració ni evidències operatives de producció. |
| DESENVOLUPAT | **PARCIALMENT CONSTATAT** a `main`: emissió SIF, autorització interna, preview/fingerprint/confirm, claim específic i cua documental; altres peces només a la PR #221 o a còpies `codi-drive/`. |
| FINAL | Emissió fiscal verificable i segura entre canals, document PDF/QR disponible, cobrament posterior del mateix UUID i evidència E2E/concurrència/preproducció. **PENDENT**. |

## Fitxers d'aquest paquet

- [00 — Fitxa, fluxos i inventari tècnic](00-fitxa-i-inventari.md)
- [01 — Diagrames ACTUAL/FINAL contrastats parcialment](01-uml-actual-final.md)
- [02 — Traçabilitat, proves i criteris de tancament](02-tracabilitat-i-gates.md)

## Decisions d'integració del 09/10

- `sif/`: no moure ni duplicar; els serveis compartits es reutilitzen i qualsevol canvi funcional requerirà prova de regressió.
- `original/`: immutable. `codi-drive/`: evidència/versionat de contrast, **no** presumpció de producció.
- `intranet/`: **no traslladar encara** el bridge de `codi-drive/intranet-actual/` en bloc: falta inventariar includes, configuració, consumidors i el diferencial exacte respecte del que ja s'ha integrat per altres UC.
- La PR #221 aporta endpoints de polling i descàrrega UC-004 que **no figuren** al directori `sif/public/api/factures/` de `main` del tall indicat: recuperació **selectiva pendent**.
- `web/`, `intranet-alumne/` i `intranet-tutor/`: cap fitxer propi UC-004 promogut sense evidència de dependències.
- Aquest paquet incorpora únicament **documentació de contrast**, no declara proves executades ni cap merge funcional.

**Nota de coordinació:** abans de qualsevol merge, comparar de nou amb `main`, amb les PR obertes, i validar especialment `InvoiceService`, cobertura entre canals i el pipeline documental; els HEAD poden canviar per treball simultani de ChatGPT/Codex.

</details>

### 25/12/2026 · Circuit de quatre passos (revisió Meriem)

[DEC-UC004-QUATRE-PASSOS-2026-12-25-01](../../../00-control/01-governanca/DEC-UC004-QUATRE-PASSOS-2026-12-25-01.md): Inscripcions → Dades fiscals → Dades de la factura → Factura emesa. El responsable i la fitxa fiscal es carreguen abans de demanar preview V4; proposta CP només revisable, no domicili verificat. Curs i participants del resum autoritatiu, desglossament per matrícula i imports SIF, observacions automàtiques i marca abans del cobrament. Identificadors amb nom funcional, confirmació fiscal sense canvis. Target DEV canònic si falta URL explícita; mai PRE/PROD. Proves offline Node 13/13, PHP WASM 7/7 i lint PASS. QA HTTP/BD/PAY/FTP pendent; no s'activa cap flag.

### 25/12/2026 · Línia fiscal agrupada (UC004-V5)

[DEC-UC004-LINIA-AGRUPADA-2026-12-25-01](../../../00-control/01-governanca/DEC-UC004-LINIA-AGRUPADA-2026-12-25-01.md): una línia amb el nom del curs, «Realitzat per:» i tots els participants; detall addicional editable, sense convocatòria. Quantitat 1, total net de les matrícules. Un ORIGIN per matrícula enllaçat a la línia, `uc004_amount` en la relació congelada i verificable UC069. Cobrament i projecció ordinaris limitats per matrícula; contractes V1–V4 i factures històriques preservats. No habilita terminal especialista ni rectificacions complexes; QA real i validació fiscal pendents. Cap flag activat.

[DEC-UC004-COBRAMENT-RECTIFICACIO-2026-12-25-01](../../../00-control/01-governanca/DEC-UC004-COBRAMENT-RECTIFICACIO-2026-12-25-01.md): continuació de #2322, capçalera agrupada immutable, saldos i rebuts per matrícula, cobrament CURS i manual seleccionat, comprovació de sortides i rectificació total per diferències. Rectificació parcial/substitució i baixes que exigeixen cobertura exclusiva no resoltes; no GO, flags ni desplegament. 36 comprovacions PHP pures i lint PASS, QA física pendent.


### 27/12/2026 · Línia de factura i autorització PAY

[DEC-UC004-LINIA-ESBORRANY-AUTORITZACIO-2026-12-27-01](../../../00-control/01-governanca/DEC-UC004-LINIA-ESBORRANY-AUTORITZACIO-2026-12-27-01.md): esborrany informatiu d'una línia agrupada, dades automàtiques visibles i detall editable encara que la previsualització falli; confirmació exclusiva amb fingerprint SIF. Diagnòstic específic de rols PAY i dependència absent a partir de la referència DEV, sense canvi d'ACL/gates. Proves locals PASS; configuració efectiva i acceptació DEV pendents.

### 28/12/2026 · Materialització inicial V7

[DEC-UC004-MULTILINIA-ALTA-INICIAL-2026-12-28-01](../../../00-control/01-governanca/DEC-UC004-MULTILINIA-ALTA-INICIAL-2026-12-28-01.md): propietari inicial qualificat en DEV, materialització PACK/GRUP i quota USOC dins UC069/ALTA, ACK WEB recuperable. La barrera es conserva per als casos no qualificats (inclòs GRUP amb descompte addicional, famílies heterogènies o històric no conciliat). 12 PHP, 15 SQLite, 13 Node i lint PASS locals; QA real NV. Cap flag ni desplegament.

### 28/12/2026 · Famílies i arrels V7

[DEC-UC004-MULTILINIA-FAMILIES-2026-12-28-01](../../../00-control/01-governanca/DEC-UC004-MULTILINIA-FAMILIES-2026-12-28-01.md): materialització inicial de famílies disjuntes PACK/GRUP amb membres ordinaris, cobertura per membre, recuperació d'arrels acreditades i tarifa UC091 original separada del pendent efectiu V7. Es mantenen barreres USOC combinat, particions heterogènies sobreposades, històric no acreditat i contracte bancari opcional. Proves pures PASS; MySQL/HTTP/hosting NV, NO GO i cap flag.

### 28/12/2026 · Coordinació de particions / USOC / UC091

[UC004 V7 · Coordinació de particions fiscals, quota USOC i contracte bancari UC091](../../../00-control/01-governanca/DEC-UC004-MULTILINIA-COORDINACIO-2026-12-28-01.md): component fiscal tancat, quota USOC independent dins F1 heterogènia, banc UC091 amb deute corregit i històric acreditat; regressions locals 354 PASS, QA DEV física NV, cap flag. Els casos sense font real o amb més d'un cas USOC per F1 continuen separats o en revisió.
