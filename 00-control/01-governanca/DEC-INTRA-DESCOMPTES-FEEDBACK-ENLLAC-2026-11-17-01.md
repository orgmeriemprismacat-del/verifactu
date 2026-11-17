# DEC-INTRA-DESCOMPTES-FEEDBACK-ENLLAC-2026-11-17-01 — Estat d'avisos concís i enllaç de pagament al resultat

**Data:** 17/11/2026 (Europe/Madrid). **Estat funcional:** ACORDADA expressament per la responsable («millor treu-ho i en canvi podríem posar l'enllaç que s'activa i no sota el botó»), sobre una captura de «Validar descomptes». **Abast:** INTRA DEV, presentacions original i alternativa; cues UC019/UC020b/UC111/UC116.

## Problema i decisió

La UI mostrava permanentment «Alumne: Avís registrat; enviament no consultat» i «Secretaria: Avís registrat; enviament no consultat» en el bloc «Resultats i incidències». Aquestes línies reflectien un estat inicial de notificació `RECORDED`, no una comprovació posterior del worker, de manera que no es renovaven i feien pensar que la pantalla supervisava SMTP.

**Regla acordada:** retirar del bloc les dues línies individuals d'estat dels correus, incloent les variants no verificades; conservar el resum d'aplicació i d'incidències que sí retorna l'operació. El botó «Obtenir enllaç de pagament» roman a la fila; el vincle clicable generat en activar-lo **només** es mostra sota «Resultats i incidències», dins l'entrada identificada per inscripció, i mai sota el botó. No es crea ni es mostra enllaç fins a resposta afirmativa, validada i autoritzada del canal; en errors, import zero, validació pendent i nova petició s'oculta i se n'elimina l'`href` anterior.

## Continuïtat i límits

La decisió **SUPERA PARCIALMENT** `DEC-INTRA-DESCOMPTES-JUSTIFICANTS-RESOLTS-FEEDBACK-2026-11-16-01` només pel que fa al detall visual per destinatari; es manté la separació dels missatges per inscripció, l'estat resumit de validació, els 409 diferenciats i les set columnes. No s'altera la cua de notificacions, els destinataris, els workers SMTP, la comprovació SIF, els permisos `apartats`, els imports, les validacions o l'emissió fiscal. No es presenta `RECORDED` com a `SENT`. No es persistirà un token de pagament al storage, ni es permetran hosts externs al previst per l'entorn. El vincle continua amb `target=_blank`, `rel=noopener noreferrer` i validació d'origen HTTPS.

## Traçabilitat i verificació

Fitxers: `intranet/public/js/validar-descomptes-taules.js`, `intranet/public/css/validar-descomptes-taules.css` i proves DOM de taules, doble vista, documentals i reintents. Proves previstes: `node intranet/tests/discount-validation-dual-view-dom.test.cjs`, `node intranet/tests/discount-validation-documentary-dom.test.cjs`, `node intranet/tests/discount-validation-tables-dom.test.cjs`, `node intranet/tests/discount-validation-refresh-recovery-dom.test.cjs`. **DOCUMENTAT / IMPLEMENTAT a `main` mitjançant la PR #1902 (squash `099d9272fdc392c053bb28a85ff43b55fa088ed9`); comprovació sintàctica JS i invariants de codi. Proves Node/PHP/jsdom no executades localment; els checks CI GitHub no aporten validació satisfactòria; HTTP/FTP/SMTP i desplegament no verificats.**
