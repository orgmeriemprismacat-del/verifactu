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

## Ampliació de paritat proposada a PR #1670 (11/11/2026)

Aquesta PR, encara en **esborrany**, incorpora la persistència dels camps del formulari original que mancaven a la matrícula pendent (adreça, codi postal, perfil, titulació, origen, comentaris, consentiment mailing), preservant els controls UC020b de custòdia i no-pagament. També recupera el requadre original de dades personals i preus de l'oferta comprovada des de WEB per al correu individual i la còpia autoritzada de Secretaria **només quan la matrícula disposa de tots els camps**; els expedients antics mantenen un text mínim sense dades inventades. Per a Inscripcions, la plantilla administrativa antiga es reutilitza amb supressió expressa de l'URL de pagament i l'IDPAG. Els assumptes continuen definits al notificador, no als fitxers de plantilla.

**Canvi de privadesa rellevant respecte de la decisió del 11/11:** els nous correus detallats poden incloure identificació i import pendent de validació en el cos, seguint el correu que emetia el codi original; la còpia administrativa pot incloure la categoria en el cos. Cap d'aquests canvis pot autoritzar SMTP real ni PRE/PROD sense una revisió explícita de minimització, base jurídica, accessos de les bústies i exactitud dels imports. El motiu continua fora dels assumptes. Una matrícula pendent continua sense dret a pagar.
