> **Continuació de codi del 16/10/2026:** [adaptadors de navegació, context autenticat, edició/saldo i deltes mínims dels layouts](08-navegacio-i-edicio-cursos-2026-10-16.md). Adaptadors implementats i provats; deltes HTML només aplicats a còpies temporals, encara pendents d'integrar al canal. El guard AP de #996 continua pendent. Cap canvi d'entorn ni tancament global de la UC.

> **Revalidació concurrent posterior:** #1004 ha avançat a `8bf15928394acfdef8e2aa20526dcec0435b40a8`, conservant byte a byte el selector UC106 de `bdcac772516511504e5c25a7f61389cf8b4d2011`. Incorpora oferta ordinària/AP després d'USOC denegat i quatre models usoc2. Repetits sobre el token/runner nous: **18 PASS** UC106 i **15 PASS** UC019. La xifra anterior de 7 és el tall històric del token predecessor.
>
> **Pendent de codi confirmat al front propietari #996**, head `6d3940b0d21d2483691e1afb1ff51d27ab3b29cd`: `web/inc/JasomNovicePaymentGate.php`, blob `59f3a95b45761f72fc8d4b6663b007c3b1a1cce8`, rebutja una crida real a authorizeEnrollment amb TIPUS_DESC=1/VALID_DESC=2, preu 75.00 i pagament sol·licitat 75.00, amb PAYMENT_NOT_AVAILABLE. És una prova de política pura, **no** checkout complet amb oferta congelada o SIF. La inspecció de `sif/src/Service/RedsysCoursePaymentIntentService.php`, blob `2bec38975bd07f75992564d7cca445fadaabbc39`, confirma també el guard AP que exigeix 1; el servei complet no s'ha executat. Cal validar l'oferta reclassificada immutable sense obrir altres descomptes denegats. No es crea implementació competidora d'aquests dos guards. **UC-106 continua parcial també per aquesta dependència de cobrament.**

# UC-106 · Accés implementat per portal i secretaria

**Baseline:** main `ac7ca979e6e9019bf425f60054038c9f60a8b6d4`; #998 anterior `c1b1d7cb2caec8ebe4b254c5df7b079943ca3afc`. Regles: AGENTS, protocol/registre, DEC-UC106-2026-10-16-01, DEC-UC107 i RAT-UC106-TRES-VIES-2026-10-16-01. Cap canvi fiscal o comercial ni nova caducitat acadèmica.

**SUPERADA PER aquest increment**, només en les candidates, la manca de productor segur de CURS al portal i d'una entrada separada de secretaria per obtenir l'enllaç. El dossier 05 es conserva com a tall de procedència. La ratificació ja està indexada al **mateix front propietari #983**, commit `912c3d17e8e7e8981b3f9cb3c19201d5ed322b1f`, encara no integrada a main; queda superat el seu pendent d'indexació.

## Tres vies, responsabilitats i límits

| Entrada | Implementació | Errors i recuperació |
| --- | --- | --- |
| Còpia d'inscripció amb enllaç | Writer canònic existent; #990 aporta journal/receipt/replay. Es conserva el correu sense promesa de plaça de #988. | Intent incert no autoritza tornar a fer alta o SMTP; revisió privada segons #990. SMTP real no comprovat en aquest increment. |
| Secretaria facilita l'enllaç | Nova `intranet/enllac-pagament-curs.php`: GET idInsc → `LegacyInvoiceReadContext::open('/alumnes/mostrar-alumne/')` → SELECT actual per ID → token del mateix ID/IDPAG. No toca els mutadors 410. | 401/403 si sessió/permís no acreditats; 409 si absent/inactiva/satisfeta/ambigua; 503 si dependència/configuració falla. Regeneració sense SMTP, nova matrícula o moviments. |
| Alumne consulta els seus cursos | `intranet-alumne/pagaments-cursos.php` i JS → GET `ajax/cursos/obtenirUrlPagament.php` → sessió Moodle vigent, no guest/suspès/eliminat → SELECT amb USUARI del servidor → token CURS original. | Usuari aliè, ID malformat o compartit i estats no admesos no generen URL. Client mostra error genèric; cap reintent d'alta ni càrrec. La URL es torna a obtenir autenticadament si caduca. |

`web/inc/ExistingCoursePaymentAccess.php` és la ubicació única de lectura/identitat/deute i emissió per aquests dos productors. Connexió amb WebDatabaseConfig (esquema segons entorn), mysqli amb paràmetres string i sentències SELECT. No es llegeix ni s'emet un token AES-CBC legacy nou. La consulta de secretaria no exigeix tenir compte del campus: pot atendre matrícules amb USUARI=0 després d'autoritzar el personal. El portal sempre exigeix propietari exacte.

## Consumidor i fronteres

Token existent `CourseCheckoutToken`: signatura HMAC, IDPAG+ID d'inscripció i TTL preexistent de 30 minuts. Enllaç amb fragment `/pagament/#v1.…` → JS privat PAY elimina fragment de l'adreça i el tramet per POST del mateix origen → intercanvi a cookie HttpOnly limitada al selector → selector verifica token i rellegeix matrícula/tipologia/validació actuals.

El selector era compartit amb #1004: s'ha adaptat **dins de #1004**, commit `bdcac772516511504e5c25a7f61389cf8b4d2011`; no existeix un segon delta competidor a #998. Preserva usoc2 i decoder legacy, comprovació d'unicitat IDPAG global i renderers. Es rebutja ID canviat, venciment, T/G/P i validació USOC sobrevinguda denegada. El checkout conserva preu, saldo, intenció i controls SIF; el token no els autoritza.

L'accés no crea intenció/DS_ORDER, matrícula, cobrament, factura o mail; no expira matrícula ni reserva plaça. Els cursos acabats continuen visibles si tenen matrícula activa. PACK/GRUP poden tenir IDPAG compartit: no s'han obert ni canviat aquí, dependències UC-015/016/#954. TALLER conserva la seva via diferenciada.

## Procedència i classificació

| Fitxers | Classificació |
| --- | --- |
| Endpoint portal i JS de pagament | **ADAPTATS** de les responsabilitats de l'endpoint i handler originals; endpoint original/drive blob `7978b6f12bfe112e2d2c9a30cce97f368e5ae609`, JS `3e836b1d944dac34d5dc949d11177c941973c704`. Resposta JSON, titularitat, origen PAY i errors actualitzats; no còpia en bloc. |
| ExistingCoursePaymentAccess + CampusPaymentSession + pantalla de pagaments | **ADAPTATS / NOUS**: consultes de propietat originals revalidades; cap monòlit, inicialitzador que imprimeix hashes o credencials copiat. |
| Entrada secretaria | **ADAPTADA / NOVA** a partir del modal original, blob Intranet `80ad7ade3df319607e3ce2bcf5a12d9326b4db13`, amb sessió i autorització canòniques. Els mutadors fiscals originals continuen substituïts pels tombstones vigents. |
| CourseCheckoutToken, PrismaPayUrls, WebDatabaseConfig, privacitat PAY i autorització intranet | **JA CONSOLIDATS**, reutilitzats. No se'n modifica el codi. |
| Selector PAY | **ADAPTAT al front propietari #1004**. |
| IntranetAlumne complet, meus-cursos.php original, menú i altres apartats | **PENDENTS DE PROMOCIÓ/INTEGRACIÓ** al canal corresponent. No confondre aquest increment amb el portal complet desplegable. |

Diferències original/drive de classe completa no s'han qualificat de defecte; el mètode antic d'URL era idèntic i no acreditava titularitat, com documenta el dossier 05. `original/` i `codi-drive/` intactes.

## Proves executades i límits

PHP 8.3.6, Node v24 i Python 3.12. Fonts canòniques reutilitzades verificades contra els blobs exactes. Classes/entrades reals, adaptadors de campus/mysqli/renderers/DOM quan s'indica:

- Nucli/titularitat/identitat/secretaria: **67 PASS**, `php -n intranet-alumne/tests/course_payment_portal_test.php`.
- AJAX i pantalla reals amb campus/DB sintètics: **16 PASS**, `php intranet-alumne/tests/course_payment_runtime_test.php`.
- Entrada secretaria real amb frontera de permís i DB dobles: **6 PASS**, `php intranet-alumne/tests/course_payment_secretary_runtime_test.php`. **No prova autenticació efectiva del personal**.
- SQL de producció sobre SQLite: **26 PASS**, `python3 intranet-alumne/tests/course_payment_sql_test.py`. **No prova dialecte, dades ni tipus MySQL**.
- JS nou i privacitat PAY real amb DOM VM: **44 PASS**, `node intranet-alumne/tests/course_payment_browser_test.cjs`. Comprova idPag transmès, no username/import, host, error, doble clic, fragment i POST de privacitat. **No navegador ni transport HTTP**.
- Selector PAY real coordinat a #1004: **18 PASS**; regressió USOC anterior: **7 PASS**. Inclou repetició de casos entre runners; no són 25 escenaris independents.

Sintaxi: **11 PHP PASS**, Node --check i compilació Python PASS. Evidència: [manifest i resultats](../../05-proves-i-evidencies/UC-106/2026-10-16-portal-secretaria-no-db.json).

**NO EXECUTAT:** autenticació i rols vigents contra campus/INTRANET reals, MySQL, HTTP, navegador, SMTP, Redsys, E2E i hosting. Ajornats fins al final del desenvolupament; no s'han executat els runners UC-107 expressament diferits, migracions, flags ni cap procés d'entorn. No es declara CI verd.

## Configuració, integració i desenvolupament restant

[README del mòdul](../../../intranet-alumne/README.md): bootstrap Moodle extern, origen HTTPS, codi compartit **privat** referenciat per PRISMA_COURSE_ACCESS_CODE_ROOT, lectura WEB de l'entorn i secret de CourseCheckoutToken ja existent. Cap valor operatiu configurat. Verificar identitat USUARI real i grants SELECT; no inferir DNI/correu davant dades no concordants.

La nova pantalla és `pagaments-cursos.php`, executable amb les dependències; no s'ha substituït el portal complet ni editat el seu menú no promocionat. El JS es pot integrar als botons originals amb data-pay-origin del servidor; aquesta instal·lació i el recorregut de navegació del campus existent **continuen pendents**. La pantalla secretaria usa el bootstrap de consulta actual, que també exigeix les seves dependències del canal; si falten, 503.

Per tant, **productors i consumidor CURS IMPLEMENTATS EN BRANQUES i PROVATS localment dins dels límits**. **UC-106 global encara PARCIAL**: #990, #1004, #983 i #998 s'han de reconciliar/integrar sense revertir fronts; validar navegació del portal, autenticació i dades, altres models i acceptació final. No es declara completada per aquest document ni per aquestes proves. Cap merge/desplegament/FTP/DDL/flag.
