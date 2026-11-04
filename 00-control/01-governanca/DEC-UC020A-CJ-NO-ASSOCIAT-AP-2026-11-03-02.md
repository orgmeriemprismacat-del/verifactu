# DEC-UC020A-CJ-NO-ASSOCIAT-AP-2026-11-03-02 · Avís de Carnet Jove no associat amb tarifa Alumne PrisMa

**Data:** 03/11/2026. **Àmbit:** UC-020a, inscripció individual WEB. **Estat:** ACORDADA per indicació expressa de la responsable sobre el comportament real de WEB-DEV. **Relació:** [DEC-UC020A-PREU-CJ-NO-VERIFICABLE-2026-11-03-01](DEC-UC020A-PREU-CJ-NO-VERIFICABLE-2026-11-03-01.md) resol errors *tècnics* de verificació; aquesta decisió tracta només el resultat explícit `false` del proveïdor.

## Incidència i regla

Quan el proveïdor de Carnet Jove confirma que el document no hi figura (`false`), el resolver PHP continua correctament fins a Alumne PrisMa (`TIPUS=1`) i, si no és elegible, fins a la tarifa ordinària (`TIPUS=0`). Però el resultat final del preview perd la procedència negativa de CJ; l'usuari veu només el missatge de l'altre descompte.

**La responsable exigeix mantenir els dos fets a la vista:** «No hem pogut verificar que el teu NIF/NIE estigui associat a un Carnet Jove» i, si escau, «s'ha aplicat el preu de descompte d'alumne». Es conserva la desmarcació del checkbox de Carnet Jove, perquè no s'ha reconegut el descompte `TIPUS=2`.

1. Només `false` literal de la resposta SOAP validada pot retornar la marca de procedència `CJ_NOT_ASSOCIATED`; no fer-ho per un 503, timeout, credencial absent o resposta desconeguda.
2. `calcularPreu.php` segueix retornant els quatre camps canònics (TIPUS, import, missatge curt, missatge modal) amb un **cinquè camp opcional no personal** per al resultat explícit `false`. La tarifa AP o ordinària l'acredita sempre el servidor; no s'inventa un tipus o un preu per fer aparèixer el missatge.
3. El frontend conserva l'estat comercial `TIPUS=1` i l'import verificat. Si hi ha la marca negativa CJ, mostra el missatge entre parèntesis al costat del preu i, al modal informatiu, el text en negreta seguit de l'avís que s'ha aplicat el descompte d'Alumnes PrisMa.
4. Si no hi ha dret a AP, mostra la tarifa ordinària, la nota entre parèntesis i l'avís de CJ no associat; no presenta un descompte inexistent. La casella CJ queda desmarcada en tots dos casos.
5. Amb CJ vàlid (`true`) no s'afegeix cap advertiment; quan el checkbox CJ no s'ha sol·licitat no es consulta el servei ni s'emet la marca. Un resultat contradictori (marca negativa CJ i `TIPUS=2`) es rebutja visualment.
6. Els errors tècnics de CJ conserven la **segona consulta de preu independent** definida a DEC-01, no esdevenen denegacions. Les excepcions SQL o preus no confirmats continuen bloquejant el checkout. El POST definitiu `CourseRegistrationPriceGuard`, Redsys i SIF romanen sense canvis.

## Implementació, proves i estats

- `web/public/ajax/calcularPreu.php`: marca no personal exclusivament en denegació explícita.
- `web/public/js1619773569/mostrarInscripcions.min.js`: avís en preu i modal, tarifa verificada intacta, checkbox desmarcat.
- `web/public/pagina_inscripcions.php`: nova versió de bundle per evitar JS antic de navegador.
- `web/tests/uc020a_preview_carnet_jove_offline_test.php`: expected outputs del PHP real amb stub SOAP i BD (no real).
- `web/tests/uc020a_cj_unverified_ap_price_browser_no_db.cjs`: regressions V8 amb API simulada; inclou resposta explícita negativa amb AP i ordinària, CJ real i error tècnic.

**DOCUMENTAT:** sí. **IMPLEMENTAT:** candidat en PR #1505 (DRAFT, no merge). **PROVAT:** funció JS real aïllada en V8: 11 escenaris PASS (sense DOM real ni HTTP). **PROVES PHP NATIVES / MySQL / SOAP EXTERN / NAVEGADOR WEB-DEV:** pendents. **DESPLEGAT:** no. No s'han modificat valors privats, activació, política de cobrament ni configuració fiscal.
