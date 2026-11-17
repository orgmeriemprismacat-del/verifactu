# DEC-UC020B-CORREU-CURT-ASSUMPTE-TITOL-2026-11-17-01 — Assumpte neutre i títol llegible al correu curt

**Data:** 17/11/2026. **Estat:** ACORDADA expressament per la responsable de PrisMa en la revisió del correu curt d'inscripcions a WEB-DEV: no ha d'aparèixer «revisió documental» a l'assumpte i el títol del curs no ha de mostrar les entitats HTML. **Lliurament:** implementació en branca; validació al hosting pendent.

## Motiu i abast

El notificador Uc020bDocumentReadyNotifier afegia literalment « - revisió documental + O» a l'assumpte i passava el camp TITOL ja escapat al correu curt, que tornava a aplicar htmlspecialchars. El títol es mostrava amb codis d'entitats en lloc d'apòstrofs.

## Regla aprovada

1. El correu curt INSCRIPCIONS conserva l'assumpte «Inscripció CODI MES + O», sense «revisió documental», DNI/NIF ni informació sobre el tipus de descompte. El marcador original «+ O» és genèric.
2. El títol autoritatiu del curs pot arribar en UTF-8 o amb un o dos nivells d'entitats HTML. Normalitzar-lo a text, eliminar etiquetes i escapar-lo una sola vegada en generar HTML. Les capçaleres no contenen HTML.
3. Conservar els tres avisos, els destinataris, la plantilla original, la informació documental pendent dins del cos, la barrera al pagament fins a l'aprovació, l'outbox idempotent i l'aïllament SMTP DEV.
4. No reintentar automàticament missatges que ja han estat acceptats per SMTP; només corregir la generació de nous correus a partir del desplegament.

## Alternatives i traçabilitat

- Descartat eliminar + O o substituir-lo per informació documental: perdria la classificació neutra original.
- Descartat desactivar l'escapat per a tots els camps: obriria la porta a injecció HTML.
- Complementa DEC-UC020B-CONFIRMACIO-AVISOS-2026-11-09-01, DEC-UC020B-CORREU-MOTIU-DOCUMENTAL-2026-11-11-01 i DEC-UC020B-CORREUS-ORIGINALS-COMPLETS-2026-11-15-01. No supera cap restricció de privadesa ni de pagament.

## Fitxers i comprovacions

- Codi: web/app/inc/Uc020bDocumentReadyNotifier.php.
- Regressions: web/tests/uc020b_original_confirmation_mail_pure.php i web/tests/uc020b_original_confirmation_mail_contract.test.cjs. Comproven els tres destinataris, el marcador + O, les entitats HTML i les entrades amb etiquetes codificades.
- Pendents: execució de PHP/Node natius, MySQL, SMTP, HTTP i FTP a WEB-DEV; cap prova real o desplegament afirmat.
