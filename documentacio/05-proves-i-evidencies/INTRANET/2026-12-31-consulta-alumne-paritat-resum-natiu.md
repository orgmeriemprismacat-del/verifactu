# Consulta Alumne · seguiment de paritat del resum econòmic (31/12/2026)

Seguiment de [DEC-INTRA-CONSULTA-ALUMNE-PARITAT-2026-12-30-02](../../../00-control/01-governanca/DEC-INTRA-CONSULTA-ALUMNE-PARITAT-2026-12-30-02.md): mantenir el mode transitori i els HTML acordats, sense flags ni simulacions. No canvia cap decisió de negoci.

## Contrast de codi i maquetes aprovades

S'han comparat els cinc HTML aportats (Consulta-alumne-DEV-v3, Info-alumne-dev-v3, Consulta-alumne-Pagador-v2, Baixa-de-curs-v4, Canvi-de-curs-v9) amb el main revisat (5b9fca1ebcf6e07a349924512676e5f172d96b4f), tenint presents les incorporacions posteriors a #2981, inclosa #3011 i el seguiment d'edició i reconsulta dels editors. El writer WEB canònic, la data de reclamació i la reconsulta de la pestanya exacta ja estan implementats a main: això no acredita el seu desplegament ni el desament real.

Diferència funcional addicional: el text «Excés de pagament»/«Deute vigent» del resum de Pagament requereix evidència SIF de l'obligació exacta. La lectura independent WEB de payment_balances no produeix SIF_VERIFIED; abans calia entrar a Gestió de diners perquè arribés la perspectiva nativa.

- Primera entrada a Pagament: dues lectures de consulta independents (payment_balances i, si ja és disponible el gate de consulta, wallet_summary). Es preserva l'ACL FAC044 VIEW del servidor i l'abast matrícula/DNI; no es reutilitza un import d'una altra matrícula. La resposta wallet_summary només és prova nativa quan l'envelope, l'ID i el contracte del balanç són vàlids. combineBalance conserva contradiccions com a revisió; no es confon excés amb diners traspassables ni SIF amb WEB.
- Gestió de diners conserva el seu lector existent. En tornar a Pagament es renova l'evidència; les peticions antigues es cancel·len i les respostes fora de generació no modifiquen la fitxa. Es retira l'evidència obsoleta en iniciar la nova lectura. Sense ACL o prova nativa no s'inventa saldo. No es canvien els endpoints, els gates ni la configuració.
- Es corregeixen les expectatives antigues de la fixture de pantalla principal: els controls de la maqueta aprovada fan 20/19 px, no 28/29 px. La CSS de runtime no s'amplia contra la maqueta. Es corregeix l'ordre de càrrega de l'ajudant de compatibilitat de la fixture de wallet, el seu estat de consulta i l'stub del trigger de balanç. Els fitxers de tests s'ajusten com a codi, però no s'executen les simulacions.

## Evidència i límits

- Comprovació sintàctica Node --check dels fitxers JS/CJS modificats: PASS. Contrast estàtic de contractes i dels HTML; no execució de suites simulades. El PHP de la pàgina només canvia la versió de cache del JS.
- DEV: l'accés directe a /alumnes/mostrar-alumne/ ha retornat HTTP 401, referència 58e255222894400e. No s'ha completat l'autenticació. La comprovació de la UI real, serveis WEB/SIF/PAY, desament i circuits de pagador/OTP, documents, preu, proposta, traspassos, canvi i baixa continua pendent d'una sessió autoritzada i dels fitxers efectius al hosting.
- No s'ha executat cap escriptura de BD, enviament, pagament, devolució, baixa, traspàs, simulació, migració o canvi de flags/secrets. No s'ha fet FTP ni desplegament. Integrar codi a main no és acceptació de DEV ni GO fiscal o productiu.

Fitxers de runtime afectats: intranet/public/js/alumnes-mostrar-alumne.js, intranet/app/pages/alumnes-mostrar-alumne.php. La resta són seguiment i tests no executats.
