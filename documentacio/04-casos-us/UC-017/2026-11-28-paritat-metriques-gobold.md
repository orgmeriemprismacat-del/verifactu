# UC-017 — Paritat de mètriques Gobold WEB/PAY (2026-11-28)

Correcció tècnica sota [DEC-UC017-PDF-REGAL-EXTRACCIO-2026-11-28-01](../../../00-control/01-governanca/DEC-UC017-PDF-REGAL-EXTRACCIO-2026-11-28-01.md), #2028 / #2026 / #2032. No es modifica el contracte del renderitzador, el disseny, ni cap regla funcional o fiscal.

Diagnòstic: els dos TTF cachejats de Dompdf tenen els mateixos blobs Git. Els quatre UFM/UFM.JSON de Gobold Bold i CUTS tenen contingut idèntic quan es normalitzen CRLF a LF. Es conserva exactament el contingut LF de PAY i es normalitza WEB a aquests bytes. El manifest PAY no es modifica perquè els seus fitxers no canvien. Els atributs Git específics de les mètriques fixen LF en ambdós canals, també en checkouts Windows. No es normalitza la resta del vendor ni es canvien binaris.

Regressió sense BD: `php web/tests/gift_card_font_parity_no_db.php`. Comprova registre de famílies Gobold, paritat SHA-256 dels sis fitxers cachejats, entrades del manifest i LF als quatre fitxers de mètriques.

Aquesta correcció és de paritat binària, no prova que la composició visual del PDF real sigui igual. Pendent render Dompdf real, fonts efectivament carregades, comparació visual dels sis dissenys, cache i desplegament WEB/PAY DEV/PRE. No s'ha activat cap flag ni s'ha modificat un PDF custodiat.
