# Consulta informació — validació de desament i preparació PRE/PROD (01/01/2027)

## Correccions

- Els tres escriptors administratius (general, matrícula i Pagament) comproven les dades **realment vinculades** al SET del CAS contra tipus, nul·labilitat, codificació i límits de bytes/caràcters de la columna a la mateixa sessió WEB. Inclou el text complet annexat a certificació i l'adreça postal normalitzada. Es rebutja amb 422 una dada no representable abans de crear UNKNOWN; un esquema inesperat queda en 503, no es força una conversió o es perd informació. No es modifica el circuit de correcció del resultat acadèmic acreditat.
- Els marcadors PACK, RID, RH1, CURS REGAL, REGAL SIF PENDENT i REVISAT DUPLICAT queden en lectura a observacions/comentaris i notes de pagament, també si van delimitats per puntuació. No es permet substituir-los ni introduir-los. Els camps no afectats continuen editables.
- D'acord amb DEC-INTRA-STUDENT-ADMIN-PRE-PROD-2027-01-01-01 s'estén el circuit administratiu intern als perfils PRE/PROD, sense obrir els endpoints ni la ruta. Cadascun té un gate específic OFF per defecte i requereix el perfil d'identitat preparat, tanca de projecció i qualificació de l'etapa, AEAT/QR=0. No hi ha cap canvi de font d'autoritat, IDPAG, imports, titularitat, devolucions, pagaments o flux de notes de certificació. Els tokens nous de PRE/PROD inclouen l'entorn; els de DEV no canvien.
- Preflight DEV amplia l'EXPLAIN natiu amb la validació del tipus i mida a la sessió real de l'escriptor i cobreix també l'àmbit general. Preflight PRE/PROD comprova els pins abans de connectar, prepara SELECTs sense llegir files d'alumnes i consulta metadades de l'esquema. Si el gate administratiu de l'etapa ja és qualificat, només prepara INSERT/UPDATE del journal i EXPLAINs del CAS, sense executar DML. No retorna GO mentre segueixen pendents HTTP/PAY i la persistència real.

## Proves i evidència

- PHP 8.5 WASM, tres suites CLI sense BD: planificació/SQL limitat, charset i mida, marcador i UIs de lectura/edició, claus d'auditoria, proves positives i negatives dels dos gates amb pins reals i configuració fictícia (dominis .invalid; cap connexió). Proves de matrícula, camps i Pagament parcial. No simulen la persistència MySQL.
- Node/Chromium: 68/68 proves (0 fallides, 0 omeses); regressions de Consulta alumne i modal; manteniment de l'esborrany en 422, disseny i interacció de les pestanyes i relectura, fluxos ficticis, sense dades reals.
- CLI preflight executat en PHP WASM amb identitat no habilitada: PRE/PROD retornen NO_GO (2) sense connexió; un entorn diferent de DEV/PRE/PROD també es denega. No es prova l'accés real als perfils ni la persistència.

## Pas següent i NO-GO

La futura transferència d’aquesta correcció ha d’incloure el nou fitxer privat d’aplicació `intranet/app/IntranetStudentAdminEnvironment.php` juntament amb els editors, journal i CLI modificats. Els dos gates nous són variables del procés privat; no afegir-los al fitxer INI pinat en aquesta versió.

Les incidències #2006, #2023, #2024, #2029 no es tanquen només per aquesta correcció; #2022, #2030 i #2031 mantenen les seves validacions pendents. Homologar login/sessió/ACL i la frontera PAY (mètodes, documents i famílies), inclosa correspondència efectiva del WEB i INTRA de cada etapa; QA de l'escriptura i conciliació de casos reals a DEV/PRE. Certificar també el canal acadèmic específic i la correcció d'identitat. No cal activar cap flag ara. El gate tècnic nou s'ha de mantenir deshabilitat fins a la qualificació explícita; no s'han activat flags ni aplicat migracions ni desplegat.
