# Consulta alumne · revisió dels cinc HTML (26/12/2026)

Base revisada: `cb7b7f2c86cd24c9323c148fe03a83a513c9bfa7`. Referències aportades: Consulta-alumne-DEV-v3, Info-alumne-dev-v3, Canvi-de-curs-v9, Baixa-de-curs-v4, Consulta-alumne-Pagador-v2. Les maquetes contenen dades i efectes de simulació que **no** es traslladen al runtime.

| Àmbit | Increment en aquesta PR | Límit |
|---|---|---|
| Fitxa alumne V12 | Última matrícula: camps exactes de tipus de document, país emissor i domicili; ordre de la graella; observacions natives i accions acotades | Columna absent = No consta, consulta fallida = No disponible. Sense inferir nacionalitat ni modificar documents. |
| Info alumne V3 | Modals amplis i responsius, camps agrupats, botons coherents i navegació real de Gestió de diners | Els accessos Moodle i el registre de cobraments conserven els gates i propietaris existents. |
| Gestió de diners | Capçalera i accessos als expedients/històric, altres matrícules en graella | No equival a titularitat verificada; traspassos únicament mitjançant propietari i confirmació existent. |
| Canvi de curs V9 | Si falla l'històric o el catàleg en la lectura inicial, o la relació regal no es pot preparar, es conserva l'origen verificat amb avís i es bloqueja el formulari. | Cap fallback a les consultes de destí/preview/execució. Si la matrícula base falla continua retornant error. |
| Baixa V4 | Estil comú per seccions, amplada, detalls i formulari existent | Confirmació, SIF, PAY i Moodle subjectes al coordinador i gates originals. |
| Pagador V2 | Resum de la matrícula (imports de context verificat), secció entitat i impacte | Mateixa ACL, mateixos gates, cap correu ni enllaç emès automàticament. |
| Observacions | Lectura preparada per DNI binari, visibilitat, límit explícit; inserció/ocultació acotada al DNI binari i una fila | La disponibilitat de la taula i permisos al hosting s'ha de verificar. |

Proves: Node (14 suites Consulta alumne, incloent contractes de concurrència i regressió V12) PASS; PHP WASM parse de fitxers PHP modificats i contracte natiu de notes (escapat, IDs, buit/limit, camps opcionals) PASS. La suite estàtica de seguretat general conté expectatives de versions anteriors i no passa; no es declara PASS. No s'ha executat navegador, E2E, MySQL ni HTTP DEV autenticat. No s'ha activat cap flag ni s'ha desplegat. No es pot concloure que l'error 503 del hosting estigui resolt fins a revisar la referència de cada error i l'acceptació real. Queden com a condicions de validació la connexió i esquemes WEB, Moodle, PAY, SIF, journal acadèmic, autoritzacions de factures i certificats i propietaris de les operacions. No canviar els gates per ocultar els avisos.
