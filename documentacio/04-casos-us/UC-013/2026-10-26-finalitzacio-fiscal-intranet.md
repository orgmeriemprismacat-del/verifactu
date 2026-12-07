# UC-013 — tram fiscal del canvi de curs des de la intranet

26/10/2026. Continuació tècnica de l’encàrrec vigent. DOCUMENTAT i IMPLEMENTAT en branca; proves locals acotades a l’informe indicat avall. No desplegat. PENDENT VALIDACIÓ FISCAL dels supòsits reals; no es declara tancada la UC global ni verda la suite general.

## Comportament implementat

La pantalla de finançament incorpora la proposta fiscal del canvi de curs després del handoff acadèmic verificat. `SIF_USOC_COURSE_CHANGE_FISCAL_UI_ENABLED=1` mostra el formulari; està ocult per defecte. Les autoritzacions UC-074 i UC-005 i el gate d’execució USOC continuen sent independents al servidor. Les capacitats retornades indiquen que es pot presentar una petició, no substitueixen les aprovacions fiscals.

Cada pagador amb factura origen necessita una aprovació humana pròpia. El tipus R1/R3/R4 no té valor predeterminat: cal seleccionar-lo i aportar fonament legal, fets i consentiment explícit. El pont específic UC-013 reutilitza `FiscalCorrectionApprovalService` amb el motiu CANVI_CURS i els imports calculats al servidor. S’elimina l’enllaç al tractament genèric, que construeix un altre context de rectificació i no produïa l’aprovació exigida per aquest flux.

La proposta incorpora les empremtes de la font fiscal i de la correcció. La font es torna a comprovar sota el bloqueig de factura abans de registrar l’aprovació. Les repeticions recuperen el mateix esdeveniment d’auditoria; la comparació JSON canònica conserva valors i tipus malgrat l’ordre de claus de MySQL. Una aprovació desactualitzada exigeix nova revisió, sense eliminar l’auditoria anterior. La recuperació exigeix el mateix actor, entorn, cas i pagador.

L’execució demana data UTC vàlida amb segons, referències d’aprovació diferents per pagador i confirmació final. El proxy aplica una llista de camps admesos, sessió, permís, origen i CSRF; actor i rols provenen del servidor. No accepta imports o rectificacions del navegador. Si encara no hi ha factura d’entitat, es demana expressament el seu destinatari fiscal complet i només l’aprovació de l’alumne.

El navegador conserva únicament identificadors de petició per recuperar l’estat, sense justificacions ni dades del destinatari. Canviar el context o l’evidència invalida el consentiment. Davant una resposta incerta es consulta l’estat abans de continuar; FISCAL_EXECUTING i REVIEW no provoquen una nova emissió automàtica. El resultat mostra factures, saldos i excés pendent de seguiment sense confondre rectificació amb devolució.

## Fitxers i verificació

Productors: `intranet/alumnes-usoc-financament.php`, `intranet/js/alumnes-usoc-canvi-curs-fiscal.js`, proxy `intranet/ajax/alumnes/sifUsoc.php`, `UsocInput.php` i client HMAC existent. Consumidor: `sif/public/api/usoc/manage.php`, `UsocCourseChangeFiscalApprovalService`, `UsocCourseChangeCapabilities`, servei d’execució i aprovador fiscal central. Dependències acadèmiques, tarifes, custòdia de fons i checkpoints són les documentades als increments anteriors; no es copia ni modifica `original/` o `codi-drive/`.

Evidència reproduïble: [resultats-finalitzacio-fiscal-intranet.json](../../05-proves-i-evidencies/uc013-2026-10-26/resultats-finalitzacio-fiscal-intranet.json), amb ordres, resultats i hashes de codi abans/després. Inclou interfície simulada, frontera HTTP local, API signada amb MySQL 8.4, aprovació per pagador, replays, font desactualitzada, entitat sense factura prèvia i regressions acadèmiques/checkout/fiscals. El workflow `uc013-intranet-offline.yml` incorpora aquestes comprovacions. Resultat: **38 ordres PASS**, fonts de codi estables durant l’execució; entre elles 49 comprovacions de la interfície fiscal, 81 de frontera HTTP, 15 proves d’execució fiscal i 10 del servei central d’aprovació. També passen 15 proves acadèmiques/Moodle i 9 del checkout/callback/worker. L’informe és acotat: el diagnòstic preexistent de PACK i de la suite general continua separat.

## Abast i operació

Aplica DEC-SIF-2026-10-12, DEC-FRAC-2026-10-11-04/05 i DEC-USOC-TARIFA-DESCOMPTES-2026-10-16-01. No introdueix tarifa, qualificació tributària automàtica ni nova decisió de negoci. Els tipus i evidències de prova són sintètics. No s’han activat flags, publicat codi, migrat bases reals, contactat TPV/Moodle real, enviat SMTP ni tramès registres a AEAT. La validació d’entorn i el desplegament són estats separats.
