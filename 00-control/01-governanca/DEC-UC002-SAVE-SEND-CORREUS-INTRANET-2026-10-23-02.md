# DEC-UC002-SAVE-SEND-CORREUS-INTRANET-2026-10-23-02 — Correus obligatoris i responsabilitat de la intranet

**Data:** 23/10/2026  
**Estat funcional:** ACORDADA EXPRESSAMENT per la responsable de PrisMa en el fil de definició de la UC-002.  
**Estat de codi:** DECISIÓ DOCUMENTADA, **NO IMPLEMENTADA EN EL CONSUMIDOR FINAL**, sense GO ni desplegament.  
**Àmbit:** pantalla de Consulta alumne de la INTRANET, acció `SAVE_SEND` de notes/acord de fraccionament.  
**Amplia:** [DEC-UC002-SAVE-SEND-DESTINATARIS-2026-10-23-01](DEC-UC002-SAVE-SEND-DESTINATARIS-2026-10-23-01.md), sense superar la regla dels dos destinataris.

## Regla funcional aprovada

1. El `SAVE_SEND` s'adreça sempre a **l'alumne de la inscripció i Secretaria** (DEC anterior). **No pot faltar l'adreça de correu necessària de cap dels dos destinataris.** No és vàlid completar l'enviament només a un dels dos, ni confirmar un enviament que no s'ha pogut realitzar als dos.
2. Les dades de **Secretaria es consulten des de la base de dades de la intranet** utilitzant el punt d'accés **`getauthSecretaria()`**, expressament indicat per la responsable. No codificar una adreça fixa, no obtenir-la de GET/DOM ni confondre l'usuari operador amb la bústia de Secretaria.
3. La identificació de l'alumne ha de correspondre a la matrícula seleccionada. La pantalla d'intranet és propietària de resoldre i verificar-ne el correu; no inventar el nom de columna, ni substituir-lo automàticament pel correu del pagador o receptor fiscal.
4. **La resolució de dades, l'experiència d'usuari i la integració del botó es faran quan es treballi aquesta pantalla de la intranet.** No duplicar ara el formulari ni crear un segon lector de Secretaria dins el SIF/UC-002. Si la informació necessària és absent o inconsistent, no donar l'avís com a enviat; el tractament concret d'errors i recuperació correspon a la pantalla i al contracte futur d'enviament.
5. **`SAVE` i `SAVE_SEND` són accions diferents:** no bloquejar conceptualment el desament independent de notes perquè falti una adreça per enviar. L'aprovació actual **no** autoritza SMTP, ni passar un `HOLD_POLICY` a enviable, ni retirar els 503/403/410.

## Verificació de codi feta en aquest tall

- `intranet/Intranet.php` és present a `main` amb blob `0d6b91ef0951d6eb0a6877965343b5a526ac960f` (aprox. 1,5 MB). Font històrica `codi-drive/intranet-actual/Intranet.php@1c264f683a9030c3e9954e0dd69dd6b42aeeef17`; **els continguts d'aquests grans fitxers no estan disponibles a través de `fetch_file` / raw per límit del connector**. Per tant la signatura, paràmetres, permisos, consulta SQL i format retornat de `getauthSecretaria()` **NO han estat verificats**: revisar-los expressament al front de pantalla abans d'usar-los. La designació del mètode procedeix de la instrucció de la responsable, no d'una deducció del codi.
- El GET històric `original/intranet/ajax/alumnes/guardarEnviarDadesPagament_ConsultaInformacio.php@627575a766158d3d26013ffb82c041131c2ad5d2` invocava `Intranet::enviarNotificacioObsPagament_modalsresultatCerca(...)` després de desar dades econòmiques. **Aquest flux no es rehabilita.** Els GET mutadors actuals són 410.
- El writer nou de notes a #1167 / #1218 és de **només notes**, amb outbox `HOLD_POLICY` i sense cap SMTP. `SAVE_SEND` al controlador continua 403 rere la barrera general 503 del POST de notes. Això no certifica ni implementa la resolució de les dues adreces.

## Pendent en el front de pantalla INTRANET

- Localitzar i verificar `getauthSecretaria()` real, les seves dependències i permisos de BD; evitar carregar l'antiga `Intranet.php` sencera només per recuperar correus si hi ha una via canònica segura, preservant-ne la semàntica.
- Comprovar la font i correu real de l'alumne de la matrícula (no receptor fiscal), distingir correu mancant/incorrecte i destinatari duplicat, i garantir els dos destinataris sense filtrar dades personals al client.
- Definir separadament plantilla i contingut de l'avís, confirmació d'enviament i tractament de fallada/reintents. Les preguntes de pantalla i SMTP continuen a [issue #1237](https://github.com/orgmeriemprismacat-del/verifactu/issues/1237) / front d'intranet, **no en un nou subflux SIF**.

**Propietat:** notes #1167, candidata composta #1218, pantalla de Consulta alumne / Intranet als seus fronts específics (#1120 / #1130, segons reconciliació). **Validacions d'entorn ajornades:** [#1239](https://github.com/orgmeriemprismacat-del/verifactu/issues/1239).

**Alternatives rebutjades:** destinatari únic, absència de correu tractada com a enviament correcte, correu codificat o extret de GET/pagador, i migració directa del GET monetari antic. **Sense modificació de PHP/JS de la pantalla, DDL, SMTP, flags, 503/403/410, merge ni desplegament per aquesta decisió documental.**
