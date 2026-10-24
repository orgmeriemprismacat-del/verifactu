# UC-107 — Guard de concurrència preparat, sense activació (16/10/2026)

> **RECTIFICACIÓ FUNCIONAL 16/10 — SUPERADA PER** [DEC-UC107-DUPLICAT-LEGACY-2026-10-16-01](../../../00-control/01-governanca/DEC-UC107-DUPLICAT-LEGACY-2026-10-16-01.md): el criteri de duplicat **ja existia al codi original** i és **DNI + CURS + ANY + MES amb `INSC CURS` 0/1** (pagament pendent inclòs). Les mencions antigues «decisió de clau/estats pendent» descriuen un tall obsolet, **no** la situació funcional vigent. Queden pendents el control transaccional dins dels escriptors, la recuperació i la privacitat. **Proves d'entorn, concurrència i E2E: [PENDENTS AL FINAL DE TOT EL DESENVOLUPAMENT](../../05-proves-i-evidencies/UC-107/PROVES-DIFERIDES-FINAL-DESENVOLUPAMENT.md), sense executar ara**. Els PASS locals citats són històrics i NO acrediten el nou HEAD.



> **REVALIDACIÓ 16/10 — SUPERADA PARCIALMENT PER [02](02-precheck-web-privadesa-2026-10-16.md):** les 43 assercions/6 lints d'aquest tall es mantenen com a evidència històrica, ampliada posteriorment a 66 assercions/9 lints sobre blobs exactes, amb correcció runtime de precheck i gestió d'error BES CANVIA. No equival a control transaccional integrat.

**Estat: CODIFICAT PARCIALMENT A #937 · NO CONNECTAT · NO-GO FUNCIONAL.** Aquesta nota actualitza la revalidació de `00-auditoria-frontera-2026-10-16.md`. Les evidències anteriors de proves locals amb bytes diferents queden **SUPERADES PER** la comprovació exacta de blobs indicada aquí. No supera les decisions funcionals pendents ni és un desplegament.

## Tall contrastat

- `main` consultat: `ef5b841bb1c6ae5a734bf4e6fd6fdaed95e86be1` (no es reescriu ni es fusiona).
- PR d'aquesta UC: **#937**, branca `audit/uc107-boundary-20261016`, partint de `e786a4ce04e3d2664dbea5f1f80b87071cc5fcd7`; les modificacions des d'aquest baseline no inclouen els nous fitxers UC-107 i el delta del nostre lot és segregat.
- Fonts: `AGENTS.md`, registre canònic, protocol de decisions, `README.md`, `web/README.md`, `documentacio/README.md`, `sif/config/ENVIRONMENTS.md`, fitxa/UML històrics UC-107 (preservats), codi `web/ajax/inscripcioDuplicada.php` idèntic a `codi-drive/web-actual/ajax/inscripcioDuplicada.php`.
- Solapament verificat: #900 modifica `web/ajax/enviarInscripcio.php` i `web/ajax/enviarInscripcioAfiliat.php` (USOC); #950/#956 modifiquen el consumidor `web/js1619773569/mostrarInscripcions.min.js`; #933 modifica la cerca SIF d'IDPAG ambigu. Cap dels quatre endpoints/JS compartits s'ha alterat a #937.
- La decisió funcional sense caducitat automàtica d'UC-106 es documenta a #933; **UC-115 està pausada** i no s'utilitza per imposar termini de reserva o impedir altres casos.

## Codi afegit i límits reals

| Camí | Estat | Resultat |
|---|---|---|
| `web/inc/Uc107DuplicateCandidateClassifier.php` | Aïllat en #937 | Comparació read-only, mai autoritza alta o pagament |
| `web/inc/Uc107EnrollmentMutex.php` | Aïllat en #937 | Un `GET_LOCK` per clau acadèmica normalitzada, nom SHA-256 opac, espera limitada, consulta sota lock, callback i `finally` |
| `web/inc/Uc107MysqliEnrollmentMutexStore.php` | Aïllat en #937 | Adapter `mysqli` sense `INSERT`, `UPDATE` ni cap escriptura fiscal; `SELECT ... FOR UPDATE` i `RELEASE_LOCK` |
| `web/tests/uc107_duplicate_candidate_classifier_test.php` | Executat localment | 9 assercions |
| `web/tests/uc107_enrollment_mutex_offline_test.php` | Executat localment | 24 assercions |
| `web/tests/uc107_mysqli_adapter_offline_test.php` | Executat localment sense extensió mysqli | 10 assercions; dobles d'API mysqli, **no és un MySQL real** |
| `web/database/diagnostics/UC107_POSSIBLE_DUPLICATE_ENROLLMENTS_READ_ONLY.sql` | A #937 | Comptadors agregats de candidats a duplicat, no executat |

**SHA de blobs PHP realment testats** (Git `hash-object` local igual a `fetch_file` GitHub):
- Classificador `0386eb7cbcb3745a3332334521b3605d80c249d3`; test `8690e0614f32d172e1156dc04fcfab57eb6eafb1`.
- Mutex `c65b9b3bc848d3bb3228ad0436bd0a44659fcee1`; adapter `7a03838c4f43df7e57b0ac2178fe02cdf3617891`.
- Test mutex `c472b8ee16815a131aebaa887fe6873b98cd69d9`; test adapter `610ffbb8099b5c295e39a37ec3464a0915c83f73`.

## Invariant tècnic i punts d'integració (per al front propietari #900)

1. Validar l'actor, les dades, el curs/edició, preu, descompte i els gates DEV abans de qualsevol efecte. **L'existència d'una clau absent al lookup no autoritza comercialment una nova inscripció.**
2. Adquirir un lock per `DNI,CURS,ANY,MES` amb **la mateixa BD WEB real** emprada pels altres escriptors; el nom opac no exposa DNI i no és el lock de `idpag_sequence`.
3. Consultar mentre el lock es conserva les altes `INSC CURS=0/1`. Si hi ha coincidència, **REVIEW_REQUIRED** sense revelar `ID_INSC` d'un tercer. Si no s'adquireix lock, **RETRY_LATER**, sense cap `INSERT`.
4. **Només un caller amb política de negoci aprovada** pot executar el callback crític: `reserveIdPag()` en connexió independent, SMTP de recuperació pre-`INSERT` existent, INSERT transaccional i COMMIT. No canviar l'ordre de comunicacions acordat o el contracte de l'allocator. El callback només comunica `persisted=true` després del commit.
5. Alliberar el lock després del callback o l'error. Un error després d'enviar correu però abans de persistir és **resultat incert**, no èxit: exigeix recuperació documentada / outbox a coordinar amb UC-014, sense reenviament cec.
6. Aquest protocol ha de ser el **mateix per WEB normal, afiliat, PACK, GRUP, TALLER, bescanvi i escriptors intranet/importació** dins del domini aplicable; si algun writer no adopta el lock, no es pot afirmar unicitat global. Un IDPAG compartit entre participants legítims no és un duplicat. La mateixa persona pot fer una nova edició legítima.
7. El guard és tècnic, **no** un sistema de reserves de plaça, no assigna diners, no crea factures, no corregeix històrics ni delega permisos automàticament.

La definició candidata `web_dev_separated_candidate_2026-10-11.sql` inclou índexs separats `dni` i `cerca per curs` (`ANY,MES,CURS`), **no** un `UNIQUE(DNI,CURS,ANY,MES)`. Comprovar l'esquema físic i `EXPLAIN` del `SELECT ... FOR UPDATE`, perquè els locks de fila/rang i la càrrega en InnoDB dependran dels índexs reals. No aprovar ni aplicar índex únic per defecte: pot perjudicar reingressos històrics legítims.

## Evidència executada vs. ajornada

- **PASS LOCAL:** PHP 8.4.24, `php -l` en els sis fitxers PHP anteriors (**6/6**). Runners PHP: **9 + 24 + 10 = 43 assercions PASS**, zero fallades; exactament els bytes publicats verificats per SHA.
- **LIMITACIÓ:** el test d'adapter empra `mysqli` simulat perquè CLI local no té extensió mysqli; no ha obert connexions ni validat el lock real.
- **NO EXECUTAT:** MySQL 8 amb dues connexions, consulta SQL de diagnòstic, SMTP pre-`INSERT`, HTTP navegador, callbacks, outbox, migració, PRE/DEV, servidor PAY/SIF, E2E, CI amb passos reals. Respectar les verificacions d'entorn ajornades expressament.
- **NO IMPLEMENTAT:** vinculació dels writers de #900, resta de canals i política de reingrés/cancel·lació; no declarar GO, no afegir flags ni tall de legacy.

## Proves imprescindibles d'integració (no executades)

- **DU-107-07:** dues sessions MySQL 8, mateixa persona/curs/edició, dos intents/IDPAG potencials: s'ha d'obtenir un únic writer que persisteixi i l'altre revisió; no cal tenir places limitades.
- **DU-107-08:** lock indisponible/error del `SELECT`: no reservar IDPAG, no enviar SMTP, no INSERT; HTTP de fallada explícit sense revelar matrícula aliena.
- **DU-107-09:** després d'un commit, reintent amb ordre diferent; reutilització només amb política i titularitat demostrades; no segon cobrament/factura.
- **DU-107-10:** fallada SMTP pre-`INSERT` i recuperació segura; números IDPAG consumits no es recuperen sense la política existent.
- **DU-107-11:** baixa, reingrés, canvi de curs, edició diferent i grup de dos participants que comparteixen IDPAG; evitar bloquejos falsos per identitat d'ordre.
- **DU-107-12:** una inscripció i dos ordres Redsys, conciliació després de callback duplicat, garantia del SIF davant factura ja emesa.

## Dependències i GO

- #900: propietari dels dos writers WEB; s'ha deixat un comentari de dependència amb fitxers/prova, **sense patch competidor**.
- #950/#956: JS compartit, no modificat; la detecció AJAX GET actual no és lock transaccional. La consulta retorna un ID; revisar privacitat i contracte HTTP amb aquests fronts, no alterar-lo unilateralment.
- #933: comprovació SIF d'IDPAG ambigu només en branca; complementar, no duplicar.
- Decisions sobre identitat, matrícula antiga donada de baixa i estats de reingrés: **PENDENT DE DECISIÓ FUNCIONAL**, sense inventar una autorització. No activar UC-115.
- **Estat final:** classificador, mutex, adaptador i tests preparats i publicats **en branca**; la UC no és end-to-end ni completada; **NO-GO** fins a integració coordinada i verificacions posteriors. Cap merge, desplegament, FTP, migració ni activació de flags en aquest lot.
