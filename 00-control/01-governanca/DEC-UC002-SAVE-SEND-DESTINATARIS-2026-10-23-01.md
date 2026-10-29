# DEC-UC002-SAVE-SEND-DESTINATARIS-2026-10-23-01 — Destinataris de «Desar i enviar»

**Data d'aprovació:** 23/10/2026  
**Estat funcional de la decisió:** ACORDADA EXPRESSAMENT per la responsable de PrisMa, en la conversa de definició de la UC-002 del 23/10/2026.  
**Estat d'implementació:** DOCUMENTADA EN BRANCA (#1167, composta a #1218); NO IMPLEMENTADA com a enviament i NO desplegada.  
**Cas d'ús:** UC-002, modal de Consulta alumne, acció `SAVE_SEND` de notes/acord de fraccionament; seguiment funcional [#1237](https://github.com/orgmeriemprismacat-del/verifactu/issues/1237).

## Regla exacta aprovada

Quan l'operador autoritzat executi **«Desar i enviar»**, la comunicació relativa a les observacions o a l'acord de fraccionament s'ha d'adreçar a **dos destinataris**:

1. **L'alumne** al qual correspon la inscripció/les notes.
2. **Secretaria** de PrisMa.

L'acció no queda correctament definida com a enviament exclusiu a un sol d'aquests destinataris. Les dues destinacions formen part de la intenció de comunicació aprovada; no s'han aprovat adreces de correu concretes ni fonts de dades per resoldre-les.

**Motiu:** la responsable ha seleccionat explícitament «A l'alumne i a Secretaria» en definir el comportament del `SAVE_SEND`, per distingir la notificació d'acord de les confirmacions de cobrament.

**Alternatives no seleccionades:** enviament només a l'alumne, només a Secretaria, o elecció lliure de destinataris per part de l'operador en cada enviament. No s'introdueix cap tercera persona com a destinatària per defecte.

## Contracte i fronteres vigents

- La identitat de l'alumne ha de derivar de la inscripció autoritativa, no d'un camp lliure, d'un GET, del pagador ni del receptor fiscal. La font exacta del correu i la validació de la destinació **continuen pendents de decisió i de contrast del model de dades**.
- La configuració oficial de la bústia de Secretaria i les regles per a un correu absent/invàlid, rebotat o coincident amb l'altra adreça **no estan aprovades en aquest acord**.
- No s'aproven aquí la plantilla, contingut exacte, confirmació operativa, consentiment quan pertoqui, permisos d'actor, estats de lliurament ni política de reintents.
- «Desar notes» i «enviar l'avís d'acord» no són enregistrar cobrament ni emetre factura; l'outbox de notes **no** és el worker de rebut `MANUAL_COURSE_RECEIPT` ni `COURSE_PAYMENT_CONFIRMED` (UC-058).
- La implementació preparatòria de #1167/#1218 conserva `HOLD_POLICY`, `notification_queued=false`, `mail_sent=false`; `SAVE_SEND` està denegat en la política HTTP (403) i el POST de notes té 503 predispatch. Els GET econòmics retirats continuen 410. **Aquesta decisió NO autoritza eliminar les barreres ni crear un enviament SMTP.**

**AMPLIADA PER DEC-UC002-SAVE-SEND-CORREUS-INTRANET-2026-10-23-02:** la responsable ja ha acordat que **no pot faltar cap dels dos correus** i que les dades de Secretaria s'han de consultar **des de BD d'INTRANET mitjançant `getauthSecretaria()`**. La font i format concrets del mètode encara no s'han pogut llegir per la mida del fitxer monolític; es contrastaran en el front de pantalla [#1120](https://github.com/orgmeriemprismacat-del/verifactu/issues/1120). No convertir això en un SMTP actiu. [Decisió complementària](DEC-UC002-SAVE-SEND-CORREUS-INTRANET-2026-10-23-02.md).

## Decisions pendents, per aprovar per separat

- **P1:** què fer si manca o no és vàlida l'adreça de l'alumne o de Secretaria: bloquejar el `SAVE_SEND` abans de desar, o conservar el desament i retenir la notificació per a una resolució posterior.
- **P2:** obtenir les dues adreces de fonts autoritatives al servidor; cas de correus coincidents, alternatius/tutors i privadesa.
- **P3:** plantilla i contingut, incloent si es comunica text íntegre d'observacions o un avís neutre.
- **P4:** confirmació abans d'enviar, permisos, traça i significat de l'estat visible en desament correcte / comunicació retinguda / error.
- **P5:** outbox lliurable propi, `claim`, idempotència, tractament d'errors SMTP/rebot i reintents sense duplicats.

## Procedència, implementació i proves

**Branca propietària de notes:** [#1167](https://github.com/orgmeriemprismacat-del/verifactu/pull/1167), `fix/uc002-legacy-modal-readonly-bridge-20261018`.  
**Composició de la UC-002:** [#1218](https://github.com/orgmeriemprismacat-del/verifactu/pull/1218), `integration/uc002-903-1167-1214-snapshot-20261021`.  
**Seguiment de decisions:** [#1237](https://github.com/orgmeriemprismacat-del/verifactu/issues/1237).  
**Validació d'entorn ajornada:** [#1239](https://github.com/orgmeriemprismacat-del/verifactu/issues/1239).

Registre de **decisió funcional**, no de funcionalitat acabada: els canvis d'aquest lot són documentals; no s'executa PHP/Node/MySQL/HTTP/SMTP, no s'apliquen migracions i no es modifica cap endpoint, flag ni `main`. L'eventual worker i la UI s'han d'implementar **després** de completar les decisions pendents i passar la fase de validació.
