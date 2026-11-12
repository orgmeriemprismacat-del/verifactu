# EXEC-INTRA-NOTIFICACIONS-CONTINUACIO-2026-11-12-01

**Data:** 12/11/2026. **Responsable:** Meriem.
**Estat:** continuació tècnica encarregada expressament («continua doncs») després de revisar main i la candidata #1691. Implementació en branca per revisió; sense fusió ni activació.

## Abast i motiu

Completar els productors WEB/INTRANET i les proves locals del sistema nou, sobre la PR #1691 i `main@eacb2202a`, preservant la [decisió de rols i ruta neta](DEC-INTRA-NOTIFICACIONS-ROL-RUTA-2026-11-11-01.md). La intranet original no tenia aquesta safata. Cap canvi de públic autoritzat, política fiscal, SMTP o canal de pagament.

- Rols, campana, API i destinataris continuen vinculats a `/notificacions/` i `apartats`, amb rols vigents de `usuaris.ROLS`. També es comproven les exclusions històriques del menú quan s'entra directament a l'AJAX.
- Els nous errors de `LegacyWebErrorLogger::record` (`Error`/`Exception`), `missatgeError` d'INTRANET i fallades 5xx del shell DEV es poden capturar amb opt-in. Els avisos de tipus `Warning` no s'incorporen en aquest adaptador. No es llegeixen correus ni es fa un backfill dels logs antics.
- El registre privat conserva només ID aleatori persistent, codi, severitat i data UTC. El text lliure d'excepcions es representa com `RUNTIME_ERROR`; no s'hi copien dades de petició, URL, NIF, stack traces ni cos de correu.
- WEB no obté accés a `intra_dev`: INTRANET consulta un feed WEB de només lectura amb una clau HMAC exclusiva i un destí HTTPS fix DEV. No es reutilitzen claus SIF ni es permet una URL enviada pel navegador.
- La importació local i WEB és CLI privada, limitada per lots. El cursor es confirma després de publicar; el replay usa el mateix ID i l'upsert existent. Canviar/truncar el registre atura el consumidor, sense reiniciar el cursor automàticament.
- Correcció de la col·lisió de `$root` entre el bootstrap de sessió i els dos AJAX de notificacions. Càrrega de més avisos i rebuig de respostes de refresc antigues per evitar que desfacin una lectura recent a la UI.

## Alternatives descartades

No importar bústies, substituir SMTP, executar xarxa dins de la resposta d'error, connectar WEB a la BD INTRANET, transportar diagnòstics crus, inventar rols nous o recrear les taules existents. El registre es replica com a dependència portable byte-idèntica als dos canals; un test n'exigeix la paritat.

## Lliurament, proves i límits

[Procediment, fitxers, proves i configuració](../../documentacio/07-operacio-i-desplegaments/INTRA-DEV-NOTIFICACIONS-COMPLECIO-2026-11-12.md). Proves locals amb dades sintètiques; no acrediten el hosting ni el TLS/login corporatius. L'audiència inicial, el desplegament, els permisos de fitxers/BDD, el secret privat i els cron/flags operatius continuen pendents de verificació a DEV. No es configura cap tasca automàtica ni s'envia cap correu.

**SUPERADA PARCIALMENT** la menció «productors no connectats» de la preparació del 11/11: ara hi ha hooks i consumidor en aquesta mateixa candidata. Es conserva com a antecedent; no implica integració a main ni posada en servei.
