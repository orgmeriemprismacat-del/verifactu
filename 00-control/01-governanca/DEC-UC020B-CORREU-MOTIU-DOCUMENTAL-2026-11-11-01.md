# DEC-UC020B-CORREU-MOTIU-DOCUMENTAL-2026-11-11-01 — Recuperar l'explicació original del descompte al correu

**Data d'aprovació:** 11/11/2026.  
**Estat:** ACORDADA expressament per la responsable de PrisMa al fil del projecte: «llavors mira de arreglar aixo que has eliminar l'explicació i integra amb el main», després d'assenyalar que l'exclusió del motiu no és necessària pel simple fet d'enviar un correu electrònic.  
**Estat de lliurament:** DOCUMENTAT i IMPLEMENTAT en PR #1677; proves d'entorn, SMTP real i desplegament pendents.

## Problema i criteri

La reconstrucció inicial de `Uc020bDocumentReadyNotifier` havia substituït la frase del correu original, que especificava la causa documental del descompte (5–8), per «per aplicar el descompte». La responsable ha demanat recuperar expressament l'explicació i conservar el missatge original.

**Aquesta decisió SUPERA PARCIALMENT la regla 3 de [DEC-UC020B-CONFIRMACIO-AVISOS-2026-11-09-01](DEC-UC020B-CONFIRMACIO-AVISOS-2026-11-09-01.md) pel que fa únicament al contingut del correu individual a l'alumne i la còpia restringida de Secretaria.** No supera l'exclusió del motiu en l'assumpte ni el text genèric de la còpia a Inscripcions; tampoc afecta la custòdia privada, els límits de pagament ni l'aïllament de DEV.

## Regla funcional exacta

1. Recuperar del codi `original/web/ajax/enviarInscripcio.php` la frase inicial de validació documental i distingir el tipus de descompte sol·licitat segons `inscripcions.TIPUS_DESC`: `5` carnet de discapacitat; `6` carnet de família nombrosa; `7` carnet de família monoparental; `8` situació de víctima de violència de gènere. La categoria 8 es redacta de manera gramaticalment correcta sense canviar-ne el sentit. **És una sol·licitud pendent de validació, no una afirmació d'aprovació.**
2. Mostrar aquesta explicació **només dins el cos del correu individual de l'alumne (`STUDENT`) i del resguard autoritzat de Secretaria (`SECRETARIA`)**. Reutilitzar la plantilla original `enviamentInscripcioAmbDescompte.php`, dades mínimes de curs, salutació i signatura. El motiu no s'inclou mai a l'assumpte, ni en la còpia genèrica `INSCRIPCIONS`.
3. No adjuntar documents justificatius; no incloure DNI/passaport, fitxer, contingut documental, enllaç de pagament, IDPAG o import de descompte encara no validat. No habilitar reserva, pagament, factura, Redsys o AEAT.
4. La pàgina de confirmació **no canvia**: títol/disseny original, sense text de prova SMTP, i paràgraf «De moment no has de fer cap pagament.» sense esmentar «No hi ha plaça reservada ni factura» a la vista.
5. Els tres avisos només poden sortir després de `READY` i verificació de hash; mantenir l'outbox idempotent, els estats de revisió en cas d'incertesa i, a `WEB-DEV`, `WEB_DEV_SMTP_MODE=mock/sink/redirect`. La fusió de la PR no autoritza l'enviament real al destinatari d'alta, DDL ni desplegament.

## Privadesa i risc residual

El correu electrònic no està prohibit com a canal per tractar informació de descomptes, però la categoria `5` pot revelar informació relacionada amb salut i la `8` és particularment delicada. La informació de la sol·licitud pot ser vista per tercers si es comparteix/reenvia la bústia. La decisió de producte de restaurar el cos original **no constitueix una validació jurídica automàtica** de base legal, minimització, seguretat i accessos en un entorn real: queda **PENDENT VALIDACIÓ DE PRIVADESA ABANS D'ACTIVAR SMTP REAL**. A DEV, destinatari real no autoritzat.

## Alternatives i traçabilitat

- **Descartada per instrucció expressa:** mantenir «per aplicar el descompte» sense concretar el motiu al correu individual.
- **Mantinguda:** categoria genèrica en assumpte i còpia administrativa d'Inscripcions, sense adjunts.
- **Codi:** `web/app/inc/Uc020bDocumentReadyNotifier.php` i plantilla original immutable.
- **Proves:** `web/tests/uc020b_original_confirmation_mail_pure.php`, contracts JS i dossier `documentacio/04-casos-us/UC-020b/70-confirmacio-i-correus-paritat-prisma-2026-11-10.md`.
- **Integració demanada:** PR #1677 a `main`. Cap autorització de PHP/MySQL/SMTP/FTP al hosting implícita.

## 15/11/2026 — ampliació aprovada de la paritat de correus

**SUPERADA PARCIALMENT** la restricció de dades personals i imports dins del cos del correu segons [DEC-UC020B-CORREUS-ORIGINALS-COMPLETS-2026-11-15-01](DEC-UC020B-CORREUS-ORIGINALS-COMPLETS-2026-11-15-01.md): recuperar el requadre original de l'alumne i Secretaria i el correu administratiu complet d'Inscripcions quan existeix context autoritatiu i una matrícula pendent íntegra. Es manté la limitació de **no pagament anticipat**, no adjuntar justificants, no exposar categoria o DNI a l'assumpte, outbox idempotent i aïllament DEV. **PENDENT VALIDACIÓ DE PRIVADESA abans de SMTP real**, sobretot categories 5 i 8. Integració de codi confirmada a `main` per PR #1805 (fusió `cbe9e97ac24a701966b277302874d83d4465c784`); substitueix la PR #1670 desfasada. Desplegament i SMTP real pendents.
