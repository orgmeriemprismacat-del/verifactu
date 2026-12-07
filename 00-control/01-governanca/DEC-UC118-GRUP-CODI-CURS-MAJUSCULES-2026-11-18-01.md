# DEC-UC118-GRUP-CODI-CURS-MAJUSCULES-2026-11-18-01

**Data:** 18/11/2026. **Estat:** ACORDADA EXPRESSAMENT (restauració del format canònic a la inscripció GRUP).
**Petició:** la responsable de PrisMa detecta que els codis de curs de les inscripcions grupals arriben en minúscules i demana integrar la correcció a main juntament amb el nou comprovant de pagament.

## Origen verificat
- `web/app/Curs.php::mostrarCursDescompteGrup()` usa deliberadament el codi en minúscules per construir l'ID HTML de la targeta.
- `mostrarDescompteGrup.min.js` llegia l'ID de la targeta i el passava literalment a les etapes de la matrícula.
- El codi original a `original/web/DescompteGrup.php::enviarDades()` aplicava `text_maj` abans de persistir. El codi UC118/UC091 vigent ja no ho pot fer **després** de la signatura: es trencaria l'equivalència de `course_code` del pressupost signat, el journal i l'INSERT.

## Regla i abast
- Codis acadèmics ASCII vàlids `[A-Za-z0-9_-]{1,10}`: fer la normalització **abans** de construir o canviar la sessió del grup, la previsualització de preus i el consentiment signat.
- El navegador passa `TEL` encara que l'ID visual sigui `descompte-grup-tel`. Es conserva complet el codi de targetes que continguin guions; la ruta directa normalitza igual.
- `Uc118GroupFormTransport::authorizePreview()` valida i normalitza el camp `codi` a totes les previsualitzacions POST, conservant CSRF i same-origin; el resum GET utilitza la mateixa funció pura abans d'emetre el token/quote.
- El codi acceptat, el resum, els participants registrats i els correus reben el mateix identificador majúscul. `DescompteGrup::enviarDades()` **no** es modifica: conserva la identitat literal que ja està segellada per UC091.
- El lector del comprovant normalitza només la **presentació i cerca del títol** dels històrics en minúscules, sense reescriure cap matrícula prèvia, journal, pagament, factura o AEAT.
- Es mantenen el descompte comercial, les regles de trams, el nombre de participants, l'IDPAG, la idempotència i l'accés PAY/OTP.

## Alternatives descartades
- Convertir a majúscules només a l'INSERT o al correu: signatures de l'oferta i recuperació idempotent incompatibles.
- Convertir automàticament a majúscules els registres ja existents amb SQL: podria canviar evidència de journals/relacions fiscals; cal auditoria específica abans d'una correcció de dades.
- Canviar tots els IDs HTML/slug de curs: afecta CSS, enllaços i consumidors públics no relacionats.

## Implementació i evidència
- Fonts: `web/app/inc/Uc118GroupFormTransport.php`, `web/public/ajax/mostrar_resum_dades_descompte_grup.php`, `web/public/js1619773569/mostrarDescompteGrup.min.js`, `web/public/pagina_descompte_grup.php`, `web/app/inc/GroupEnrollmentConfirmation.php`, miralls privats PAY i manifest SHA-256.
- Proves: `web/tests/uc118-group-form-transport-no-db.php`, `web/tests/uc118_group_course_code_case_contract.cjs`; regressions UC118/UC091 i flux de cobrament.
- **DOCUMENTAT:** sí. **IMPLEMENTAT:** en branca de PR #1936. **PROVAT:** comprovacions estructurals de fonts; proves natives PHP/Node/HTTP/DB no acreditades. **VERIFICAT AL HOSTING:** no. **DESPLEGAT:** no.
- **GO:** integrar a main amb l'aprovació expressa de la responsable; el desplegament DEV/PRE/PROD requereix encara QA de formulari real, curs amb majúscules, sessions velles, pagament/OTP i verificació de còpies privades i FTP.
