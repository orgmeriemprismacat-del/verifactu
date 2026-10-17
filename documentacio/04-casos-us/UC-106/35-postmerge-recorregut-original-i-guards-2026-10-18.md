# UC-106/35 · Auditoria de recorregut real, comparació d'origen i protecció de PHP privat postmerge

**Data:** 18/10/2026. **Tall de partida fixat:** main@569ab4a566a066a446ffef265636c451f74da4ee. **Referència inicial:** main@3c5a869d487c6e66fc980ccf50a9700239af5a7f (main va avançar per UC-069 durant aquesta revisió). **Instruccions:** AGENTS.md@8ece6077a291e927a528219a3fc70a4564fadaef. **Sense merge, desplegament, FTP, DDL, dades reals o flags.**

## 1. Contracte funcional i integració real

- **DEC-UC106-IDENTITAT-AUTOMATICA-2026-10-17-02 (ACORDADA):** un Moodle autenticat consulta automàticament les matrícules on el seu username numèric canònic equival literalment al valor original WEB.inscripcions.USUARI. La ID interna de Moodle no és aquest identificador acadèmic. **Secretaria no verifica ni crea cap vincle compte–matrícula.**
- **SUPERADA PER l'acord** la proposta PROP-UC106-IDENTITAT-2026-10-17-01 de registre manual VERIFIED i el DDL uc106_campus_enrollment_binding (fitxer històric inert: **NO APLICAR**).
- **PR #1133 MERGED** al commit 977504c188ea3f3a19ee8bb8a6fb0249da85d195: reconcilia el lector UC106 i UC107 amb la regla original, proves, decisió i manifest. La PR d'aquest dossier conté només els dos guards nous de la frontera del portal + proves + documentació. **Aquests guards nous no són encara a main.**
- Les matrícules pendents no caduquen automàticament pel sol fet de no haver-se pagat; es reaprofiten el mateix ID i IDPAG. No hi ha alta de segona matrícula ni segona factura pel fet d'obtenir un enllaç.

## 2. Recorregut comprovat sobre fitxers canònics

| Tram | Entrada i control | Lectura/escriptura i sortida | Error i recuperació |
| --- | --- | --- | --- |
| Inscripció original WEB | web/ajax/enviarInscripcio.php, POST i controls d'origen/preu/intent UC107 | Escriu matrícula WEB.inscripcions, USUARI acadèmic i reserva el seu IDPAG únic; empra plantilles/correu de confirmació i mecanisme de retry/replay del writer | Error de validació o deduplicació 409; incidència de SMTP/connexió requereix conciliació, no inventar un nou pagament |
| Portal «Els meus cursos» | intranet-alumne/meus-cursos.php → inc/Uc106StudentShellAuth.php (DEV/TEST/PRE) → inc/CampusPaymentSession.php | Llegeix la sessió Moodle en viu amb origen/host esperat; navega a pagaments-cursos.php. El shell PROD encara conserva una via legacy separada | Principal no autenticat 401/login; mètode incorrecte 405; config/fitxer no disponible 503 i missatge de Secretaria; no hi ha fallback de contrasenyes o tokens legacy |
| Llistat i pagament de matrícula existent | pagaments-cursos.php i ajax/cursos/obtenirUrlPagament.php, GET same-origin + root WEB privat | web/inc/Uc106VerifiedCampusAccess.php → ExistingCoursePaymentAccess::courses/link amb username autenticat i SELECT preparat de WEB.inscripcions, revalidació literal del titular, estat, import, saldo i unicitat IDPAG | Compte aliè, IDPAG duplicat, dades no canòniques i estat no pagable: 409/denegació; el llistat ofereix Secretaria, no una nova vinculació |
| Token/checkout PAY | web/CourseCheckoutToken.php (HMAC temporal, matrícula + IDPAG original) → web/ajax/mostrar_pagina_pagament_automatic.php → PagamentCursAutomatic | El consumidor PAY torna a llegir matrícula i IDPAG abans de seleccionar el producte; la sessió del campus no cobra ni acredita liquidació | Expiració o canvi de matrícula obliga a obtenir un enllaç nou; errors bancaris/financers es gestionen al circuit PAY/SIF, no des del portal |
| Via Secretaria | intranet/alumnes-mostrar-alumne.php + js/uc106-course-payment-navigation.js → intranet/enllac-pagament-curs.php | Permís existent amb LegacyInvoiceReadContext; matrícula ID existent → ExistingCoursePaymentAccess::secretaryLink → mateix token HMAC temporal | 401/403/405/409/503 neutres; Secretaria pot recuperar un enllaç, **no acreditar cap vincle Moodle–WEB** |
| Via correu | web/ajax/enviarInscripcio.php i helpers Mail/Template/SMTP | Enllaç de confirmació/pagament del writer de la inscripció original, que apunta al canal PAY corresponent; no es crea una inscripció alternativa per entrar des del missatge | Enllaç caducat: nova emissió pel circuit autoritzat de matrícula existent; lliurament SMTP no verificat en entorn |
| Confirmació V2 UC107 opcional | intranet-alumne/ajax/cursos/obtenirUrlConfirmacio.php: POST, Moodle, sesskey, propietari acadèmic; broker privat signat | UC107 WEB revalida matrícula original i USUARI sota FOR UPDATE en transacció InnoDB; emet V2 i persisteix registre uc107_confirmation_reissue_audit, sense nova venda | 403 per CSRF, 409 per matrícula i 503 per dependència indisponible; l'operació queda sotmesa a flag UC107 OFF fins a autorització |
| Estat bancari i fiscal | web/ajax/consultar_estat_pagament_curs.php → PayCourseStatusClient → lector Redsys CURS SIF | La resposta real diferencia pending/processing/review/confirmed segons intent, notificació signada, cua i evidència terminal; és independent de mostrar «sense import pendent» al WEB | Estat REVIEW/ERROR/timeout es concilia segons UC003, UC014 i SIF; un saldo WEB no prova el cobrament o la factura |

**Recursos addicionals:** intranet-alumne/js/course-payment.js i course-confirmation.js; WEB.inc/PrismaPayUrls.php, WebDatabaseConfig.php i CourseCheckoutToken.php; SIF/src/Service/RedsysCoursePaymentStatusService.php. No es detecta cap nova notificació push pròpia d'UC106: el correu de matrícula pertany al writer original.

## 3. Contrast amb original i codi-drive

| Element i font immutable | Fitxer canònic / blob contrastat | Classificació | Per què no copiar l'origen |
| --- | --- | --- | --- |
| original/intranet-alumne/inc/comprovarSessio.php i codi-drive/intranet-alumne-actual/inc/comprovarSessio.php, ambdós 26a4ea1a1cbb6594376dca0ca4110261cdd03bb8 | intranet-alumne/inc/CampusPaymentSession.php@a4dff590fe987a8f97e670ffbdd616923962ebc9 | **Substituït a la via moderna**; compatibilitat antiga de PROD pendent de validar | Legacy unserialize(), sessions serialitzades, includes BD, informació sensible i permís històric; no restaurar com a nou bootstrap |
| original/intranet-alumne/IntranetAlumne.php@cd54ba1ef2b36a1b320e71c11ca82ba1ad9c2ac4 | web/inc/ExistingCoursePaymentAccess.php@6fbe049fec621fd87de5ddac582b6bf79a75b65c | **Adaptat i consolidat a main** | El WHERE USUARI original és correcte, però el bind de double no; ara es comparen strings i el valor real retornat literalment |
| original/intranet-alumne/meus-cursos.php i codi-drive/intranet-alumne-actual/meus-cursos.php@f409d45f582c9b51a36d82caff2bc9448054084a | intranet-alumne/meus-cursos.php@a73fd9cd5b984e1cda7180056051615a300c7f65 | **Adaptat i consolidat a main** | Shell no productiu amb autenticació viva i navegació pròpia; PROD preserva codi antic que requereix dependències del hosting no acreditades en el checkout canònic |
| codi-drive/intranet-alumne-actual/ajax/cursos/obtenirUrlPagament.php@7978b6f12bfe112e2d2c9a30cce97f368e5ae609 | intranet-alumne/ajax/cursos/obtenirUrlPagament.php@64fff87730369ba18878f3643460ef75848f8a20 | **Substituït i consolidat a main** | El legacy acceptava tipus de producte del navegador i sessions unserialized; ara selector amb owner i token HMAC del servidor |
| codi-drive/intranet-alumne-actual/js/general.js@a71b2d03de391547d92e889b5b83d07230835ec9 i js/meus-cursos.js@3e836b1d944dac34d5dc949d11177c941973c704 | intranet-alumne/js/course-payment.js@fa4e5a7cc6b34fc72db99083c891e6910af52924 | **Substituïts per la navegació moderna**; compatibilitat antiga PROD **pendent de determinar** | JS legacy amb dominis PROD fixos i AJAX antics; no promoure'ls en bloc ni connectar entorns DEV amb PROD |
| original/web/ajax/enviarInscripcio.php@2c730d9193ff36b698d341e329a8f77273e3f089 i codi-drive/web-actual/ajax/enviarInscripcio.php@8bbb14c764ca4e576ef5da61812e7a3775a5c970 | web/ajax/enviarInscripcio.php@1268f890a1018eb9e694fc6420eb4a186c57c9d9 | **Adaptat i consolidat a main**, amb dependències UC107/WEB | El writer nou afegeix prevalidació, mutex i protecció de replay; no restaurar tokens CBC ni escriptures històriques |
| Implementació UC106 de #1133 | web/inc/Uc106VerifiedCampusAccess.php@c85f7889474f5794f1c57cba3b6a7ee28d47cec5 | **Ja consolidat a main** | Nom de classe “Verified” mantingut per compatibilitat, **sense** consulta de cap taula VERIFIED |
| Guard shell nou d'aquest lot | intranet-alumne/inc/Uc106StudentShellAuth.php@9e8cf00d8b4a608aed8431c81911007eb1669a9e | **Adaptat en branca; no integrat a main** | Comprova realpath del fitxer PHP compartit: no executar symlink que apunta al Moodle públic |
| Guard dependent UC107 nou d'aquest lot | intranet-alumne/ajax/cursos/obtenirUrlConfirmacio.php@f15613a468e8a559c52851c486497ea0ee9f4a72 | **Adaptat en branca; no integrat a main** | POST/origen abans de bootstrap i comprovació de cadascun dels set PHP privats, incloent symlink i directori públic |

## 4. Límits i propietaris de correccions alienes

- **PR #976 / #996:** protegeixen el cobraments de descomptes documentals 5–8, VALID_DESC i altres dependències comercials. Existeix risc conegut que ExistingCoursePaymentAccess::assertPayable no incorpori per si sol tot el gate documental. **No s'ha modificat aquest fitxer**: defecte/fitxer/prova pertanyen als fronts de propietat. Prova necessària després d'integrar-los: denegació del handoff i del consumidor PAY per tipus 5–8 pendents i concurrència.
- **PR #1130:** és propietària de la promoció selectiva de Consulta alumne i dels fitxers del modal d'Intranet; no s'han recreat aquests JS ni la cerca d'alumnes.
- **UC107:** el V2 no és el cobrament; requereix migració pròpia d'auditoria i secrets separats WEB/portal/Secretaria, encara **NO executats ni activats**. La correcció d'aquest lot abasta només l'endpoint Moodle consumidor de UC106, no l'emissor V2 ni la criptografia.
- **UC003/014/SIF:** signatura bancària, worker, settlement, custòdia i factura no es resolen per la presència d'un botó o d'un token d'accés.

## 5. Proves realment executades en aquest lot

**Evidència:** [2026-10-18-postmerge-shell-v2-private-boundary-native.json](../../05-proves-i-evidencies/UC-106/2026-10-18-postmerge-shell-v2-private-boundary-native.json).

| Prova en PHP 8.4.24 / Python 3 | Estat | Límit |
| --- | --- | --- |
| git hash-object dels quatre blobs reals de codi/tests reproduïts localment | PASS, iguals als blobs publicats en branca | Integritat de la mostra, no del hosting |
| php -n -l sobre shell, test shell i endpoint V2 | PASS 3/3 | Sintaxi, no activació del servidor |
| php -n intranet-alumne/tests/uc106_shell_auth_status_no_db.php | **29 PASS / 0 FAIL** | Moodle fictici i FS temporal; symlink públic no executat |
| python intranet-alumne/tests/uc107_private_php_boundary_test.py | **43 PASS / 0 FAIL** | Subprocessos PHP reals, sessió/BD/broker ficticis |
| Mateix runner shell amb el blob anterior 2011221a34cd53643c4a2478e5c535342dcf2477 | **EXPECTED FAIL**: “A public PHP symlink cannot authorize the Moodle shell” | Reproducció del defecte antic, no FAIL del codi corregit |
| Mateix runner UC107 amb el blob anterior ced11ad119bd9d49a7855343ee680118554c7938 | **EXPECTED FAIL**: “GET denied before Moodle bootstrap” | Reproducció de l'include anticipat al codi antic, no FAIL de la branca |
| Suite completa de checkout del HEAD publicat | **NO EXECUTAT** | No hi ha checkout complet local per reexecutar tota la matriu |
| GitHub Actions PR #1141: PAY domain, UC019, staged routes, developed channels i UC111 | **FAIL en cinc workflows**, però **0 passos d'execució a cada job** | Fallada de workflow/runner observable sense proves executades; no s'ha acreditat cap test FAIL de codi. Runs 39077959696, 39077959579, 39077959642, 39077959625, 39077959700; investigar runner/infraestructura, no inventar PASS |
| Moodle host real, WEB MySQL 8, Redsys, SMTP, SIF, AEAT, navegador/E2E | **NO EXECUTAT — AJORNAT** | Necessita entorns, credencials/permís i validació global acordada |

## 6. Proves d'entorn i configuració diferides explícitament

1. Inventari read-only de PHP privat per subdomini, realpath de cada fitxer i symlinks, PRISMA_COURSE_ACCESS_CODE_ROOT fora de DocumentRoot, PRISMA_CAMPUS_CONFIG_FILE Moodle, PRISMA_CAMPUS_EXPECTED_ORIGIN, SIF_ENV coherents. No publicar secrets.
2. Contrast WEB inscripcions.USUARI amb usernames Moodle reals **sense exposar dades personals**; agregats de col·lisions numèriques, comptes no canònics, IDPAG no únics, estats legacy i charset/collation. Executar sols diagnòstics read-only autoritzats. La detecció de dades incoherents no habilita un procés manual de vinculació de Secretaria.
3. Ruta d'alumne amb matrícula pendent antiga, parcial i pagada; mateix ID/IDPAG en repetits enllaços, 409 de matrícula aliena i HMAC caducat; cap segona alta, cobrament o factura.
4. Via de Secretaria amb permís d'Intranet real, sessions i sessió caducada; correu SMTP de confirmació i ruta PAY de la mateixa release; UC107 per defecte OFF.
5. SIF Redsys: pending, processing, review, confirmed terminal real, idempotència de callbacks i reconciliació. No afirmar pagament/factura a partir del saldo de la vista.
6. PROD shell legacy: confirmar dependències host/JS originalment presents sense copiar fitxers històrics insegurs ni ometre funcionalidades alienes a UC106; ajornar qualsevol cutover fins al seu front de desplegament.

**Conclusió:** contracte i core UC106/UC107 ja a main; dos enduriments perifèrics + regressions + aquesta conciliació resten en PR. **UC-106: IMPLEMENTACIÓ PARCIAL, NO-GO operatiu**; no declarar acabada fins a proves d'entorn i dependències. No s'ha integrat ni aplicat res fora de GitHub.
