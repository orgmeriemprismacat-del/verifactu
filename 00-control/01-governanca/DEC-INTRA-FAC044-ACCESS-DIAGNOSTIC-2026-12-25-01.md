# DEC-INTRA-FAC044-ACCESS-DIAGNOSTIC-2026-12-25-01 — Diagnòstic d'accés FAC-044 i resolució exacta de l'ACL

**Data:** 2026-12-25. **ACORDADA expressament per Meriem:** «revisa per què es bloqueja l'accés a gestio de devolucions, afegeix un diagnostic de l'error real i corregeix-ho. integra-ho amb el main, mantenint el mode transitori i sense activar cap flag.»

## Evidència i límits

L'operadora informa de «Accés no disponible» a `/facturacio/gestio-devolucions/`. Ha acreditat per SQL una única fila d'apartats amb la URL nova i rol coincident de visualització/edició, les cinc taules `pending_refund_*` i `internal_api_request` a sif_dev, i zero expedients/accessos. El missatge citat correspon al catch anterior al dispatch PAY del GET. El motiu concret al hosting encara no és verificable; una cua buida no és un error ni acredita per si sola la configuració HMAC.

## Regla i implementació

- FAC044 conserva la frontera runtime i el gate existent, autenticació serialitzada revalidada contra WEB/INTRA, timeout de 1800 segons, ACL READ/WRITE, permisos de cas, HMAC, CSRF, totes les portes d'operació i autorització de devolució; cap fallback de permisos ni concessió nova.
- Corregir la doble lectura del catàleg (una consulta binària per resoldre alias i una altra consulta de rol amb col·lació diferent) amb una lectura exacta de la mateixa fila que retorna la política pertinent. Absència o duplicitat segueix denegada; READ no requereix SELECT de la columna EDIT. WRITE conserva READ+EDIT. No alterar altres rutes ni mode normalitzat.
- Corregir la conversió indiferenciada d'errors de sessió/infraestructura a 401 i el tractament de resultats SQL falsos: una fallada d'infraestructura bloqueja amb 503; la sessió invàlida continua en 401. El bootstrap comú conserva les mateixes comprovacions i comunica només fases fixes.
- Mostrar un codi de fase FAC044 i una referència aleatòria en text i a `X-Prisma-FAC044-Diagnostic`; registrar fase, HTTP, tipus genèric, basename/línia d'origen (sense path) i número del driver MySQL (si existeix). La fase concreta de principal/credencial queda només al log privat. No registrar missatges d'excepció, SQL, stack traces, cookies, claus, DSN, identificadors d'usuari, imports o contingut PAY. No redistribuir un error remot no fiable. Preservar el status PAY quan la resposta és invàlida, sense exposar-ne el cos. La cua buida vàlida continua sent HTTP 200.
- Alternatives rebutjades: obrir el menú sense sessió o permisos, afegir una segona fila de catàleg, activar un flag, provar un writer o crear expedients artificials. Tampoc es modifica el model fiscal ni cal DDL nova.

## Operació i validació

[Guia de diagnòstic i desplegament](../../documentacio/07-operacio-i-desplegaments/INTRA-DEV-FAC044-DIAGNOSTIC-2026-12-25.md). Relacionada amb DEC-INTRA-CONNEXIONS-RUNTIME-2026-12-25-01 i la correcció d'accessibilitat del mateix dia. El pin de seguretat de `inc/comprovarSessio.php` canvia: requalificar separadament les aprovacions de codi UC001 i identitat PRE/PROD, no canviar els pins ni activar gates automàticament.

**DOCUMENTAT/IMPLEMENTAT:** fitxers FAC044 i bootstrap comú. **PROVAT:** PHP 8.5.13 WASM, lint 9/9; diagnòstic pur 16 comprovacions, bootstrap 19/19, ruta ACL i intake privat PASS. **VERIFICAT/DESPLEGAT:** MySQL/PHP 8.4 HTTP/FTPS DEV/PRE/PROD NV; no GO operatiu sense prova real. No canvis de secrets, flags o BD.
