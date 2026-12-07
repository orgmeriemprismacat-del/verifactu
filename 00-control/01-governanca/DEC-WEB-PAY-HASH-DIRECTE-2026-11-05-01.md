# DEC-WEB-PAY-HASH-DIRECTE-2026-11-05-01

**Data:** 05/11/2026. **Responsable:** instrucció expressa sobre el format original dels enllaços del PACK. **Estat:** ACORDADA / EN BRANQUES, sense deploy ni QA HTTP.

## Regla canònica
Els enllaços han de conservar el HASH com a **sufix de ruta**, mai com a fragment `#` ni només com una cookie que deixi la URL neta:

- `/packs/confirmacio/HASH` — token v2 de la matrícula (identifica l'ID_INSC i s'ha de resoldre cap a l'IDPAG de la mateixa operació), TTL vigent 24 h.
- `/pagaments/HASH` — token d'IDPAG creat al mail de matrícula, obert sense una nova alta; tipus V1 quan el cutover és OFF i gp2 quan s'activi (màxim 30 dies).

Les fonts `original/web/js1619773569/mostrarInscripcioPack.min.js`, `original/web/ajax/enviarInscripcioPack.php` i els dos consumidors de PAY comproven el format històric amb concatenació del hash a la URL. La proposta anterior de `#HASH` a la PR #1565 és **SUPERADA I TANCADA**.

## Implementació preparada
- PR #1557 — JS d'alta PACK navegació a `/packs/confirmacio/HASH`, amb guarda del POST i reintents.
- PR #1563 — correus internes `@formacio.prisma.cat`, autenticador original `autentificacioInscripcioCopiaInscripcions` intacte i enllaç del correu `/pagaments/HASH`.
- PR #1566 — gateway/lector PAY manté els dos paths; token de pagament només a cookie HttpOnly per als AJAX, i `view` opac.
- PR #1564 — diagnòstic independent de `SIF_PAY_WEB_ROOT` i release privat; cap canvi d'enllaç arregla un runtime absent.

## Límits i seguretat
- Dins el path, el HASH pot aparèixer als access logs i proxies. És el compromís de retornar al comportament original; aplicar `Referrer-Policy:no-referrer`, `Cache-Control:no-store`, HTTPS, noindex i sanejament de logs. No registrar-lo explícitament en PHP ni enviar-lo a tercers.
- El codi servidor encara valida autenticitat i integritat del token; el HASH no és prova de pagament ni autoritza crear DS_ORDER, factura o cobrar sense la confirmació corresponent.
- No prolongar el token v2 ni habilitar gp2/IDOtro o flags econòmics sense decisió i prova pròpia.
- Proves estàtiques de JS/contracepes directes PASS; no prova real de PHP, HTTP, Apache encoded slash, MySQL, Redsys ni SMTP. No fer merge/deploy fins a contracte conjunt verificat.
