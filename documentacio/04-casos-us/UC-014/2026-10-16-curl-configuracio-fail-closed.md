# UC-014 — cURL configuració fail-closed (16/10/2026)

## Base i abast
Base `main@e786a4ce04e3d2664dbea5f1f80b87071cc5fcd7`. Canvi acotat al client PAY→SIF d'intenció de CURS i a la seva prova offline; no modifica servei fiscal, API, callback, worker, DDL, flags, SMTP ni altres UC.

## Regla vigent i recorregut
Es conserven `DEC-UC014-PAY-INTENT-2026-10-12`, `DEC-PAY-BILLING-CONFIRM-2026-10-12-01`, `DEC-GOV-2026-10-11-01` i `DEC-FRAC-2026-10-11-01..06`: entrada privada PAY, validació d'identitat/import/terminal i dades fiscals, POST HMAC HTTPS a `/api/redsys/course-intent.php`, creació/reutilització a SIF, Redsys i callback/worker. La resposta HTML no acredita el cobrament.

Defecte acotat: `web/SifRedsysCourseIntentClient.php` ignorava el retorn de `curl_setopt_array()` i podia invocar `curl_exec()` quan el transport informava que no havia pogut aplicar les opcions. Correcció: comprovar `=== true`, tancar handle i rebutjar abans d'enviar res. No es pressuposa que hagi passat a producció. La prova utilitza fake cURL, força retorn `false` i exigeix cap execució de transport i handle tancat. Les opcions HMAC, TLS i timeouts es mantenen.

## Proveniència i classificació
- `web/SifRedsysCourseIntentClient.php`: ja consolidat des de #874 per #913, blob base `a73b5e5c2c778aee88b9a0b6a3530b37da96c0af`; **adaptat** només al tractament de fallada de configuració.
- `web/tests/uc014_course_intent_client_contract_test.php`: prova ja integrada des de #913, blob base `d02f0eaae0e736acb644d7bb90b75430f7729ade`; **adaptat** amb regressió.
- `original/` i `codi-drive/`: no modificats. Les divergències del client canònic actual respecte als antics no són regressions presumptes; no es promociona codi antic.
- #835 precisió monetària, #838 writer de `fact_rels`, #875 DS_ORDER, #909 notificacions, #885 candidata antiga: propietaris/dependències separats. #812/#898/#901/#904/#913 ja integrats en `main` a la base. No duplicar-los.

## Errors i recuperació
Una fallada d'opcions cURL rebutja l'operació sense transportar-la i retorna excepció al controlador PAY. Aquest error no prova ni un càrrec ni una factura; el controlador ha de conservar la recuperació existent. No es crea un nou intent per reintentar cegament una operació amb resultat incert. Les excepcions de timeout de transport després d'iniciar una petició segueixen requerint reconciliació i el contracte SIF vigent.

## Verificació
- Revisió estàtica: **PASS**, les dues modificacions preserven els guardes previs i només afegeixen fail-closed i regressió.
- Prova offline `php -n web/tests/uc014_course_intent_client_contract_test.php`: **NO EXECUTAT** en aquesta sessió; el connector GitHub no és executor PHP. La prova exigeix CLI sense extensió cURL.
- Lint PHP, suites completes, CI, MySQL, navegador/Apache, Redsys sandbox, SMTP, PDF/QR i AEAT: **NO EXECUTAT**.
- Cap migració, merge, FTP, desplegament o activació de flags.

## NO-GO i proves posteriors
Revisar la PR i executar regressió offline i lint en executor aïllat. Després, comprovar el circuit WEB-DEV→PAY-DEV→SIF DEV amb dades sintètiques i flags expressament autoritzats, seguint `09-verificacio-e2e-checkout-pay-2026-10-12.md`. No fer servir BD real/productiva com a executor de tests destructius. El dump històric poblat del 13/10 no implica el writer futur WEB–SIF.

## Reconciliació postmerge 16/10/2026 (sense alterar el patch runtime)

Després de l'auditoria inicial, `main` ha incorporat les PR #949, #835, #838, #875 i #909, fins a `main@ec5b776ce2a7c9146a2577744c2adc0c705aa092`. La mateixa branca #947 s'ha reconciliat amb aquest `main` conservant els seus tres paths, sense sobreescriure les integracions: merge de dos pares `d6c1c182d71a000fa267355bc53bbb4a62b3a28f`; arbre basat en `main` amb els blobs originals de #947. El `git compare main...head` en aquest tall conté només client, contracte offline i aquesta nota (sense altres deltes històrics). **Aquesta reconciliació només actualitza la branca; no fusiona #947 a main.**

#949 (preflight/comprovació de visualització), #835 (precisió fiscal), #838 (outbox WEB), #875 (DS_ORDER i caducitat) i #909 (SMTP abans de claim) ja no són funcions absents ni PR pendents de promoció. El defecte específic de `curl_setopt_array` continua corregit **únicament en aquesta PR** mentre no es fusioni. Els flags de #838 romanen apagats i la seva migració continua sense execució acreditada.

Les suites PHP/Node i la verificació d'entorn segueixen **NO EXECUTADES PER AJORNAMENT EXPRESSAMENT DEMANAT**. No confondre revisió de blobs, comparació d'arbres o verificació de mergeabilitat amb una prova funcional. Cap FTP, BD, Redsys, AEAT, SMTP ni activació real.

## Enduriment del checkout posterior a la intenció (16/10, mateix lot)

La inspecció del consumidor `web/pagina_efectuar_pagament_automatic.php` ha detectat un segon defecte: la comparació de `$sifCourseIntent['billing']` amb la confirmació fiscal privada es feia **després** de `PayCourseReturnContext::remember()` i un cop iniciat el render HTML; una discrepància podia provocar un error no gestionat després de crear el selector de retorn, sense pàgina de recuperació coherent. A més, un camp `billing` explícit amb tipus no-array quedava ignorat.

La comprovació s'ha mogut al `try/catch` que crea la intenció, **abans** de crear/desar el selector de retorn o començar l'HTML. Quan SIF inclou el camp `billing`, se'n valida el tipus i la igualtat exacta dels vuit camps amb la versió fiscal confirmada. Si no coincideix, el controlador falla tancat amb el 503 genèric ja previst, sense generar el formulari Redsys. Per al CURS ordinari, SIF pot no retornar `billing`: l'absència segueix admesa, ja que la confirmació fiscal de l'intent i el snapshot SIF es mantenen obligatoris.

Fitxers addicionals adaptats en aquesta PR: `web/pagina_efectuar_pagament_automatic.php` i `web/tests/uc014_billing_checkout_wiring_test.cjs`. La regressió de wiring exigeix la seqüència `client->create` → control del `billing` eventual → `PayCourseReturnContext::remember` → signatura del formulari. Ni els handlers de cobrament, ni els workers fiscals, ni el retorn autenticat es modifiquen.

**Verificació:** revisió estàtica de l'ordre i de la ruta de recuperació; proves de regressió, PHP lint, MySQL/HTTP/Redsys i entorns **NO EXECUTADES** per ajornament exprés. No és autorització de merge ni de desplegament.

## Inicialització de la pantalla de pagament de CURS (16/10, mateix lot)

`web/PagamentCursAutomatic.php::mostrar()` feia servir `$vistaPag .= ...` en totes les vies (curs pendent, validació acadèmica, saldo liquidat) sense inicialitzar la variable. Això pot generar `Undefined variable $vistaPag` a PHP abans de generar la plantilla, i segons la configuració del gestor d'errors pot interrompre la pantalla. **Correcció:** inicialitzar `$vistaPag = ''` abans de la primera concatenació. Manté íntegres les regles de preu, fraccionament, JASOM i l'HTML que se'n deriva; no reserva places, crea cobraments ni modifica BD.

`web/tests/uc014_billing_checkout_wiring_test.cjs` incorpora una comprovació estàtica d'ordre entre la inicialització i el primer `$vistaPag .=`. Aquest canvi es compara amb el canònic revisat a `main` (blob anterior `635f18db89fc1f19ac248a00d73360d6175d3054`), **sense promocionar** codi de `codi-drive` o `original`. Proves PHP/Node i E2E: **NO EXECUTADES per ajornament exprés**.

## Identificadors del lector PAY sense precisió perduda

`web/PagamentCursAutomatic.php::__construct` feia servir `mysqli_stmt::bind_param("d", $idPag)`, que converteix l'identificador d'inscripció/pagament a double abans de comparar-lo en SQL. Per a un IDPAG amb molts dígits, els decimals binaris no poden preservar tots els enters de 64 bits i poden consultar una altra fila. El lector canònic utilitza ara `"s"` per a la consulta preparada per IDPAG, i `"i"` per als IDs enters d'inscripció a `recent_titulat`. No es modifica la consulta de curs/edició ni es restauren vies legacy.

S'ha retirat també l'`echo $idPag` del cas de múltiples inscripcions retornades: la consulta continua rebutjant la situació, però no escriu l'identificador a la resposta abans d'emetre l'excepció. La regressió de wiring fixa aquests bindings i l'absència d'aquest `echo`. El canvi és exclusivament del lector/presentació de CURS, no del model d'IDPAG, ni de la numeració fiscal o dels imports.

**Proves:** no executades per ajornament exprés; regressió versionada per executar amb la release aïllada.
