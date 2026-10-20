> **Estat vigent de codi: [fase mínima coordinada 06](06-fase-minima-implementada-i-unicode-2026-10-16.md).** La fase mínima acordada UC-128 està IMPLEMENTADA EN BRANQUES: #945 WEB/PAY/SIF, #944 operador i #852 transport/emissor. El pendent anterior de transport està resolt a les candidates; validació d'espais Unicode corregida al mateix front propietari. **148 PHP + 88 render PHP PASS**, 69 SIF/67 INTRA i cadena signada 11 PASS amb signador 21 PASS. Integració i entorn pendents; normalitzador avançat ajornat. **SUPERADA PARCIALMENT** la manca de transport i els recomptes dels talls anteriors.

# UC-128 · Finalització del lot WEB/PAY i recuperació de dades fiscals

**16/10/2026. Main revisat:** `ac7ca979e6e9019bf425f60054038c9f60a8b6d4`. **Pare del lot:** `93825297c8bb1ababdb9eeb76475d4f3467f8468`, PR #945. Es continua la candidata existent.

**IMPLEMENTAT EN BRANCA el lot mínim WEB/PAY del UC-128.** La UC transversal segueix **PARCIAL** per la dependència INTRANET/transport del front #852/#944 i la validació d'entorn. No confondre aquest estat amb una UC integrada, verificada o desplegada. El normalitzador postal avançat continua **AJORNAT EXPRESSAMENT**, no és un pendent sobrevingut ni un motiu per reobrir aquest lot.

## Defecte reproduït i canvi executable

Amb una província ES buida, la versió pare denegava la confirmació i retornava un 409 genèric sense formulari editable. S'ha reproduït amb la plantilla PHP exacta: la nova regressió falla al control `automatic: correctable error`. No s'ha inferit el defecte d'una classe.

- `CourseBillingConfirmation::validationMessage` tradueix únicament errors coneguts del normalitzador fiscal a text d'usuari fix. No mostra missatges interns, dades d'excepcions ni errors d'autenticació.
- Les quatre pàgines `pagina_confirmar_facturacio_automatic/grup/pack/regal.php` tornen a mostrar el formulari amb **422**, avís accessible, dades introduïdes escapades i el mateix CSRF quan falla un camp fiscal corregible. El receptor fiscal no es substitueix per l'alumne i el pagador declarat GRUP/PACK es conserva.
- No es crea nonce/consentiment en aquesta resposta, no es presenta el formulari de pagament i no s'executa cap writer fiscal o bancari.
- La correcció torna a passar pel confirmador existent, amb token, identitat/import/scope, sessió i CSRF. **No es renova ni es fabrica un challenge**; un CSRF fals amb dades vàlides continua retornant 409. Els errors de token, sessió, lector/BD i abast comercial mantenen la denegació original.
- Es conserva el guard ES/província de PAY i SIF, el resum de província escapat, CSP estricta i comparació del snapshot congelat. No es canvien formats fiscals, tipus de document, imports, flags o persistència.

És l'aplicació de DEC-UC128-MINIM-2026-10-16-01 i la confirmació prèvia existent. No és una aprovació nova de fiscalitat ni una implementació postal avançada.

## Recorregut executable del lot

Dades autoritatives del canal → formulari fiscal editable → normalitzador PAY → error corregible amb el mateix formulari, o confirmació en sessió/nonce → pàgina resum → consumidor de pagament → confirmació signada SIF → revalidació provincial i d'abast → snapshot congelat. La creació d'intenció, callback, settlement, factura, documents i notificacions tenen els seus serveis i fronts propis; aquesta prova no els simula com a E2E verificat.

Per a intent ja congelat, una província/receptor/pagador/scope diferents requereixen reconciliació; no s'actualitza la intenció. Per a factura emesa, no es restaura l'editor legacy 410 ni es muta BILLING_* o PDF. Errors postemissió: UC-120/074/005.

## Proves d'aquest lot

[evidència de comandaments, resultats i blobs locals](../../05-proves-i-evidencies/UC-128/2026-10-16-recuperacio-formularis.json).

| Prova local PHP 8.3.6 / Python / Node | Resultat |
| --- | --- |
| UC-128 PAY 9 + SIF 11; UC-014 PAY 9 + SIF 9; delegació SIF 24 | 62/62 PASS |
| Regressions de sessió existents GRUP 11, PACK 10, REGAL 23 | 44/44 PASS |
| Total dels vuit runners PHP | **106/106 PASS** |
| Nou runner `python3 web/tests/uc128_form_recovery_test.py` | **60/60 PASS** |
| Quatre formularis, contracte CSP/POST/camps | **4/4 PASS**, Node natiu; node --check PASS |
| Sintaxi dels PHP carregats al checkout selectiu | **28/28 PASS** |
| Workflow YAML i presència del pas de recuperació | PASS |
| Control negatiu sobre les cinc fonts del commit pare | FAIL esperat: 409 genèric sense formulari de correcció |
| Compatibilitat pura amb Group/PackBillingConfirmationPolicy de #856 | **24/24 PASS**, separats del total 106 |

El nou runner **renderitza les quatre plantilles exactes**, amb tokens i confirmadors de sessió reals. Utilitza un arbre temporal, sessions de fitxer i claus/flags **sintètics dins dels processos de test**, que s'eliminen en acabar; no canvia configuració d'entorn ni activa cap flag real. Només els lectors/autoritzadors de dades i l'adaptador BD són dobles. Per variant comprova: formulari inicial sense nonce, província absent amb 422, conservació de camps/CSRF, set camps buits encara editables sense consentiment, contingut maliciós reescapat, CSRF fals amb dades correctes rebutjat i correcció posterior acceptada amb nonce i resum. **No és HTTP, navegador, SQL ni un test d'autorització del lector doblat.**

El workflow focal incorpora aquest runner, els tres runners de sessió existents i tots els seus paths/dependències de lint. No s'ha relaxat cap test anterior ni s'ha sumat dues vegades la prova de compatibilitat #856.

**NO EXECUTAT:** PHP 8.2/8.4 d'aquest lot, execució de tests remots acreditada, MySQL/locks, servidor HTTP/HMAC, navegador/CSP efectiva, Redsys/callback/worker, PDF/QR/XML/AEAT, SMTP i E2E. Proves d'entorn ajornades al final del desenvolupament; els PASS amb dobles no les substitueixen.

## Consolidació i propietaris

S'ha reconsultat el delta de #885/#899/#954/#934/#976/#944/#942: cap coincidència amb els cinc fitxers runtime modificats aquí. #942 continua cedint expressament els dos validadors compartits a #945. No s'han modificat fitxers dels altres fronts, original, codi-drive, SQL ni manifestos de desplegament.

- **#944@`4dfbfd507fd0c6f677f90fe08dfa7440c27d1886`**: captura provincial de l'operador i consentiment, implementats a branca. No donar-los per integrats.
- **#852** sí porta `intranet/SifInternalApiClient.php` i `sif/src/Service/InvoiceService.php`: propietat confirmada per la llista de fitxers, no només pel títol de la PR.
- **Defecte concret pendent del propietari:** `SifInternalApiClient::previewInvoiceBeforePayment` i `confirmInvoiceBeforePayment` no accepten ni incorporen `billing_province` al cos signat; confirm tampoc `confirmed_fiscal_snapshot`. Comprovat estàticament tant al blob main `fbca76559595e4649167b1caaa06c81fd45c4cb5` com al blob #852 `e7e98ef0e06931d7315c777ac4ff7c92e9d72b3f`. La UI i el SIF de #944 no completen el transport per si sols. **Prova d'acceptació del propietari:** capturar el cos abans de signar i demostrar província igual a preview/confirm, boolean estricte true en confirm i rebuig SIF si falta/divergeix; conservar rollback/replay. No s'ha creat una segona implementació del client.
- **#942@`b34cae5f7c7940c5bff24b8cacc34dc359067acb`**: identificació NIF/IDOtro i preflight internacional encara separats; cap suport internacional nou per aquest lot.
- **#856@`87fd02d5ba85e4db67459a2e6a4fd2c4fe4347a8`**: polítiques plurals GRUP/PACK. S'han provat els seus dos blobs `aed42eff8943f08a766d3824ec092414d611142e` i `5f8c9e987cb71ce02df832152e98d33d439772dc` amb el guard compartit de #945 en una còpia temporal; no s'ha fet merge ni s'ha desenvolupat a la seva branca.

## Estat de sortida

| Àmbit | Estat |
| --- | --- |
| Captura, mínims, confirmació, correcció d'errors i resum WEB/PAY | IMPLEMENTAT en #945, PROVAT localment |
| Revalidació provincial i immutabilitat d'abast SIF | IMPLEMENTAT en #945, PROVAT amb polítiques reals sense BD |
| Captura/confirmació d'operador i transport INTRA | Dependència #944/#852: transport pendent de codi; no duplicar |
| Geovalidació/normalització automàtica CP–població | AJORNADA per decisió; no activar ni inventar servei |
| Integració a main | PENDENT d'autorització expressa, cap merge efectuat |
| Proves d'entorn i desplegament | NO EXECUTAT / NO DESPLEGAT |

No queden canvis de codi propis identificats al **lot mínim WEB/PAY revisat**. La dependència INTRANET té un defecte de transport concret i propietari; per això **no es declara acabada tota la UC-128**. La matriu del dossier 04 queda **SUPERADA PARCIALMENT PER aquest lot** respecte a la recuperació 409 genèrica i els recomptes de proves; l'històric i la procedència es conserven.
