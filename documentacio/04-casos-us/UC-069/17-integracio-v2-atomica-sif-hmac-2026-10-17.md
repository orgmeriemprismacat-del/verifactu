# UC-069 — Candidata conjunta UC004-V2: client HMAC, receptor SIF i consentiment atòmic

**Data:** 17/10/2026  
**Base:** `main@489c2bcff4a1dae1b95c369c171e817f199a1142`  
**Propietaris originals:** #944 (SIF/INTRANET UC-069) + #852 (transport UC004-V2) / #1064 (extracció selectiva).  
**Estat:** IMPLEMENTAT EN BRANCA / **DRAFT / NO-GO**, sense merge, proves d'entorn, DDL ni desplegament. No s'aprova cap política fiscal internacional ni activació de multireceptor.

## Composició real

1. **Client signat:** `intranet/SifInternalApiClient.php` des de #1064, blob `abca0a669daa2ba9f1c7c645135f26cd7ed5e360`; és la versió de #852 **excepte** l'operació escolar `manageGroupSchoolPayer` F-03. `test-uc069-signed-context.php` i el seu workflow importats sense canvis. La versió client envia `UC004-V2` per confirmar, consentiment JSON `true` estricte, país/província/identificador i cos HMAC signat; preview V1 només consultiva.
2. **Receptor i normalització SIF:** `sif/public/api/factures/before-payment.php`, `InvoiceBeforePaymentHttpInputValidator`, `InvoiceBeforePaymentProvinceInput`, `InvoiceBeforePaymentRecipientInput`. JSON `inscription_ids` ha de ser array real en el wire (no objecte `{"0":11}`), observacions UTF-8 canòniques, 500 caràcters, país explicitat, confirmació V2 exclusiva i consentiment literal. Imports comercials mai procedents del navegador.
3. **Preparació i traçabilitat:** `InvoiceBeforePaymentBillingPartyRepository`, `InvoiceBeforePaymentLegacyPreparationService`, `InternalInvoiceBeforePaymentScopeResolver`, `InvoiceBeforePaymentCommandService`. Reconstrucció WEB/INTRANET, província `OPERATOR_DECLARED`, perfil V2 congelat, fingerprint de servidor, rol HMAC autoritzat i revalidació abans de confirmar.
4. **Atomicitat d'emissió:** `InvoiceBeforePaymentFiscalConfirmation`, `InvoiceBeforePaymentFiscalConfirmationRepository`, `InvoiceBeforePaymentFiscalConsentGate` i `InvoiceBeforePaymentService`. El callback que grava el perfil immutable i l'auditoria es passa al **mateix `InvoiceService::issueInvoice` i s'executa dins de la transacció**; `assertRecorded` comprova versió, hash i auditoria abans del commit, inclosos replay i callbacks buits. Sense writer, runtime real rebutjat; l'excepció queda limitada a TEST CLI sintètic.
5. **Adaptador INTRANET:** `SifUc004IssueRequestValidator`, `SifUc004IssueCommand`, `SifUc004SessionContext` i la classe de data legacy necessària. El cos funcional de `intranet/ajax/alumnes/sifFacturaAbansPagar.php` s'ha portat de #944 **després del `503` literal i incondicional de main**, sense flag d'obertura. Ni una petició POST ni cap variable d'entorn salten ara aquest bloqueig.

## Preservació del main i procedència

Els dotze fitxers SIF del lot s'han publicat amb **blobs exactament idèntics** als de la PR #944 `46b942081cd3dfa3789f05efbeb1611371abb59e` revisada al tall. També els helpers INTRANET, els tests i el signador #1064 coincideixen amb les fonts referenciades. L'única composició textual específica és el proxy, que manté els bytes originals de main fins a `$root = dirname(__DIR__, 2);` i incorpora darrere el cos #944, mantenint el 503 inicial.

**Blobs de main preservats sense alteració:**
- `InvoiceBeforePaymentServerPayloadAssembler.php` `4d99829612c3f51a4b8e613694be99ece15d1fd8` (#871, imports exactes).
- `FiscalRecipientIdentificationBoundary.php` `18baaabd999c65a31ad5f10d9cb248bd982a3b3b` (#1063, IDOtro OFF).
- `InvoiceService.php` `c3fa418373b14752b1ad90b1e86c2776dfcd6127` (transaccions i altres canals).
- `registre-decisions.md` `1d524fe2f35e9ee732654266e356f7df650265e0` (#1065; document canònic no sobreescrit).

No s'han promocionat les versions antigues de les PR senceres, ni `original/`, `codi-drive/`, tarifes, Redsys, FACT_RELS, altres fronts o variables de desplegament.

## Proves i CI (estat real d'aquest lot)

- S'han importat exactament els runners de #944 de normalització HTTP, consentiment, preview, província, preparació amb fonts sintètiques, evidència de persistència/replay i cadena signada, així com proves del client #1064 i dels validors/procedència INTRANET.
- Workflow nou `.github/workflows/uc069-v2-atomic-integrated.yml`: matriu PHP 8.2/8.4, lint, verificació estàtica del **503 incondicional**, tests sense MySQL, test del client HMAC amb `php -n` i proves de paritat de fronteres.
- **EXECUTAT en aquesta revisió:** lectura dels fitxers exactes via GitHub, publicació selectiva, rellegida dels blobs i comparació amb main. **NO EXECUTATS ni acreditats:** runners de la nova branca en checkout complet, resultats CI de PHP, MySQL 8/dues connexions, locks/replay real, HTTP/TLS/CSRF/sessió, navegador, Redsys, AEAT XML/XSD, PDF/QR/custòdia, SMTP, flags o hosting. No reutilitzar els PASS històrics de #944 com a prova integrada.

## Punts bloquejants abans d'integrar el lot a main

1. **Runners i atomicitat real:** executar totes les proves del workflow i reforçar el contracte transaccional amb MySQL8 i dos processos (replay amb timeout, auditoria parcial, rollback si falla inserció, concurrència); comprobar que la migració `billing_profile_history` i l'índex de l'auditoria s'apliquen en l'entorn previst.
2. **Permisos i sessió:** completar comprovacions de rols reals amb `comprovarSessio.php`, CSRF i HMAC entre les dues aplicacions, sense desserialització permissiva. El literal 503 roman mentre no s'acrediti.
3. **Pantalla i rutes:** la UI, el JavaScript i els cinc endpoints auxiliars de #944 **s'han incorporat a la mateixa candidata** darrere dels primers bytes de `503; return;` de main, sense flag de publicació. La pàgina i el proxy tenen els camps fiscals V2 preparats, però els sis endpoints no són operatius. No es declara validat el flux navegador/document ni s'obre cap URL.
4. **Identificador estranger:** #942/#945 i #928 encara són propietaris del mapper AEAT, confirmadors WEB/PAY i PDF, CP no-ES i classificació internacional. No activar `IDOtro`, tipus 07 ni inferir residència/titularitat.
5. **Multireceptor:** #856 segueix sense productor de confirmació fiscal per inscripció ni executor N factures/1 CHARGE; #962 manté el fail-closed. No desbloquejar-lo per aquesta PR.
6. **Candidatures:** #1064 és font del client signat i queda **coberta funcionalment per aquesta candidata**, però no es tanca ni fusiona automàticament fins verificar el HEAD final i l'absència de deltes; #944 i #852 preserven els seus altres fronts. No crear implementacions competidores.

**Conclusió:** codi executiu del contracte signat i del receptor atòmic preparat de manera conjunta en una candidata revisable, amb tall 503 intacte. **UC-069 global continua PARCIAL / NO-GO d'operació.**


## Continuació de staging UI / sis gates (17/10/2026)

Després de preparar l'API i el signador, s'han portat al mateix lot: `intranet/alumnes-genera-factura-abans-pagar.php`, `intranet/js/alumnes-genera-factura-abans-pagar.js` i els cinc endpoints `ajax/alumnes/*` del P06 UC004. **Tots sis** preserven el prefix literal de main fins al primer punt executable de sessió/consulta; no s'ha copiat el gate configurable de #944, evitant obrir-los només amb una variable d'entorn. El JavaScript és blob exacte de #944 i inclou revalidació de fingerprint, canvi de receptor/província, consentiment i generació de preview; les rutes PHP són composicions `503` main + cos #944.

Comprovació estàtica contra GitHub executada **sobre els sis paths:** `unchanged503Prefix=true` i `noToggle=true` en tots sis, amb els SHA comparats i preservats. S'ha incorporat `intranet/tests/test-uc069-hard-503-release-boundary-no-db.php` per fer 24 probes CLI (`UNSET/1/true/0` × 6 rutes) abans de qualsevol connexió, més els tests Node `test-uc069-preview-boundary.cjs` / `test-uc069-preview-runtime.cjs` i el control de versió d'asset PHP. El workflow conjunt està ampliat, però **encara no s'ha executat una suite amb passos PHP/Node acreditats**. No hi ha navegador real, CSRF/session HTTP real, ni BD. Un PASS d'aquestes sondes no autoritza retirar els 503.

**CI de la primera publicació de #1067:** run `38988154635`, 8.2/8.4 `failure` amb `steps=[]`; reexecució també acaba `failure` sense passos reportats. És un bloqueig de plataforma/runner, no una prova funcional PHP executada ni un PASS.


## Convergència amb HEAD nous dels propietaris (17/10/2026)

Revisats els commits posteriors al primer tall:
- **#944** `07ddda9ca0fb12ec93b0eb1a04801ba07b773e1f`: +22 commits respecte a `46b942081cd3dfa3789f05efbeb1611371abb59e`. Sincronitzats literalment a la candidata `SifUc004IssueCommand.php` (blob `51090ba91cdae8ccfaeeffc2a5f7226332d7c6e6`), `SifUc004IssueRequestValidator.php` (`4f93735e920fb31bfebbeb80e0a78bf7a5969ce3`), `InvoiceBeforePaymentFiscalConfirmation.php` (`ad57984fe98c3185def0eb6e92992b8f241d7e3a`), `InvoiceBeforePaymentProvinceInput.php` (`9980a7dd7e15931ae999e6cad2f5d572d5611483`) i runners corresponents. La comanda exigeix ara signador V2 per **qualsevol** declaració de receptor o confirmació; la província rebutja caràcters XML il·legals, no només format invisibles.
- **#852** `ecd6e5e3d007b159d968ccfb402d3becd2a660ae`: adaptat el signador UC004 amb rebuig de caràcters Unicode no representables en XML per província i la regressió d'`U+FFFE/U+FFFF`. El nou client de la candidata és projecció **exacta del HEAD #852 sense el mètode escolar F-03**, blob `7fd094a189178639ad7b1a1858c627c97e58dfc4`; test HMAC `872e54544ccca87ca950953f5903b827384832fd`.
- **#945** `c2cc40db108b14ca2dca9d3401560b12736289b0`: els nous canvis observats són als tests/registre, **no** s'han promocionat els confirmadors WEB/PAY en aquesta candidata.
- **#856** `cf051a5c58995fc11f72293e2ad2583fe0f97e77`: ha ampliat guard i proves PACK, però no és una prova d'executor real N factures / un CHARGE; no obrir multireceptor.

**Proves noves importades:** `sif/tests/run-uc087-operator-xml-pure.php` i `intranet/tests/test-uc069-recipient-v1-gate.php`, més regressions del validador, consentiment i província del HEAD #944. El workflow propi inclou aquests casos. **Encara sense passos CI executats acreditats ni test E2E.** Aquests SHA fan de tall de la revisió; qualsevol canvi concurrent posterior requereix tornar a comparar abans de merge.

**Registre de decisions:** continua sent el de main, sense còpia de `registre-decisions.md` de les branques antigues. **No s'han modificat** originals, codi-drive, flags ni dades.


## Darrera observació CI del HEAD consolidat

Workflow `UC069 V2 atomic SIF and HMAC integrated offline`, run [38988740770](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/38988740770), jobs `117266130679` (PHP 8.2) i `117266130784` (PHP 8.4): `conclusion=failure`, **sense llista de steps ni runner identificat al resultat de GitHub**. No s'ha pogut acreditar execució de cap ordre PHP/Node del workflow; no atribuir aquests FAIL a defectes del codi ni convertir-los en PASS. Les verificacions pròpies d'aquest lot són les comparacions GitHub exactes i els guards estàtics indicats. Segueixen pendents execució real local/CI i probes MySQL/HTTP autorizades. No merge ni activació.

## Consolidació executiva final d'aquest increment · 17/10/2026

**Codi de PR #1070 i proves de #1071 consolidats literalment aquí, NO a main.** `InvoiceService.php` de main s'ha actualitzat **només** amb el guard de caller directe de #1070 (blob resultant `9389756dd09c028d1046a335c4bd52384b9d4946`); permet sense confirmació exclusivament compatibilitat CLI sintètica TEST, denega HTTP TEST amb 403 i exigeix `wrapForIssuer` + `assertRecorded` quan existeix la classe UC069. La resta d'operacions fiscals i de F-03 de main s'ha preservat. **Sis de sis fitxers** de #1070 comprovats byte a byte dins #1067.

La regressió apilada #1071 també hi és: **cinc executables/workflow byte-idèntics**, i el sisè dossier té una addenda marcada `SUPERADA PARCIALMENT`. Els FAIL antics del guard de V1 corresponen al blob `f1b14f3`, no al dispatcher actual `51090ba`; no continuar tractant-los com una incidència actual sense reexecutar.

**Exempció fiscal explícita:** el builder UC004 exigiex `EXEMPT + E1` en totals i cada línia; ja no infereix E1 quan la causa manca, segons la política documentada per #501. Codi `5d64e8c97ecc2e74309447557b436ad0ae4496a2`; [dossier específic](21-classificacio-e1-explicita-2026-10-17.md). L'assembler existent manté la classificació dels cursos documentats, que continua subjecta al criteri fiscal vigent i no és una nova aprovació del builder.

**Cinc runners oficials no-DB executats a PHP 8.4.24 -n sobre fonts exactes per hash Git:** V1 7/7 PASS, V2 9/9 PASS, input tipat 48/48 PASS, sessió/identitat 14/14 PASS, E1 20/20 PASS. **Total focal 98 PASS / 0 FAIL**. [Manifest amb ordres, SHA i limitacions](../../05-proves-i-evidencies/UC-069/2026-10-17-owner-v1-v2-and-e1-executed.json). Les classes de transport i sessió que alguns runners simulen són les dels seus dobles oficials; **no** és HMAC real, ni BD, ni suite completa de la PR. Els SHA d'execució són anteriors a aquesta addenda documental, però corresponen als mateixos blobs productius i de tests actualment publicats.

**CI remota després de consolidar**, runs 38990386382 (PHP 8.2/8.4), 38990386389 (V1/V2) i 38990386474 (guard central): `failure` amb **`steps=[]`** als quatre jobs examinats. **Cap execució de prova funcional remota acreditada.**

**Estat de publicació:** la candidata #1067 manté els sis `503` incondicionals en INTRANET. La #1069 és ara PR **DRAFT/BLOQUEJADA** que únicament proposa un gate futur desactivat per defecte; no fusionar-lo sobre la UI de #1067 ni activar-lo. #1070 i #1071 han quedat marcades `SUPERADA PER #1067`, es conserven obertes només per traçabilitat administrativa; no duplicar cap merge. #871/#1063/#1065 són ja a main.

**No-GO global fins:** prova conjunta SQL d'idempotència/rollback/locks sobre `sif_test` aïllat, sessió/CSRF/HMAC real, document/PDF/QR/AEAT, integració amb els confirmadors WEB/PAY, identificació internacional pendent i multireceptor #856 sense executor autoritzat. **No merge, FTP, DDL, flags ON, desplegament o emissions amb dades reals en aquesta continuació.**

## Increment no-DB · receptor V1/V2 i preflight fiscal (17/10/2026)

El SIF només accepta `UC004-V1` per a preview consultiu sense país/tipus/document fiscals nous, i preserva la província antiga. La versió V2 és obligatòria per a identificació fiscal i confirmació, també quan s'evita el proxy. Guard SIF `396b391e39fa82984986ee615c519d1cbc9733b1`, regressió focal **12/12 PASS** (abans 8 PASS / 4 FAIL) i regressió de parella INTRANET→SIF **12/12 PASS**, amb transport V1 doblat. [Dossier específic](22-sif-v1-i-preflight-evidencia-2026-10-17.md).

El preflight CLI d'UC004 comprova perfil fiscal, auditoria, columnes, índex únic i **InnoDB/utf8mb4**, amb resultat de 16 checks; denega `production` i noms d'entorn desconeguts **abans de cap connexió**. `InvoiceBeforePaymentEvidenceSchemaPreflight` blob `26c051dc0e8676f304b2729f819cbe3313489050`; CLI blob `86834c2a68f589b3c90bbadbfb1cd64f6116ebe3`; runner blob `ce1e796f9e2115b9fc66dc15b7677fd8d02a8869`. **17/17 PASS** amb PDO sintètic, simulacions CLI de DEV vàlid, auditoria absent, motor no transaccional, collation incorrecta, `prod` i `production`. [Evidència](../../05-proves-i-evidencies/UC-069/2026-10-17-preflight-fiscal-evidence-17-pass.json). No hi ha resultats de BD real, HMAC/HTTP real, PDF/AEAT ni CI remota acreditada; endpoints 503 i flags OFF. **No merge, DDL, FTP ni deploy.**
