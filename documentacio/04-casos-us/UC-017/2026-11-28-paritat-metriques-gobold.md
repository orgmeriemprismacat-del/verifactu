# UC-017 — Paritat de mètriques Gobold WEB/PAY (2026-11-28)

Correcció tècnica sota [DEC-UC017-PDF-REGAL-EXTRACCIO-2026-11-28-01](../../../00-control/01-governanca/DEC-UC017-PDF-REGAL-EXTRACCIO-2026-11-28-01.md), #2028 / #2026 / #2032. No es modifica el contracte del renderitzador, el disseny, ni cap regla funcional o fiscal.

Diagnòstic: els dos TTF cachejats de Dompdf tenen els mateixos blobs Git. Els quatre UFM/UFM.JSON de Gobold Bold i CUTS tenen contingut idèntic quan es normalitzen CRLF a LF. Es conserva exactament el contingut LF de PAY i es normalitza WEB a aquests bytes. El manifest PAY no es modifica perquè els seus fitxers no canvien. Els atributs Git específics de les mètriques fixen LF en ambdós canals, també en checkouts Windows. No es normalitza la resta del vendor ni es canvien binaris.

Regressió sense BD: `php web/tests/gift_card_font_parity_no_db.php`. Comprova registre de famílies Gobold, paritat SHA-256 dels sis fitxers cachejats, entrades del manifest i LF als quatre fitxers de mètriques.

Aquesta correcció és de paritat binària, no prova que la composició visual del PDF real sigui igual. Pendent render Dompdf real, fonts efectivament carregades, comparació visual dels sis dissenys, cache i desplegament WEB/PAY DEV/PRE. No s'ha activat cap flag ni s'ha modificat un PDF custodiat.

## Validació ampliada

Els TTF originals `web/public/fonts/Gobold_{Bold,CUTS}.ttf` coincideixen amb les còpies privades PAY i amb els TTF cachejats de Dompdf. La regressió de fitxers comprova ara també aquests orígens i les seves entrades al manifest.

Prova nativa addicional: `php web/tests/gift_card_font_render_no_db.php`. Executa els dos Dompdf en processos PHP aïllats, valida que les famílies es resolen als TTF locals esperats, compara amplades i alçades de textos sintètics amb accents a tres mides, i exigeix un PDF d'una pàgina amb dues fonts TrueType incrustades. Sense dades personals, xarxa, BD, SMTP ni escriptura de PDF. No substitueix la prova visual dels sis dissenys originals. L'entorn local no disposa d'ext-dom ni ext-mbstring; render real pendent.

## Autorització d'integració — 28/11/2026

La responsable demana expressament «CONTINUA I INTEGRA» després de ser informada dels límits de CI i render. Autorització limitada a #2058, no a #2032 ni al desplegament o activació de REGAL. Reconciliació selectiva amb main `92b0d92170f845bfa53eabf6071d0038fc026aa7`: les vuit entrades Gobold del manifest continuen intactes, els sis fitxers cachejats candidats coincideixen amb PAY de main. Els workflows anteriors han fallat; no s'han pogut recuperar els logs (404). No es declara PASS de CI ni de render real.
