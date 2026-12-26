# DEC-UC004-QUATRE-PASSOS-2026-12-25-01 — Quatre passos i dades automàtiques UC004

**Acord exprés de Meriem, 25/12/2026:** manté l'estil actual; cerca a partir de tres caràcters amb alerta i sense placeholder; corregir alerta en seleccionar entitat; separar dades fiscals, dades factura i factura emesa; construir línies, imports, observacions i marca prèvia automàticament; identificació amb noms comprensibles i preemplenar país/província.

## Abast i motiu

- El prefix literal ja es troba al backend; el mínim es comunica en alerta només si la consulta és invàlida. L'estat de cerca continua sota resultats sense moure la resta.
- Quatre passos accessibles, retorn als passos anteriors abans d'emetre, selecció d'entitat sense previsualització fiscal anticipada. La fitxa del receptor es consulta amb GET mateix origen, gate DEV i ACL EDIT existents. No s'obre cap escriptor nou. L'emissor V4 i el responsable de l'entitat mantenen els circuits signats i revisió explícita.
- País, identitat i província persistits a `intra_manual_invoice_entity_fiscal` tenen prioritat. Si no hi ha fitxa i el NIF té format espanyol i el CP de l'entitat té prefix vàlid, es proposen ES/NIF i província pel prefix (no es considera domicili verificat, ni s'infereix de l'alumne). Si la lectura falla o no hi ha evidència suficient, camps pendents de declaració. La proposta ha de ser revisada al pas 2 i acceptada al preview signat del pas 3. No modifica la fitxa. Es conserva la política de confirmació fiscal per identificadors estrangers i no es presenta un codi AEAT com a etiqueta.
- El contracte SIF V4 ja retorna `legacy_concept1` (curs i «realitzat per:» tots els participants), línies autoritatives per matrícula, preu i total. Presentar resum automàtic i taula concepte/detall/quantitat/preu/import, sense agregar línies fiscals que porten `source_id` individual, ni modificar imports, cobertura o idempotència. Observacions per defecte «Factura abans de realitzar pagament». `emesa_abans_cobrament=1` imposat pel SIF; marca informativa no editable a la pantalla; E_FACT independent.
- El proxy podia retornar el mateix 503 tant si URL UC004 no definida com si client signat no disponible. El destí DEV canònic es resol només si la URL no està definida/buida sota gate DEV existent; un destí explícit incorrecte continua rebutjat, path exacte, HMAC, context V4 i roles intactes. Diagnòstic segur per fase al log i missatge Català. No s'afirma que sigui la causa efectiva del 503 del hosting: pendent de confirmar amb la resposta/log DEV.
- Alternatives descartades: recuperar l'emissor llegat, habilitar flags/IDs estrangers, aglutinar línies fiscals sense prova de cobertura, deduir domicili amb certesa des de CP, fer la previsualització en seleccionar entitat.

## Evidència i límits

- Node --check; 13 comprovacions estàtiques Node; 7 comprovacions PHP WASM de preemplenament; lint PHP WASM dels 5 fitxers PASS. Sense MySQL real, navegador autenticat, crida PAY, correu ni emissió efectiva.
- FTP conjunt de vista PHP, JS, CSS, proxy, endpoint entitats i nou helper PHP. Cap flag, dada, migració o secret canviat. No GO de release: comprovar amb un NIF conegut, dades fiscals reals, previsualització i resposta V4 a DEV; mantenir vigents restricció mateix curs/edició i validació fiscal.
