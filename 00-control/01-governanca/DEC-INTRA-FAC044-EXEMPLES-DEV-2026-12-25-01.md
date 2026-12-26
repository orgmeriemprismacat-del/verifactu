# DEC-INTRA-FAC044-EXEMPLES-DEV-2026-12-25-01 — Expedients ficticis de revisió visual

**SUPERADA PER [DEC-INTRA-FAC044-SIF-DEV-2026-12-25-01](DEC-INTRA-FAC044-SIF-DEV-2026-12-25-01.md)**: Meriem demana eliminar la vista alternativa i les taules QA d'intra_dev; només ruta FAC044 i taules reals SIF DEV. Històric conservat.

**25/12/2026 · Aprovada per Meriem:** crear expedients ficticis de diferents estats per revisar la gestió de devolucions a DEV, sense retorns reals ni activar cap flag.

## Implementació i abast
- Vista explícita `/gestio/devolucions/?mostra=1` (enllaç a la cua normal), només GET, host DEV exacte, entorn development i gate existent FAC044. Mateixa sessió, ACL de lectura, shell, CSS i projecció JavaScript que la cua operativa; no es substitueix ni es barreja amb la cua SIF.
- 17 projeccions sintètiques: pendent de retornar, tramitació, parcial, reserva pendent de decidir, incidència, completat, resolt sense nou retorn, petició, revisió fiscal, REGAL, canvi pendent, romanent, projecció WEB pendent/revisió, autorització parcial i traspassos. Identificadors deliberadament invàlids per a operacions reals, sense matrícules ni factures reals. Dades en memòria; no SQL, no registre de pagaments, no outbox, no Redsys, no fiscals, no correus.
- Mostra identificada amb avís i retorn a la vista real. Cercador, filtres, detall, imports, factures/historial ficticis i formularis de decisió reutilitzats; confirmar només informa que no hi ha efecte. Adjunts i enllaços a expedients reals deshabilitats. No és una simulació d'escriptura ni una prova funcional E2E de les transicions.
- Seguretat: POST amb mostra rebutjat després d'ACL; no es genera CSRF d'operació ni s'avaluen gates d'escriptura; cap crida a PendingRefundInbox::dispatch en GET de mostra; totes les peticions del JS FAC044 tenen guarda explícita; CSP connect-src none en mostra, logout real mantingut. No s'activa cap flag ni es modifica el circuit operatiu. La vista exigeix que el gate de lectura existent ja estigui actiu.
- Alternativa descartada: inserir casos falsos a les taules SIF o WEB, que podrien ser seleccionats per propietaris reals, projeccions, cues o conciliadors. No hi ha accés a BD/FTP del hosting des d'aquesta sessió.
- Validació offline: 17 casos passen projecció i tots els grups, cercador i imports; 5 negatives d'entorn/host/mètode/gate/selecció, guarda de xarxa executable, dues suites FAC044 existents i PHP WASM lint PASS. HTTP autenticat, visual a DEV i desplegament NV.

Fitxers de codi: `intranet/app/PendingRefundDevExamples.php`, `intranet/app/pages/gestio-devolucions.php`, `intranet/app/IntranetDevAccess.php`, `intranet/public/js/gestio-devolucions.js`, `intranet/public/css/gestio-devolucions.css`. Cal promoció selectiva dels cinc fitxers, no migració de BD ni canvi de configuració.
