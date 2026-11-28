# DEC-UC018-RECUPERACIO-SECRETARIA-2026-11-28-01

**Data:** 28/11/2026. **Estat:** ACORDADA en l'abast funcional de la via Secretaria: la responsable respon «FES» a la proposta de recuperació privada com a primera via, sense introduir un circuit públic OTP. Refs #2042 i #2080. No autoritza desplegament ni fusió.

## Contracte
- No acceptar un token caducat com a credencial. No recuperar pel codi regal, DNI, correu o ID sols. Secretaria comprova titularitat per un procediment independent i registra referència interna de verificació sense PII; el document identificatiu s'utilitza per contrastar la identitat canònica, no per autenticar el sol·licitant.
- Gestió REGAL existent: sessió revalidada, ACL de l'apartat (VIEW+EDIT), origen i CSRF. Configuració específica de rols de Secretaria, sense assignar ara cap rol concret; denegació si manca. El SIF rep afirmació signada dedicada i torna a comprovar rols. No reutilitzar HMAC del WEB ni clau general.
- Només si el lector acredita matrícula vinculada, dret GIFT CONSUMED, operació COMPLETED i assignació vigent, generar un token de lectura giftconf2 nou de 900 s, mateix mecanisme PAY fragment/POST; mai ampliar caducitat comercial. Cap nova matrícula, consum, factura, cobrament o notificació. L'enllaç s'ofereix a l'operador per lliurament autoritzat, no per enviament automàtic. No és còpia del correu original ni evidència SMTP. El bearer de lectura és reutilitzable dins el TTL original, com la confirmació existent.
- Auditoria SIF de les consultes autoritzades, resultat, actor i referència de verificació transformada a hash. L'auditoria i el journal HMAC són les úniques escriptures previstes. No incloure DNI, codi, token ni URL en logs ni auditoria.
- Si manca traça o hi ha conflicte, no lliurar. Reconciliació històrica i alta provisional són circuits separats. L'autoservei OTP queda fora d'aquest tall.

## Configuració privada (proposta tècnica DEV, OFF per defecte)
INTRA: INTRA_GIFT_CARD_RECOVERY_ENABLED i INTRA_UC018_CONFIRMATION_RECOVERY_ENABLED, SIF_UC018_CONFIRMATION_RECOVERY_ROLES (IDs de rols numèrics autoritzats, encara no configurats), SIF_UC018_RECOVERY_KEY_ID i SIF_UC018_RECOVERY_SECRET. PAY: SIF_UC018_CONFIRMATION_RECOVERY_ENABLED, mateix allowlist de rols i parell HMAC dedicat, diferent del general; secret aleatori fort només a les dues aplicacions, no WEB. Reutilitzar SIF_GIFT_REDEMPTION_CONFIRMATION_SECRET i el mirall privat vigent per emetre el token; no copiar secrets en Git. No ampliar PRE/PROD per defecte: gate DEV heretat de Gestió REGAL. Revisar política de permisos normalitzada abans d'activar-la.

## Evidència
#2080 implementació en branca; cap prova executada. Cal reconciliar fitxers compartits de gestió REGAL i registre de decisions amb main, QA MySQL8/HTTP/ACL/CSRF/HMAC, intents auditats i revalidació del consum, caducitat i concurrència, secret incorrecte o absent, recàrrega, token manipulat i canal de lliurament. Confirmar procediment operatiu de verificació i IDs de rols. No desplegat, no activat.

## Autorització de fusió — 28/11/2026
La responsable autoritza explícitament integrar la PR #2080 a main («integra el main»), després de la conciliació. Se supera la limitació anterior de no fusionar únicament per a aquesta PR. Es mantenen les proves ajornades, les portes d'activació OFF i la necessitat de confirmar els rols i la configuració privada. No autoritza desplegament ni activació. La fusió només s'acredita amb merged=true de GitHub.
