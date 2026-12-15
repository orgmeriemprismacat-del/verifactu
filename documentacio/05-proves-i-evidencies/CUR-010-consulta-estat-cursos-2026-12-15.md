# CUR-010 — Consulta Estat dels cursos (2026-12-15)

Candidat independent de lectura DEV. Fonts contrastades al commit 3860acf49451fcc1dcce4e624056d8f04dd1e237: original/intranet/Intranet.php (mostrarCursos_PreviIniciCursos línia 19020), codi-drive/intranet-actual/Intranet.php (19580), intranet/app/Intranet.php (19628). Els tres renderitzadors coincideixen llevat del connector. El main ha afegit una guarda REGAL a cnsNumInsc: NO es desfà. cnsCursos, cnsNumPag, buscarNumEdicio i buscarNumInscEntitats mantenen els predicats originals; ara es consulten en una única sentència preparada. No es canvien les consultes compartides ni els selectors globals d'altres apartats.

## Semàntica i límits
- Inscrits: estats INSC CURS 0/1 i guarda REGAL de main. Un registre per matrícula, no per rebut.
- Pagats: estats 0/1, PAGAMENT > 0 i A_PAGAR > 0. Inclou pagament parcial; no equival a pagament complet. PACK/GRUP compten per matrícula amb projecció individual, mai multiplicar total d'un rebut compartit. USOC no es reclassifica; depèn de l'assignació projectada. Gratuïts A_PAGAR=0 no entren a PAGATS. Factura sense cobrament no és pagament. X/C i altres estats fora de 0/1 no compten.
- Regals: OBSERVACIONS LIKE '%CURS REGAL%' OR TIPUS_INSC='R' amb estats 0/1, independent de la guarda d'INSCRITS. Entitats: ENTITAT no nul ni buit amb 0/1. Les columnes poden solapar-se; no sumar-les per inferir total ni deduir deute.
- SIF únic registre monetari segons #2177; PAGAMENT és projecció WEB postcommit. No lectura live SIF, no conciliació ni certificació de diners. Si la projecció és antiga o ambigua no es pot garantir la xifra financera; no decidir retorns ni canvis amb el recompte. No mutar res ni reparar projecció des d'aquí.
- Ordenació per etiqueta d'estat real, asc/desc i desempat codi; valor desconegut explícit. Sense redefinir prioritats d'estat. Es conserva llindar vermell efectiu (<5); corregit plural de regals i classe infoCurs. No botó de desar/activar; equip de pàgina/transicions integra els controls separadament.
- Selectors: unió independent curs/jornades tal com original, anys desc, mesos asc, sense duplicats; períodes vàlids 01–12. Pròxima edició activa no prova, o null. No modificar mostrarMain en aquesta PR; la presentació compartida correspon a #2189.

## Decisions de coordinació — 15/12/2026

- REGALS: confirmat per Meriem. Una matrícula REGAL vàlida en estat 0/1 compta una vegada dins INSCRITS (amb la guarda de main: codi únic, USAT i FACT_REL concordants, A_PAGAR=0) i també en el recompte addicional REGALS. Es conserva la presentació original (+ N REGAL/S) al costat de PAGATS: no sumar INSCRITS + REGALS. No es redefineix el predicat històric de REGALS, que pot incloure regals amb incidències exclosos d'INSCRITS; contrastar aquests casos en QA, sense reparar ni reclassificar automàticament.
- USOC i altres entitats: mantenir ALTRES/ENTITATS i el predicat original; cap columna, indicador ni tractament de recompte específic nou per USOC, fins que existeixi una necessitat operativa aprovada. Un afiliat USOC no implica necessàriament finançament per entitat.
- PAGATS: mantenir una sola columna i el criteri original (inclou parcials); gratuïts sense pagament no compten com a pagats. No introduir recompte separat de gratuïts sense decisió posterior.
- Conciliació: ajornar l'avís per curs fins que el mecanisme compartit ofereixi incidències acreditades i atribuïbles a l'edició. No afegir consultes SIF live, detecció heurística, noves taules, motor de conciliació ni reparacions. Es manté només la nota informativa general del lector i la font no autoritativa del JSON; no afirmar que l'absència d'avís acredita conciliació.
- Arquitectura: conservar Intranet.php/mostrarMain.php compartits segons DEC-INTRA-ARQUITECTURA-COMUNA-2026-12-15-01 (#2196); #2189 és responsable de la presentació i consumeix aquest lector. La branca d'integració existent és candidata de QA; incorporar-hi les noves evidències abans del GO. Sense merge ni deploy.

### Acceptació funcional addicional (pendent de QA BD)

| Escenari | INSCRITS | PAGATS | REGALS | ENTITATS |
| --- | ---: | ---: | ---: | ---: |
| Matrícula ordinària 0/1 sense cobrament, sense entitat | 1 | 0 | 0 | 0 |
| REGAL vàlid 0/1, A_PAGAR=0, sense entitat, marcat com a regal | 1 | 0 | 1 | 0 |
| REGAL marcat 0/1 amb vincle ambigu o invàlid, sense entitat, A_PAGAR=0 | 0 | 0 | 1 | 0 |
| REGAL vàlid però baixa X/C | 0 | 0 | 0 | 0 |
| Matrícula ordinària 0/1 amb fracció positiva, A_PAGAR>0 | 1 | 1 | 0 | 0 |
| Matrícula USOC finançada 0/1, ENTITAT informat, pagament projectat positiu i A_PAGAR>0 | 1 | 1 | 0 | 1 |
| Afiliat USOC ordinari 0/1 amb pagament positiu, A_PAGAR>0, sense entitat | 1 | 1 | 0 | 0 |

Valors incrementals per una matrícula de prova; no són resultats executats ni una conciliació real. La prova no-db cobreix el contracte del renderitzador i els predicats estàtics; la validesa del recompte requereix MySQL8 i projeccions acreditades.

## Contracte HTTP
GET /ajax/cursos/buscarCursos.php?any=2026&mes=12&orderBy=estat&asc=1 (HTML original fragment sense accions); format=json per obtenir rows i metadades de projecció; action=options retorna anys, mesos, proxima_edicio JSON. ACL READ ruta exacta /cursos/previ-inici-cursos/estat-cursos/, sessió revalidada, DEV-only, frontera DocumentRoot pública. 401/403/405/422/503; cap cache ni detalls BD. ACL real pendent de QA. La ruta de pàgina, CSS/JS i els mutadors no són abast d'aquesta PR.

## Proves
php intranet/tests/test-course-status-no-db.php (pendent execució).
QA BD MySQL8/PHP8.5: edició buida i tots quatre estats/estat desconegut; dos ordres i desempat; inscripcions 0/1/X/C; CURS impagat, una fracció i diverses fraccions, PACK amb dues matrícules i GRUP amb pagador tercer; REGAL vàlid, ambigu i gratuït; USOC 10€ + entitat, afiliat ordinari; entitat buida/null/amb valor; factura prèvia sense pagament, devolució projectada i reserva sense devolució; comprovar contra projecció SIF acreditada sense generar moviments. Comparar resultats de les cinc consultes de main amb el SELECT candidat, casos de divergència històrica a coordinació. HTTP: sense sessió, rol sense READ, GET autoritzat, POST denegat, input array, període buit, BD unavailable. Sense Actions, FTP, merge ni deploy. NO-GO fins QA i integració pàgina.
