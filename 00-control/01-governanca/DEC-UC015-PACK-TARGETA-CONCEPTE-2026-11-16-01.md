# DEC-UC015-PACK-TARGETA-CONCEPTE-2026-11-16-01 · Targeta PACK i concepte bancari

> **SUPERADA PARCIALMENT el 16/11/2026 per [DEC-UC015-PACK-REFERENCIA-IDPAG-2026-11-16-02](DEC-UC015-PACK-REFERENCIA-IDPAG-2026-11-16-02.md):** l'apartat de concepte bancari amb `info_pack.CODI` era incorrecte. El concepte aprovat del PACK utilitza l'`IDPAG` de la inscripció més la indicació del NIF/NIE/passaport. La resta de millores d'interfície continuen vigents.

**Data:** 16/11/2026  
**Decisió funcional:** expressament sol·licitada per la responsable en les captures de PAY-DEV.  
**Abast:** UX i referència de transferència del PACK (UC-015); no GRUP, CURS ni imports fiscals.

## Origen i correcció

La pantalla PACK encara mostrava el formulari antic de targeta, sense resum de preu, pagat i pendent. El concepte «10018» provenia de fer servir `info_pack.ID_PACK` per a `$this->codi`. L'original `original/web/InscripcioPack.php` distingeix `ID_PACK`, `CODI` i `TITOL`; l'original del correu `original/web/templates/dades/pagaments/missatgeTextManeresPagar2.php` demana el concepte «[CODI] + el número del NIF/NIE/passaport». La pantalla original no explicitava el document; ara hi figura per facilitar la conciliació.

1. El PACK mostra tres xifres i progrés, tant complet com fraccionat. El percentatge és estrictament visual i no autoritza cobraments.
2. La targeta adapta l'estil de CURS, centra camps fins a 720 px, alinea document i desplegable i presenta errors sota el camp. El camp de nom és del **pagador declarat**; el camp de document verifica el **document registrat a la matrícula** segons `PackPaymentGate`. El pagador pot ser diferent i revisar el seu document al pas fiscal. Ni el nom ni el document inicial acrediten titularitat de targeta ni substitueixen les dades de factura.
3. Fraccionament: les quantitats suggerides són 10, 20, 40 € estrictament inferiors al pendent, més tot el pendent. Només es mostren amb els tres flags i l'entorn DEV/TEST exigits també per `PackPaymentGate`; sense ells s'ofereix l'import complet pendent, mai quantitats parcials editables. El camp segueix editable; PAY/SIF imposa els límits sota locks.
4. El concepte de transferència mostra `info_pack.CODI` més la instrucció del NIF/NIE/passaport; `PACK|ID_PACK` continua només com a identificador intern de la matrícula.
5. Es conserven `PackCheckoutToken`, `/confirmarFacturacioPack/`, els camps POST, Redsys, DS_ORDER, idempotència, SIF, worker, factures i AEAT, sense canviar flags.
6. **OTP no inclòs:** la decisió `DEC-PAY-ACCESS-OTP-2026-11-14-01` limita el codi a CURS. Estendre'l a PACK requereix contracte i backend específics.

## Estat

**Implementat:** branques WEB i mirall privat PAY; manifest SHA-256 i JS/CSS amb versió pròpia. **Proves:** regressió estàtica `web/tests/uc015_pack_payment_ui_no_db.cjs`, proves d'entorn pendents. **Desplegat/FTP/PRE/PROD:** no acreditat. La mateixa versió dels fitxers s'ha de publicar tant a WEB com a PAY privat.
