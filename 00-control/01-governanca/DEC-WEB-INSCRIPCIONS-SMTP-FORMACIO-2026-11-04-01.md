# DEC-WEB-INSCRIPCIONS-SMTP-FORMACIO-2026-11-04-01

> **ACTUALITZACIÓ 13/11/2026 — SUPERADA PARCIALMENT per [DEC-WEB-INSCRIPCIONS-SMTP-UNIFICAT-2026-11-13-01](DEC-WEB-INSCRIPCIONS-SMTP-UNIFICAT-2026-11-13-01.md).** La clau del correu curt de matriculació passa expressament a `autentificacioInscripcioCopiaInscripcionsFormacio` (igual que el CURS normal) en CURS/PACK/GRUP/USOC/TALLER/BESCANVIA. **No** es canvia l'origen de credencials: `WEB.params` continua sent obligatori, ni el compte `autentificacioInscripcio` de Secretaria. Les altres regles d'aquesta decisió romanen vigents. El detall original es conserva com a antecedent per traçabilitat.

**Data:** 2026-11-04
**Origen:** instrucció expressa de la responsable a la conversa sobre el PACK DEV, després d'una inscripció de prova.
**Estat de decisió:** ACORDADA, **rectificada explícitament** respecte a l'autenticació del correu curt (04/11/2026).
**Abast:** identitats de correu d'inscripcions WEB (CURS/USOC, PACK, TALLER i BESCANVIA), sense alterar fluxos SIF/AEAT ni activar missatges a destinatari real a DEV.
**Estat de lliurament:** DOCUMENTAT / IMPLEMENTAT EN BRANCA / TESTS ESTÀTICS PREPARATS / NO VALIDAT AL SMTP DEL HOSTING / NO DESPLEGAT.

## Motiu
El missatge curt del PACK es configurava amb:
- `From: inscripcions@prisma.cat`.
- `To: inscripcions@prisma.cat`.
- Credencials de `params.autentificacioInscripcioCopiaInscripcions` en lloc de les que fan servir els missatges de Secretaria.
- El resguard intern arribava a `resguard.secretaria@prisma.cat`.

L'autenticador SMTP no és el mateix que l'adreça visual del remitent. El mode `WEB_DEV_SMTP_MODE=redirect` redirigeix **To i Reply-To** a la bústia de prova i afegeix `[DEV · ...]` a l'assumpte, però no canvia el `From`. Això fa visible el domini antic en una prova i no és una garantia que l'alias nou estigui autoritzat.

## Regla aprovada
1. Canviar tot `From`/`To` d'inscripcions dels escriptors WEB revisats a `inscripcions@formacio.prisma.cat`.
2. Canviar tots els destinataris de resguard dels mateixos escriptors a `resguard.secretaria@formacio.prisma.cat`.
3. **Conservar** l'autenticació original del missatge curt: `params.autentificacioInscripcioCopiaInscripcions`, amb `$usernameInsc/$passwordInsc`, independent de `params.autentificacioInscripcio` per als altres avisos. La correcció explícita de la responsable anul·la la petició anterior de canviar les credencials. No modificar secrets, passwords o la identitat de Secretaria.
4. Mantenir recipients i política no demanats, inclosa la bústia interna `inscripcions.prisma@gmail.com`, els avisos a alumnat i els tres correus de recuperació pre-INSERT previstos al PACK. No reordenar SMTP respecte a INSERT/IDPAG/COMMIT.
5. No canviar la regla `WEB_DEV_SMTP_MODE=redirect`: l'assumpte original és exactament el valor de PHP sense la decoració `[DEV · ...]`. No enviar mai a un destinatari real des de DEV.

## Riscos i validació pendent
- El servidor de correu ha d'autoritzar el compte SMTP original d'inscripcions (`autentificacioInscripcioCopiaInscripcions`) a fer `From: inscripcions@formacio.prisma.cat`, amb SPF/DKIM/DMARC configurats. Si no, el transport ha de fallar clarament: **no** reintentar amb una altra adreça no aprovada, ni suplantar remitents.
- Validar l'autorització `send-as` del compte original `params.autentificacioInscripcioCopiaInscripcions` sense mostrar secrets ni valors complets a logs.
- Un canvi de correus és independent de la incidència PAY `SIF_PAY_WEB_ROOT` i no repara l'accés de pagament.
- Verificar primer `redirect` a una bústia de prova amb assumpte original, From, Reply-To, destinataris i nombre de missatges. Evitar fer nous intents d'inscripció sense reconciliar `RID`/UC107.
- Si en el futur es vol actualitzar altres sistemes (SIF, INTRANET, CONTACTE), cal una revisió de les seves configuracions pròpies; no es fa substitució massiva de credencials.

## Implementació i proves
Canvis previstos en els cinc escriptors:
- `web/public/ajax/enviarInscripcio.php`
- `web/public/ajax/enviarInscripcioAfiliat.php`
- `web/public/ajax/enviarInscripcioPack.php`
- `web/public/ajax/enviarInscripcioTaller.php`
- `web/public/ajax/enviarInscripcioBescanvia.php`

Regressió: `web/tests/web_enrollment_mail_formacio_no_db.cjs` i assert del mailer al contracte `uc015_pack_enrollment_writer_contract.cjs`. Cap canvi a BD, SDK de Redsys, SIF ni PAY.
