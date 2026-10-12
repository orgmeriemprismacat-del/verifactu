# Consolidació de la font UC-071 #554

Continuació autoritzada de DEC-PR-HYGIENE-2026-10-12-01. Font branch `feat/uc-071-motiu-canvi-projector-2026-10-11`, head `9e8f143da9774a2fbb5f9292db37187db692cf8a`. Main contrastat `2e4692eab6ffa1f18413680ad3f682183f3ab997`.

20 rutes rellegides contra main, #475 i #558. Quatre diagnòstics exactes a main. Projector i test de normalització íntegrament conservats a main amb un guard addicional source!=target: eliminant únicament aquesta addició, les fonts coincideixen byte a byte. No es restaura el projector menys restrictiu de #554.

14 rutes pendents de reconciliació, inclosos endpoint INTRA, context original d'actor/motiu del SIF, proves de connexió, runner, CHECK i documentació. Main no retorna administrative_reason_context en els dos serveis contrastats. La candidata de canvi de curs #475 continua oberta i concentra la reconciliació funcional; #558 conserva BD separada. [Issue #746](https://github.com/orgmeriemprismacat-del/verifactu/issues/746) manté tots els pendents; [manifest](2026-10-12-pr-554-uc071-consolidacio.json) preserva branch/head i 20 blobs.

#554 retirada administrativament com a candidata directa; no s'afirma absorció íntegra ni descart funcional. No recuperar overlay/backend antic en bloc ni substituir el model WEB #558 amb 81 taules històriques. #597 i #609 romanen obertes: no són equivalents; mapa/bootstrap/projector alternatiu i contracte sync_page necessiten reconciliació separada.

DOCUMENTAT: audit/manifest a main. IMPLEMENTAT: sense nou runtime en aquesta passada, projector parcial ja a main. PROVAT: comprovacions de bytes, NO execució PHP/MySQL/HTTP/E2E. VERIFICAT hosting/DESPLEGAT: no. Sense DDL, flags o importacions; DEV/TEST ajornats, NO-GO PRE/PROD.
