# DEC-MIG-MASTER-REFRESH-2027-01-01-01 — Actualització automàtica del panell mestre

**Estat:** ACORDADA quant a presentació. **Data:** 01/01/2027. **Aprovació:** Meriem demana explícitament refrescar el panell cada 10 segons per seguir el procés sense recarregar-lo manualment. Continuació de DEC-MIG-MASTER-WORKFLOW-2027-01-01-01 i DEC-MIG-PROD-OPERATOR-FORM-2027-01-01-01. No autoritza cap nova operació, flag, DDL, DML o permís.

## Contracte

- Només quan el checkpoint privat vàlid de la cua del mateix entorn és QUEUED o RUNNING i no hi ha cap lot anterior actiu/incert. El formulari diagnòstic DEV de només lectura queda manual. En un panell autenticat reutilitza el nonce CSP existent i fa una única GET de lectura a la mateixa URL cada deu segons (després de la resposta anterior). No es crida el cron ni cap POST; no canvia el controller, el worker, els checkpoints, les proves o configuracions. La sessió conserva la seva caducitat absoluta i verificació existent.
- Actualitzar només la regió mestre i els controls de la cua amb la resposta autenticada. Preservar desplegables oberts i posició. No reemplaçar mentre l'operadora interacciona amb formularis; aturar en submit; no poll en pestanya oculta. Reintentar una consulta temporalment no disponible (p. ex. lock), sense llançar cap tasca. Amb sessió no disponible, login o vista no vàlida, aturar i indicar actualització manual; amb resultat terminal o pausat/revisió/incert, mostrar la vista nova i aturar automàticament.
- No s'inventa un percentatge o temps restant que els informes no contenen. Controls i autorització original no canvien. No es relaxa CSP ni s'afegeix ruta de xarxa, script extern o dada arbitrària a JS.

## FTP i validació

Única excepció estrictament de presentació a la regla de no canviar fitxers vinculats a un run en curs: `sif/private/migration-master/panel.php` no és dins de lotVersion(), ni configPins() del coordinador, ni el fingerprint del cens priority-check. Pujar únicament aquest fitxer en PAY PROD; evitar substituir public/migracio.php, workflow.php, propietaris natius, configuracions o estats. Copiar de manera íntegra, idealment substitució atòmica; actualitzar la pàgina una vegada. Cap canvi al cron necessari. Si el PHP-FPM encara serveix una versió antiga, no reexecutar ni reiniciar el run.

Proves de contracte PHP 8.3 WASM: 38 panell (18 noves), 138 auth, 44 prioritat, 56 reconstrucció, 41 cua PASS, parser PASS. Fixture Chromium local amb CSP existent, quatre peticions GET (inicial, 503 temporal, actualització en curs, terminal), desplegable obert preservat, token original intacte, revisió de la cua actualitzada, aturada terminal PASS. No dades, MySQL, hosting real, migració o desplegament executats. Validació física pendent.
