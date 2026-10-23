# UC-002 — reserva de comanda per factura davant recàrrega del workspace (23/10/2026)

**Àmbit:** només cobrament ordinari manual/transferència sobre factura SIF existent, al consumidor `intranet/js/alumnes-pagaments.js`. Propietari [#903](https://github.com/orgmeriemprismacat-del/verifactu/pull/903); composició [#1218](https://github.com/orgmeriemprismacat-del/verifactu/pull/1218). **DRAFT / NO-GO**, sense merge ni activació. No inclou UC-023, «Passar pagaments», primera F1, notes, SMTP, UC-047 o UC-058.

## Defecte i correcció

La protecció antiga `sifUc002InvoiceCommands` mantenia `{command,state}` exclusivament a la memòria de la pàgina. Després de refrescar la pestanya, el mateix `UUID_FACTURA` podia reobrir-se amb un `command_id` nou malgrat que la primera operació hagués arribat al COMMIT fiscal i la resposta s'hagués perdut. Això és un buit de l'UI; la protecció autoritativa SIF, el ledger i la clau idempotent continuen imprescindibles.

**Ara** l'editor escriu i rellegeix a `window.sessionStorage` un registre versionat `{v:1,uuid_factura,command,state}`, clau `uc002-invoice-command-v1:<UUID_FACTURA>`, abans del POST `efectuarPagament.php`. No desa ni imports, dades bancàries, nota, receptor fiscal, CSRF, token de sessió ni referència de transferència. Els valors d'UUID i els camps exactes es validen; una resposta corrupta, canvi de comandament, error de get/set/remove o storage absent és `STORAGE_ERROR`, **mai una reserva buida**.

En recarregar la mateixa pestanya, `IN_FLIGHT` i `UNKNOWN` es recuperen i deshabiliten l'edició. Un `STORAGE_ERROR` deshabilita tots els controls i mostra un missatge explícit de conciliació. No és una funcionalitat de reintentar, corregir o compensar rebuts.

`sifUc002ClearKnown(uuid,command)` només elimina la reserva quan la comanda coincideix i `removeItem` + una relectura confirmen l'eliminació. Tant l'ACK SIF coherent com els dos tipus de resultat explícitament **predispatch/no-mutation** han de comprovar el retorn abans de presentar el formulari com a reutilitzable. Si la neteja falla, el formulari segueix bloquejat; un rebut ja confirmat continua confirmat, però no s'inicia un segon CHARGE ni es rota la comanda local com si fos segura.

## Proves i procedència

- Font propietària/candidata idèntica: `intranet/js/alumnes-pagaments.js` **blob `b0d92571297c22e6bab8fc80d2f3aab77b01054b`**.
- Regressió de reobertura adaptada a storage: `intranet/tests/uc002-inflight-reopen.test.cjs` **blob `0e8855ab6b88d4c61f6cd03773f554b277926c43`**, **33/33 PASS en V8 amb mòduls Node simulats**.
- Suite nova de reserva i recàrrega: `intranet/tests/uc002-invoice-journal-reload.test.cjs` **blob `c64e6a38a26be34910c60e0b1437c1d79322d6bd`**, **24/24 PASS en V8 amb sessionStorage simulat**. Inclou mantenir UUID original, estat UNKNOWN, errors de get/set/remove, corrupció, registre aliè i barrera anterior al POST.
- Els comptatges anteriors són execucions del JS real recuperat de GitHub amb simulacions, **NO navegador ni Node natius**, ni PHP, servidor, xarxa, SIF o MySQL real.

## Límits i seguretat

El storage és només **de la mateixa pestanya**, no garanteix persistència després del tancament ni bloqueja una altra pestanya, sessió, dispositiu o usuari. Pot ser modificat o eliminat pel navegador i **mai** es tracta com a prova de liquidació/rollback. L'idempotència del servidor i els locks de cobertura exacta continuen sent la frontera fiscal. Una manca de storage bloqueja preventivament el consumidor, no autoritza una alternativa insegura.

Els punts HTTP `503` de cobrament i lectura, els dos GET econòmics legacy `410`, els flags OFF i la impossibilitat de reintentar un CHARGE amb ACK incert es mantenen. **NO EXECUTAT:** MySQL8 real/dues sessions, HTTP/HMAC/ACL/CSRF, navegador, PRE/PROD, SMTP, FTP, DDL ni acceptació conjunta. La certificació de desenvolupament acotat del cobrament existent continua **en branca** i requereix validació abans de fusionar o activar.
