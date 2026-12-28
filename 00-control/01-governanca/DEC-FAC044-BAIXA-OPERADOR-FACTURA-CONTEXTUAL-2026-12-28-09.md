# DEC-FAC044-BAIXA-OPERADOR-FACTURA-CONTEXTUAL-2026-12-28-09

28/12/2026 · Aprovació d'abast de Meriem: després del retest autenticat de DEV, «corregeix» els dos bloquejos (AL-012 / FAC-044), en mode transitori, cap flag i cap simulació al hosting.

## Observació verificable i causa de codi

El retest del disseny confirma el títol amb nom de curs, formulari A i botons de retorn/decisió visibles. Quatre casos QA són només de consulta. La preparació nativa de la matrícula 125458 (180 EUR) falla amb «Dades de l’operador no verificades»; encara no hi ha expedient visible per aquesta matrícula. A la consulta de l'expedient QA 125439, «Veure factura» A2026/2947 retorna conflicte 409 de scope. No s'ha confirmat cap baixa, rectificativa ni moviment.

- `Usuari` conserva null quan un camp de perfil no està informat. La signatura privada de la baixa exigia text per als tres camps, inclòs el departament, tot i validar l'actor i els rols prèviament. No s'ha de confondre una dada de signatura opcional amb la identitat/ACL de l'operador. No hem llegit directament la fila del perfil DEV; la incompatibilitat es reprodueix amb el model canònic.
- El lector PAY `InvoiceQueryService::viewEnrollmentDocuments` calculava el tipus però no el projectava. INTRA `selectCaseInvoice` exigeix inequívocament aquest camp per comparar tipus real i tipus de la fila. Inclús una factura única amb relació vàlida fallava de manera determinista. A més, PAY projectava només identificadors d'origen per a les línies: la vista contextual INTRA espera els camps de presentació directes. El defecte de contracte està verificat en codi; el log de l'error DEV concret no s'ha correlacionat.

## Correcció i límits

- `IntranetCancellationCommand`: null de perfil es representa com a text buit a la signatura, conserva exactament les dades de signatura existents, exigeix nom visible no buit, rebutja altres tipus inesperats. No inventa departament, nom o actor. La comprovació de sessió/actor/rols, la custòdia del journal i el propietari de baixa, l'ACK, les reserves i les condicions econòmiques/fiscals no canvien.
- `InvoiceQueryService`: incloure el tipus fiscal llegit del document. Projectar únicament CONCEPTE, DETALL i TOTAL de les línies amb SOURCE_TYPE i SOURCE_ID directament de la matrícula exacta; conservar només metadades d'origen de les altres línies i relacions heretades. No inferir tipus de document des del cas ni substituir la prova de pertinença. Preservar el control FULL, la denegació MINIMAL, la coincidència única, l'ACL independent i la custòdia PDF UC080.
- Sense canvis de flags, cron, SQL, credencials, autoritzacions externes ni dades de DEV. S'ajornen els casos complexos de DEC-FAC044-ESSENTIAL-DEMO-2026-12-29. No s'afirma que els 15 expedients existeixin ni que una devolució, baixa o factura s'hagi confirmat.

## Proves i desplegament

PHP WASM 8.5.13: lint quatre fitxers PHP PASS. `intranet/tests/cancellation-command.php` PASS fins al final amb Usuari/Text canònics: departament null, signatura existent intacta, cognom absent, nom buit denegat, identitat i rols conservats. `sif/tests/run-uc007-selected-enrollment-query-sqlite.php` PASS: sortida real del servei PAY consumida pel selector INTRA, F1 i R1, tipus divergent rebutjat, només detalls de la matrícula exacta i MINIMAL sense PDF. `intranet/tests/fac044-case-invoice-contract.php` 16 afirmacions PASS; `intranet/tests/consulta-alumne-economic-history.php` PASS (avís de desprecació PHP 8.5 preexistent).

Penjar amb FTP del mateix main:
- INTRA `intranet/app/IntranetCancellationCommand.php`.
- PAY `sif/src/Service/InvoiceQueryService.php` a l'arbre privat `src/Service/` del PAY DEV, no a `public/`.

Retest físic: recarregar, recuperar la preparació de 125458 i, si no en té, desar i comprovar la baixa amb pendent de revisió econòmica. A FAC044 consultar la factura relacionada A2026/2947; comprovar també A2026/2956 des de la matrícula. El PDF només estarà disponible si el seu canal independent ja està habilitat i acreditat, mai activat per aquesta correcció. Si hi ha 409/503, conservar la denegació i correlacionar el log. El desplegament i retest DEV de la correcció continuen NV.
