# Consulta alumne · continuïtat V12 i fonts independents (26/12/2026)

Base: `622c739e4fd2fcef3f725d80f745e7072ef1954a` (#2338). Es mantenen els cinc HTML de referència de la decisió V12, el shell comú i les presentacions integrades. Aquest increment corregeix errors de programació, no copia efectes simulats.

| Àmbit | Canvi | Límit |
|---|---|---|
| SIF / PAY | Client de consulta DEV amb àmbits STUDENT_READ, PAYER i TERMS, credencial HMAC original, URL/camí exacte i allowlist d'accions de lectura. No valida configuracions alienes de facturació o rectificació abans de consultar. | Sense bypass de flag, rol, permisos o endpoint explícit conflictiu; fora de DEV conserva el client existent. |
| Identitat | DNI binari en selecció de darrera matrícula. Una correcció amb àncora obsoleta no elimina les altres verificades; avís visible. | No reconstrueix journal absent, ni modifica identitat fiscal o Moodle automàticament. |
| Moodle | Conserva els accessos de curs verificats si falla la lectura personal. Reintentar manualment sense reutilitzar un context de matrícula canviat. | Accessos personals només amb identitat i pertinença verificades. |
| Factures | Acció POST READ `enrollment_invoices`: projecció de documents vinculats i metadades PDF amb comprovació de relació, sense exigir l'historial auxiliar de moviments. UI diferencia aquesta consulta dels imports atribuïbles. | Requereix la resposta FULL UC042 signada i autoritzada; no afebleix el gate UC080, no exposa fitxers/camins privats i no garanteix resposta si SIF no està operatiu. |
| Certificat | Distingir error de consulta SQL (503), matrícula absent (404) i context ambigu (409). | No emetre amb àncora o elegibilitat no verificades. |
| Traspassos | Previews de FAC044 separades per actor i expedient, caducitat, ús únic, una revisió vigent per expedient i màxim 16. Consum abans de confirmar i cap reintent automàtic. | Es conserva el propietari de reassignació fiscal, la reserva, la versió i l'empremta de la selecció; no es realitzen moviments. |

Proves: Node 14 suites específiques (incloent lectura econòmica, modal/raça, transferència, V12 i pagador); contractes PHP WASM de transport, projecció PDF/lectura documental i identitat parcial, parse dels PHP modificats. La suite estàtica general de seguretat té assertions antigues sobre la ruta de cerca original i altres versions; no es declara PASS. No s'ha executat HTTP DEV autenticat, MySQL, Dompdf real, proves visuals de navegador ni validació dels escriptors externs. No s'han modificat flags, permisos de BD, credencials o dades. Abans del GO cal comprovar els endpoints i credencials reals, journal/migracions i el circuit complet amb dades de prova autoritzades. No es declara paritat funcional total ni error 503 resolt al servidor.
