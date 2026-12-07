# DEC-UC014-POSTAL-PROVINCE-AUTOFILL-2026-11-09-01 · Proposta de província en confirmar dades fiscals

**Data:** 09/11/2026. **Estat:** ACORDADA per la responsable, en conversa de revisió de PAY-DEV. **Àmbit:** només `/confirmarFacturacioAuto/` (CURS) als arbres WEB i PAY checkout-release; cap canvi al formulari d'inscripció.

## Decisió i justificació

- La província fiscal ja existeix al formulari i al contracte de confirmació, obligatòria per receptor amb país ES (UC-128). No convé duplicar-ne la captura a la matrícula, perquè el receptor fiscal pot no ser l'alumne.
- Quan `billing_country=ES` i el `billing_cp` és un codi de cinc dígits amb prefix provincial `01`–`52`, proposar la província al camp fiscal buit, i mostrar-la al resum inicial. És una **proposta editable**, no una comprovació de domicili ni de població.
- Quan canvia CP o país, actualitzar o retirar únicament una proposta automàtica anterior. Conservar qualsevol província ja declarada o corregida manualment. Fora d'ES no proposar cap província espanyola. No inferir població ni país.
- Amb JS, sincronitzar el resum i retirar l'avís de província buida només quan el camp ja està emplenat. Sense JS, el formulari editable i el guard existent continuen disponibles. Actualitzar el paràmetre de versió de l'script PAY.
- La validació del servidor, el POST `billing_province`, les sessions, consentiment/revisió, CSRF/nonce, la instantània SIF i la factura immutable es mantenen. La normalització CP–població avançada segueix ajornada per DEC-UC128-MINIM-2026-10-16-01.

**Alternativa descartada:** demanar la província en la inscripció acadèmica.

## Traçabilitat i proves

**Fitxers:** `web/public/pagina_confirmar_facturacio_automatic.php`, `web/public/js1619773569/pay-billing-confirmation-shell.js`, miralls a `sif/private/checkout-release/`. **Tests:** `web/tests/uc014_billing_province_autofill_test.cjs` i contracte `web/tests/uc014_fiscal_ui_ux_contract_test.cjs`.

**Estats:** DOCUMENTAT / IMPLEMENTAT al repositori. Proves de codi afegides; la verificació HTTP i visual PAY-DEV, la publicació FTP i el GO del circuit de cobrament no queden acreditats només amb el merge. Dependències: DEC-UC014-FISCAL-UI-QUALITY-2026-11-09-01, UC-069, UC-087, UC-128.
