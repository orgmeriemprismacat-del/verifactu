# Consulta alumne — pantalla principal V12 (27/12/2026)

## Abast i referències
- Acord de Meriem: limitar aquesta intervenció a cercador, selecció de l'alumne, fitxa general, agrupació i accessos de les inscripcions. Els interiors de Consulta informació, Canvi de curs, Baixa, Factures, Certificat, Gestió de diners i Pagador queden als seus xats.
- Comparació: maqueta aportada `Consulta-alumne-DEV-v3 (1)(2).html` (títol intern v6), original `original/intranet/alumnes-mostrar-alumne.php`, `original/intranet/js/alumnes-mostrar-alumne.js`, renderitzador canònic de les files `intranet/app/Intranet.php::__mostrarFilaResultatCerca` i captures DEV de la responsable. Els HTML de prototip no són fonts de dades.
- Shell compartit intacte; color blau #486aa9, botons secundaris #f0f8ff, cap duplicació de títol global. S'ha triat un màxim de 1280 px per evitar compressió de la taula a escriptori; a amplades menors les taules tenen scroll propi.
- No s'activa cap flag ni s'alteren ACL, CSRF, escriptors, consultes MySQL o API fiscal. Es mantenen els avisos de lectures parcials i els controls no autoritzats.

## Correccions
1. Regions d'estat i avisos reposicionades immediatament després del cercador, abans dels resultats. Cerca normal amb NIF/NIE, email, cognoms i telèfon; en avançada el nom ocupa el lloc del telèfon i només s'envia el filtre visible; es conserven els altres filtres i el comportament de neteja.
2. Tornar al llistat de coincidències conservant criteri i ordre; cap consulta d'un alumne anterior després de canviar el context. Ordenació amb botons natius, capçaleres i aria-sort.
3. Dades personals amb llapis accessible (mateixa autorització), labels i valors llegibles. El control acadèmic separat queda en la zona d'accions de la fitxa quan existeix aquesta capacitat; no se'n canvia la política.
4. Tipus I/R/P/G amb els quatre colors de la maqueta; estats reals de WEB amb badges (inscrit verd, no inscrit ambre, baixa/morós vermell, canvi lila, duplicat gris). Els senyals de la fila de l'original es conserven separats de l'estat i les icones, amb contrast, mida i àrees clicables més grans. Canvi/baixa no disponibles són botons realment desactivats. Es preserven IDs de matrícula i handlers autoritzats.
5. Agrupació per estat sense interferència de `.d-flex !important`: apartats buits no es reobren; avisos de fallada no es confonen amb buits. «Altres inscripcions» es deriva del llistat total i dels quatre grups només quan tots els grups s'han pogut consultar; no inventa matrícules ni estats. El DOM total roman disponible per als lectors contextuals.
6. CSS limitat al contingut principal, no als interiors dels modals. Cache busting dels dos assets.

## Evidència
- PHP WASM CLI: lint dels tres PHP modificats; test-student-list-batch-query 30 comprovacions PASS; test-student-search-reader-no-db PASS (Sodium positiu no verificat); test-student-v12-native-layout-no-db PASS; test-student-native-recovery-no-db 16 PASS. Sense MySQL ni hosting.
- Node: 20 de 21 fitxers PASS incloses les proves de seguretat, async-race, V12 i el nou test de filtres. Un test preexistent REGAL continua fallant al contracte de guardes de transacció FAC-044: `sif/public/api/payments/pending-refunds.php` inclou walletMulti/usocInvoice a la guarda d'inici però no a la de commit. No es modifica el circuit fiscal en aquesta PR; cal revisar al xat Gestió de diners. No és una fallada introduïda pel CSS o cerca.
- Fixtures de navegador incloses però no executades: el binari Chromium de l'entorn no està instal·lat, malgrat el wrapper. No s'ha verificat visualment l'aplicació autenticada DEV ni les connexions reals. No hi ha desplegament FTP executat.
- Acceptació posterior: compte QA DEV de mínim privilegi, dades de prova, cap flag nou; validar pantalla a 1440/1280/390 px, cerca/neteja/avançada, múltiples coincidències, plegats, tots els grups, tipus, estats, personal i notes, permisos i accés als modals. Les proves visuals i els casos de mutació són independents.
