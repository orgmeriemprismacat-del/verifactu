# UC-076 — reconciliació amb el nou recorregut UC-075

**Fotografia preservada. SUPERADA PARCIALMENT PER** el
[consumidor específic posterior](05-consumidor-intranet-2026-10-26.md)
quant a l'absència de consumidor UC-076. Els fitxers UC-075/client HMAC es
continuen preservant byte a byte; s'afegeixen fitxers UC-076 separats. Els
24 runners descrits aquí pertanyen al tall reconciliat, no al nou increment.

**Base propietària observada abans de publicar:**
`74c68f2ac2fe41f70fd0d4446c9455f7d9e5469f`, que afegeix UC-075 a #1316.
**Implementació UC-076 reconciliada:** `de479894352dc6b3d0e8036d987b1a198352bb9b`.
Main mantingut a `c9cea28632b15d041b5e1bd3fd20cf9daa1f6a45`.

El front UC-075 va avançar mentre s'implementava UC-076. S'han rebasat només els
commits locals encara no publicats; no es força cap branca remota ni es fa merge
a main. Es conserven totes les funcionalitats de la seva versió publicada:

- Context autenticat i auditoria d'execució UC-075, inclòs el nou argument del servei.
- Restauració de l'origen d'una anul·lació rebutjada; SUBSANACIO no altera aquella via.
- Comprovació del payload/cadena immutable abans de retornar un replay aprovat.
- Helpers TEST ja corregits per UC-075, sense una segona adaptació equivalent.
- Pantalla, JS, permisos, sessions i client HMAC d'Intranet **sense cap canvi UC-076**.
- Manifest com a unió de les entrades canòniques, UC-075 i les cinc classes noves UC-076.

El writer comparteix transacció i té dos mecanismes d'auditoria específics:
context UC-075 per anul·lació i observer UC-076 per subsanació. Tots dos executen
després de crear el registre i abans del COMMIT; els replays tornen abans d'afegir
cap altra auditoria. No hi ha un segon executor, cadena o cua.

`SifInternalApiClient::manageFiscalRecordCorrection`, aportat per UC-075, ja
serveix com a transport HMAC del mateix endpoint per als quatre missatges
UC-076. La pantalla/cas comú UC-074 pot consumir aquest contracte; aquest lot
no crea una pantalla fiscal competidora ni modifica `InvoiceQueryService` de #1296.

La fotografia inicial de la branca sense onze fonts de main queda **SUPERADA
PER la reconciliació amb UC-075**. El checkout conjunt actual ja conté tots els
paths declarats: l'inspector s'executa directament, sense cap superposició.

**Evidència final:** [24 runners, fonts i límits](../../05-proves-i-evidencies/UC-076/2026-10-26-reconciled/README.md).
22 casos SQL UC-076 i 32 comprovacions prèvies PASS; cinc runners fiscals UC-075,
quatre de la seva Intranet i el contracte Node VM també PASS. No són HTTP real,
MySQL8 ni concurrència de producció. Configuració real OFF i DDL sense aplicar.
