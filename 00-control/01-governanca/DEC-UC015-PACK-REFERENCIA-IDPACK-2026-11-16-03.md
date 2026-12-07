# DEC-UC015-PACK-REFERENCIA-IDPACK-2026-11-16-03 · Referència de transferència PACK amb ID_PACK

**Data:** 16/11/2026  
**Criteri vigent:** l'aclariment explícit de la responsable substitueix IDPAG per **ID_PACK**.  
**Abast:** UC-015; concepte bancari del PACK a la pàgina WEB/PAY i al correu de confirmació d'inscripció PACK; sense canviar CURS, GRUP, Redsys, SIF, imports, titulars, IBAN, ni la lògica de cobrament.  
**Supera:** [DEC-UC015-PACK-REFERENCIA-IDPAG-2026-11-16-02](DEC-UC015-PACK-REFERENCIA-IDPAG-2026-11-16-02.md) i la part bancària de [DEC-UC015-PACK-TARGETA-CONCEPTE-2026-11-16-01](DEC-UC015-PACK-TARGETA-CONCEPTE-2026-11-16-01.md).

## Regla

El concepte de transferència o ingrés bancari és **`[ID_PACK] + el número del teu NIF/NIE/Passaport`**, amb el valor **numèric** de `info_pack.ID_PACK`. No utilitzar ni `inscripcions.IDPAG` ni el codi comercial `info_pack.CODI` com a referència bancària. El document personal s'indica manualment pel pagador al banc i no s'insereix automàticament a la pàgina.

El valor de la referència és el mateix a la pantalla i al correu. S'empra l'ID_PACK numèric sense afegir-hi el prefix comercial `P` al concepte; l'original del correu incloïa `P+ID_PACK` i l'original de la pantalla mostrava el valor numèric, per això s'ha unificat explícitament el text de tots dos canals.

## Font del valor i seguretat

- **PAY:** recupera el marcador històric `PACK|ID_PACK` d'`inscripcions.OBSERVACIONS`, amb validació de format, unicitat i existència de la fila `info_pack`; només aleshores el conserva a `PagamentGrupAutomatic::$idPack` per presentar-lo a la targeta bancària. Si no és vàlid, fallar tancat.
- **WEB (correu):** en crear l'alta, obté `ID_PACK` de la fila activa de `info_pack` comprovada a SQL i el reutilitza al marcador del correu. No pren la referència només del valor de la petició.
- **IDPAG:** es manté per als tokens signats de `/pagaments/...`, l'associació de matrícules i les operacions econòmiques existents. No canvia de significat.

## Fitxers i comprovacions

S'actualitzen `web/app/PagamentGrupAutomatic.php`, `web/app/templates/dades/pagaments/textManeresPagarVersioWebTransferencia.php` i `web/public/ajax/enviarInscripcioPack.php`, amb els equivalents de `sif/private/checkout-release/` sense esborrar diferències pròpies dels workers. S'actualitza la regressió `web/tests/uc015_pack_payment_ui_no_db.cjs` i les tres empremtes SHA-256 afectades del manifest privat PAY.

**Proves pendents:** execució Node/PHP, MySQL8, SMTP, HTTP/UX i FTP. La fusió a `main` no constitueix un desplegament.
