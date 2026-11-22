# Desactivar l'autocompletat als camps d'inscripció i facturació de la WEB

**ID:** DEC-UI-FORM-AUTOCOMPLETE-OFF-2026-11-21-01  
**Aprovació:** 2026-11-21, responsable del projecte, en confirmar «a tots els camps» a la proposta d'aplicar autocomplete="off".  
**Aclariment aprovat:** 2026-11-22, la responsable exclou expressament INTRANET: «lo que seria de la intranet no ho facis. allà omplim nosaltres i pot estar habilitat».  
**Estat de decisió:** ACORDADA AMB ACLARIMENT D'ABAST.  
**Abast definitiu:** únicament WEB (inscripcions CURS, PACK, GRUP, confirmacions i facturació CURS/PACK/GRUP/receptor). **INTRANET exclosa:** no modificar-ne cap formulari, ni desactivar-ne l'autocompletat.

## Regla

- Indicar `autocomplete="off"` als formularis i a tots els controls emplenables `input` (excepte ocults i botons), `select` i `textarea` de les pantalles incloses en l'abast.
- Cobrir també els camps injectats per AJAX o creats dinàmicament amb JavaScript; per això s'instal·la un script únicament a WEB, sense canviar lògica de negoci.
- No esborrar valors ja escrits ni dades fiscals preemplenades deliberadament des del servidor. No interferir en validacions, estats, enviament o pagaments.
- No s'estén a tots els formularis del web (p. ex. cercadors, contacte, inici de sessió o l'àrea d'alumne). Aquesta aprovació respon a la pregunta sobre els formularis d'inscripció i facturació.
- La prohibició de copiar/enganxar al camp de confirmació del correu és una tasca separada; no s'implementa aquí. A INTRANET es conserva el comportament original: l'autocompletat pot continuar habilitat.

## Límit tècnic

`autocomplete="off"` és una petició al navegador i **no garanteix** que Chrome, Safari, gestors de contrasenyes o extensions deixin d'oferir autocompletat. No s'afegeixen paranys de formulari, camps ficticis, restriccions de teclat ni neteja forçada que afectin l'accessibilitat.

## Alternatives

S'ha descartat limitar el canvi als camps de confirmació del correu: la responsable ha escollit explícitament tots els camps dels formularis indicats. També es descarta impedir el preemplenament legítim del servidor, perquè és una funcionalitat diferent de l'autocompletat del navegador.

## Traçabilitat

- Branca: `fix/ui-autocomplete-off-inscripcions-facturacio-20261121`.
- Codi: `web/public/js1619773569/prisma-autocomplete-off.js` i les pàgines WEB implicades. **Cap fitxer INTRANET es modifica en la PR final**.
- Prova unitària/contracte sense BD: `web/tests/prisma_autocomplete_off_no_db.cjs`.
- Estat: DOCUMENTAT i IMPLEMENTAT EN BRANCA; validació navegadors reals, E2E/HTTP, merge i desplegament PENDENTS. INTRANET queda fora de la PR.

La distribució del mateix codi WEB al checkout PAY es conserva com a mirall a `sif/private/checkout-release/`, amb l'actiu JS i el `release-manifest.json` sincronitzats. Això no és un canvi del nucli fiscal ni de cap funcionalitat d'INTRANET.

No s'alteren cap flux fiscal, base de dades, camps obligatoris, Redsys o gestió d'identitats.
