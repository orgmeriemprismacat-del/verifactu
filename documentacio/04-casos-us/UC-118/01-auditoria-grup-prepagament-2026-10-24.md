# UC-118 · Auditoria de la gestió prèvia de GRUP i correcció del mínim (24/10/2026)

**Estat:** AUDITADA PARCIALMENT / IMPLEMENTACIÓ PARCIAL / NO-GO UC-118 completa. **No és un certificat de deploy.**  
**Repositori:** `orgmeriemprismacat-del/verifactu`. **Main fixat:** `62755589d449ea8ba2ce49a43f37bf2987e4bd74` (24/10/2026).  
**Branca d'aquest lot:** `audit/uc118-prebilling-minimum-20261024`. No s'ha fet merge, FTP, deploy, DDL, proves de Redsys ni activació de flags.  
**Abast:** presentació del descompte, composició del GRUP abans del cobrament, resum/alta d'inscripcions, handoff cap a checkout GRUP i dependències estrictes amb UC-016, UC-088 i UC-112.

## 1. Governança i vigència

Consultats `AGENTS.md@8ece6077a291e927a528219a3fc70a4564fadaef`, `registre-decisions.md`, `PROTOCOL-DECISIONS-2026-10-11.md@cbaed7b42c4f4134b3d9ecce75b8af2ecc1c63da`, els antecedents UC118 de `documentacio-pendent-validacio/`, el dossier UC015 d'IDPAG, i decisions de PACK/GRUP i receptor.

- `DEC-INT-PACK-GRUP-2026-10-12-01`: la factura «única per GRUP» com a regla general queda **SUPERADA PER** la cobertura fiscal real. No introduir una emissió plena només per coincidir l'IDPAG.
- `DEC-UC088-RECEPTOR-UNIC-PER-PAGAMENT-2026-10-20-01`, a main: un receptor fiscal **per pagament**; si dues compres tenen receptors fiscals diferents, dos `DS_ORDER`/`UUID_PAYMENT` independents. **SUPERADA PARCIALMENT** la via d'un CHARGE per diversos receptors.
- Política d'IDPAG persistent de `#886` **integrada a main**: es reserva un IDPAG per operació, no `MAX+1`; migració d'entorn i validació real de les taules pendents.
- La pàgina informativa i el JS de `codi-drive` descriuen un mínim de **tres participants**. El JS actual exigeix `dadesGrup.length > 2`, però el PHP final acceptava inicialment `< 1`. Aquesta PR alinea el servidor amb el mínim ja present; **no aprova una nova política de trams**.
- Queden **PENDENT DE DECISIÓ/validació**: versió i moment de tancament, recalcular trams en modificacions, evidència de places, classificació de pagador/contacte/receptor per composició i excepcions fiscals. La fitxa antiga no s'aprova automàticament.

## 2. Fonts i classificació: main vs codi-drive / original

Les diferències de SHA signifiquen adaptacions o divergències **a revalidar**, no errors per se.

| Fitxer / funció | Blob main | Origen comparat | Estat i acció |
|---|---|---|---|
| `web/DescompteGrup.php` | `f92159e04b20d891bf1fbb5f8b6c97a2a698304d` | `codi-drive/web-actual/DescompteGrup.php@75967f7ee77ad68654619cc74071dfa7bb2a4d8b`; `original/web/DescompteGrup.php@dcda092f484ddf962d0ad4869514b32aa093846e` | **ADAPTAT**, mantenir idempotència/InnoDB/IDPAG; correcció acotada en aquesta branca, nou blob `2f121bf77f50ce9b382f30becea7366a814bb473` |
| `web/js1619773569/mostrarDescompteGrup.min.js` | `413b191bc329eaf806b3a75929d5dfc92bec9f2d` | codi-drive `cedfc5935f18d261baa04a50ee250df5bd845671` | **ADAPTAT**, POST + CSRF actuals; conservar |
| `web/ajax/afegirAlumne_desompteGrup.php` | `d3de68c26c393714f0e98617d9af0117ea99e05e` | codi-drive `9ab18266ec0e1446c0b97406497ebb84569252c2` | **ADAPTAT**, no tornar al GET mutador |
| `web/ajax/enviaDades_DescompteGrup.php` | `cb320eb8b106c442dbdc33439eb8c259f4986bc7` | codi-drive `039101aacd103184f7315348f6f5bed4b1b5b32d` | **ADAPTAT**, POST, CSRF, idempotència; conservar |
| `web/ajax/mostrar_resum_dades_descompte_grup.php` | `3b2e488b4645d1d20310ce78e2606f1747d73cd8` | codi-drive `dfcb9c5ebca83e334e0b6c400a61ef30516c1308` | **ADAPTAT**, sessió/resum; autorització i dades a revalidar |
| `web/pagina_descompte_grup.php` | `b77674da3b5d2555e6c407411f33f7fcf4bf0e38` | codi-drive `9312b06c1de0823a34d8713f2d1c18636efb1725` | **ADAPTAT**, enllaç al bundle; no restaurar plantilla antiga |
| `web/pagina_confirmacio_descompte_grup.php` | `17b4902f3552989856096f14c42dcc95ad5abb50` | codi-drive `22a054e7f8e2b8e172ef44f356d8854b6acf4961` | **ADAPTAT**, separació WEB/PAY; no confondre token d'alta amb token de pagament |
| `web/css1619773569/descompte-grup.min.css` | `f3496ec323a4f21898aa56339116816feeccd826` | codi-drive mateix blob | **JA CONSOLIDAT** |
| `web/templates/dades/dadesNecesariesContacteDescompteGrup.php` | `612d35124f9ab24600f55522cf472479a77e3c31` | codi-drive mateix blob | **JA CONSOLIDAT** |
| `web/templates/dades/dadesNecesariesAlumnesDescompteGrup.php` | `0dfffa53c5d63a01dbb1edaadd51712585211481` | codi-drive mateix blob | **JA CONSOLIDAT** |
| `sif/src/Service/GroupIntentSnapshotValidator.php` | `af726e2438a2f014b4742560ae659047c65860da` | implementació SIF canònica, no es compara amb el formulari legacy | **JA PRESENT**; protegeix pricing de l'intent, no és editor de grup |
| `sif/src/Service/GroupInvoiceCommercialStager.php` | `e35702677880436af0f7cb648fc9c1f6c12be381` | implementació SIF canònica | **JA PRESENT**, però invocada des d'`RedsysGroupInvoiceService` quan processa snapshot/notificació: no garanteix per si sola congelació pre-TPV |
| Coordinador de composició/versió/capacitat **abans del pagament** | no acreditat al recorregut PHP actual | la fitxa històrica el marca com a **DISSENY** | **PENDENT DE DETERMINAR / IMPLEMENTAR** quan es fixi el contracte; no inventar connector |

Les plantilles restants del grup presents al destí amb hash coincident amb codi-drive són substituïdes només si hi ha un contracte funcional verificat; no s'ha restaurat `original/` ni modificat `codi-drive/`.

## 3. Traça del recorregut real i recuperació

1. **P01/P02, lectura:** `/descompte-curs-grup/` via `web/pagina_descompte_grup.php`, `mostrarDescompteGrup.min.js`, `web/DescompteGrup.php`: informació de trams i curs/edició. El preu consultat no és reserva ni oferta immutable.
2. **P03 contacte:** `DescompteGrup::mostraFormulariDadesContacte` prepara contacte/responsable; la modalitat centre pot demanar CIF. No equival a acreditar la titularitat fiscal.
3. **P04 participants:** `/ajax/afegirAlumne_desompteGrup.php`, POST + CSRF + sessió, afegeix un participant a `dadesGrup[]`. **No és INSERT**, ni lock de places, ni validació fiscal de membres. La verificació d'identitat/duplicat està situada posteriorment al lot UC107.
4. **P05 resum:** `/ajax/mostrar_resum_dades_descompte_grup.php`, `mostraResumDades`; obté tram de `preus` guardats en l'objecte i membres de sessió. El resum no verifica per si mateix una regla comercial vigent reconsultada/versió congelada. Aquesta branca rebutja menys de 3 abans de crear el resum, i calcula el brut amb el recompte de la sessió, mai amb `numAlumnes` aportat pel GET.
5. **P06 confirmació d'alta:** `/ajax/enviaDades_DescompteGrup.php` POST/CSRF, `enviarDades`: primer valida quantitat i tram; comprova InnoDB per `respGrups`, `inscripcions`, `poblacions_validar`, `group_enrollment_attempts`; consulta `group_enrollment_attempts` per `REQUEST_KEY`/`PAYLOAD_SHA256`. El replay confirmat torna `RETURN_TOKEN`; una petició amb hash diferent és conflicte.
6. **IDPAG i notificació:** crea el lot UC107 per evitar duplicats, reserva `IDPAG` persistent abans del primer correu intern, prepara token d'alta i enllaç de pagament. **El primer SMTP intern és pre-INSERT**, segons contracte històric: si falla abans de persistir, cal conciliació i no presumir alta. No confondre missatges d'alta amb rebuts post-cobrament.
7. **COMMIT comercial:** registra `group_enrollment_attempts`, `respGrups` i `inscripcions` en una transacció WEB, amb un IDPAG compartit. Després del COMMIT s'envien els correus externs; un error postcommit deixa el journal de notificació en `REVIEW_REQUIRED` o estat indeterminat i no autoritza automàticament una segona alta.
8. **P07 checkout i fiscal:** invitació de pagament WEB→PAY del mateix entorn, confirmació fiscal de UC112 i creació d'intent `GRUP`; validar `DS_ORDER`, import, versió i destinatari per pagament abans d'acceptar banc. El `RedsysGroupInvoiceService` fa staging comercial al SIF des del snapshot/notificació i emissió o `registerPayment` segons cobertura. **No atribuir a UC118 les garanties encara no implementades del front UC016/UC088.**

**Errors i recuperació:** 405 en GET mutador, 403 amb CSRF incorrecte, 409 amb sessió caducada/alta contradictòria, 422 amb dades mal formades, 503 amb dependència fallida. **Aquestes són fronteres dels wrappers**; el comportament HTTP complet del flux encara no s'ha provat. Reconciliar per REQUEST_KEY i IDPAG abans de repetir un intent quan hi ha timeout, SMTP pre-INSERT, fallada posterior al COMMIT o comunicació amb PAY fallida. No reemetre factures ni reenviar SMTP per assumir que el primer intent no va prosperar.

## 4. Canvis propis, sense competir amb altres fronts

**Correccions UC118 de baix risc:** a `web/DescompteGrup.php`, tant `mostraResumDades()` com `enviarDades()` exigeixen almenys 3 participants; el resum ignora el nombre `numAlumnes` controlat pel client i el recalcula des de `dadesGrup` de sessió. `web/ajax/enviaDades_DescompteGrup.php` retorna 422 exclusivament per la validació del mínim **abans d'efectes**; altres excepcions, incloses les de resultat potencialment incert, mantenen 503. La validació d'`enviarDades()` ocorre **abans** de consultes a BD, reserva d'IDPAG, SMTP, INSERT, nova inscripció o conseqüència fiscal. No canvia trams, cèntims, pagador, factura o flags.

**Regressió nativa preparada:** `web/tests/uc118_group_minimum_no_db.php` usa la classe real sense instanciar DB, comprova 0/1/2 participants per modalitat GRUP i centre escolar (6 rebutjos), 0/1/2 participants al resum amb recompte GET manipulat (3 rebutjos) i 3 sense preu (fail-closed abans de connexió).

**Coordinació:** `#886` fusionada i la via de creació WEB mantinguda; `#1099@8756f166da80957ed2f2c108e8bd719e6bf8463c` i `#976@cc78ab8038091a57aabd55bfd0ee62a2570aa3f6` obertes/DRAFT amb propietat de fitxers de GRUP PAY/SIF, stager, constructor i checkout. No s'ha desenvolupat una segona ruta per a aquests fitxers. `#636` ja fusionada (validador de pricing); existència de classe no acredita connexió E2E de productor. El dossier UC015 de #886 que encara diu «en branca» és **històric SUPERAT quant a estat de la PR**, no un permís de desplegar.

## 5. Proves i evidència d'aquest tall

- **PASS 19/19, FAIL 0:** inspecció automatitzada de blobs reals de la branca GitHub: mínim de 3 en ambdós mètodes, recompte comercial server-side abans del càlcul, 422 només per mínim verificat pre-efectes i 503 en la resta, ordre abans de DB/IDPAG/SMTP, llindar al JS, POST/CSRF als dos mutadors i presència dels casos del runner PHP. Vegeu `documentacio/05-proves-i-evidencies/UC-118/2026-10-24-static-prebilling-minimum.json`. És **revisió estructural**, no execució PHP.
- **PASS (PHP 8.4.24 natiu):** `php -l` sobre els blobs **exactes** `web/ajax/enviaDades_DescompteGrup.php@cb320eb8b106c442dbdc33439eb8c259f4986bc7` i `web/tests/uc118_group_minimum_no_db.php@5d97809cbe2bd4fb74d549c9439334cee85db8fc`. La integritat de les dues còpies de treball s'ha comprovat amb `git hash-object`, idèntic al blob GitHub. No requereix dependències WEB.
- **PASS HTTP local acotat:** PHP CLI server sobre el controlador amb blob exacte: `GET` retornat **405** i `POST` sense CSRF retornat **403**. Sense sessió autoritzada, DB, SMTP ni efectes fiscals. No prova cap POST vàlid ni tota l'aplicació.
- **NO EXECUTAT:** `php -l web/DescompteGrup.php`, `php web/tests/uc118_group_minimum_no_db.php` amb la classe real ni Node WEB complet (checkout complet del repositori privat no disponible al runtime PHP).
- **NO EXECUTAT:** proves Node completes de WEB, MySQL8, InnoDB real/migració, dos workers/locks, SMTP simulats, HTTP amb sessió, Redsys callback i replay, PAY-DEV, AEAT, PDF/QR, privadesa d'alumnes i desplegament.
- **NO VERIFICAT:** taules i continguts reals, descomptes vigents, flags del hosting, URLs DEV/PRE/PROD, dades de grups, integritat del package de release i acceptació funcional.

## 6. Pendents reals de UC118 (no confondre amb lliurament d'informe)

1. **Pendent de codi/regla:** editor/coordinador comercial **pre-TPV** amb `UUID_OPERATION` i versió; membres i cursos validats; tram `descomptes_grup` consultat de font vigent sota bloqueig, decimals exactes; places i duplicats, invalidació del snapshot anterior en canvi abans del TPV. El PHP actual materialitza inscripcions; el stager SIF posterior no el substitueix.
2. **Pendent de decisió comercial:** quan es tanca una composició, com canvien preus dels membres en passar de tram i com es gestionen membres en cursos/edicions diferents. No derivar regles del GET, de `IDPAG` compartit o d'un saldo `A_PAGAR`.
3. **Dependència UC112/UC016/UC088:** snapshot signat amb receptor fiscal correcte per pagament, imports i línies, selecció de fracció/receptor, guard de cobertura, atribució a cada inscripció, notícies postcommit i gestió de fallades. Components en PR aliena: defectes nous s'han de reportar allí amb prova, no reimplementar.
4. **Dades/entorn:** migració `group_enrollment_attempts`, InnoDB de les quatre taules, `idpag_sequence` compartit, dades `descomptes_grup`, rols/sessions/capacitat i compatibilitat real de WEB-DEV→PAY-DEV. Res d'això s'ha executat ni activat.
5. **Acceptació:** prova funcional de 2 participants rebutjats amb 422; GET amb recompte de participants manipulat sense canviar el brut; 3 vàlids; canvi de tram 3→N abans de confirmar; duplicat DNI/curs/edició, rollback a l'alumne 2, reintent amb resposta perduda, fallada SMTP abans de COMMIT, postcommit, consentiment fiscal distint del contacte, 2 receptors→2 pagaments, pagament previ, privadesa i canvi després de TPV.

**Conclusió:** el microdefecte del llindar queda corregit **en branca**; UC118 continua **PARCIAL** i no és segura una declaració de funcionalitat completa ni desplegament sense el coordinador pre-TPV, decisions pendents i proves d'entorn.


## 7. Continuació executable · validació de tarifa vigent abans de l'alta (24/10/2026)

**NO substituir el tall històric anterior:** s'ha continuat el mateix front [PR #1287](https://github.com/orgmeriemprismacat-del/verifactu/pull/1287), encara **DRAFT, sense merge**. `main` reconsultat en començar aquest lot: `175bb506144a2b13223f310a83e5a79e8eb4536f`; el blob de `web/DescompteGrup.php` a main encara era `f92159e04b20d891bf1fbb5f8b6c97a2a698304d`. La PR #1287 no és main.

### Canvi que funciona a la candidata

1. `web/inc/Uc118GroupCurrentPriceGuard.php` és un lector **només SELECT** que identifica `curs.CURS/ANY/MES` i `ID_PREU` d'una edició pública; comprova una única fila de preu base `preu.IMPORT` vigent i un únic tram `descomptes_grup` pel recompte real. Rebutja edicions absents, tarifes absents o més d'un tram concurrent. Les dates `DATAI/DATAF` són `TIMESTAMP`, per això la consulta usa `CURRENT_TIMESTAMP`. Reconcilia `NUM_ALUMN_MAX=0` o `NULL` com a límit obert llegat.
2. Compara **preu base, preu unitari i límits del tram** de la sessió amb les files autoritatives, normalitzant imports en **cèntims enters** i refusant més de dues xifres decimals. No accepta imports alternatius aportats per GET/POST. Canvi de tarifa o tram ⇒ `DomainException('UC118_GROUP_OFFER_STALE')`.
3. `web/DescompteGrup.php::enviarDades` fa aquesta relectura **després** d'un possible `groupEnrollmentCommittedToken()` idempotent, per recuperar una alta antiga encara que la tarifa hagi canviat, però **abans** d'obtenir dades auxiliars, reservar `IDPAG`, enviar SMTP, fer `INSERT` o activar PAY. La nova validació no emet ni factura ni cobrament i no actualitza automàticament `A_PAGAR`.
4. Les consultes de vigència `DATAI/DATAF` de les dues vistes comercials `DescompteGrup::__obtenirContingutInici` i `mostraFormulariInscripcionsGrup` comparen `TIMESTAMP` amb `CURRENT_TIMESTAMP` (22 ocurrències `CURRENT_TIME` del segment), preservant la consulta per ID de tarifa/curs i la resta de composició existent. No és una reescriptura del motor UC-091.
5. `web/ajax/enviaDades_DescompteGrup.php` retorna **409** amb missatge de revisar el resum quan la discrepància de preu es detecta abans d'efectes. Faltes de schema, tarifa ambigua, error inesperat o resultat indeterminat continuen **503**, sense reconduir-se a una alta ni segon SMTP.
6. Les decisions de **preus pactats/recàlcul suggerit de grup administratiu** són pròpies de la proposta **UC-130**, documentada en [PR #1301](https://github.com/orgmeriemprismacat-del/verifactu/pull/1301). La WEB pública de UC-118 segueix amb un sol curs; aquest guard **refusa** una oferta que s'ha fet obsoleta, no implementa la pantalla de negociació.

### Proves realment executades i traça

- **PHP 8.4.24, 18 PASS / 0 FAIL:** `php web/tests/uc118_group_current_price_guard_test.php`, guard de preu/intervals i cèntims exactes, reproduït amb blob GitHub idèntic.
- **PHP 8.4.24, 16 PASS / 0 FAIL:** `php web/tests/uc118_group_current_price_reader_fake_db.php`, classe real amb consultes/params, curs/edició exactes, tram actual i límit 0, tarifes duplicades/absents, canvi detectat i queries de només lectura; fake preparat, **NO MySQL real**.
- **PHP lint PASS** de les tres fonts exactes anteriors (classe + dos runners), SHA verificats mitjançant `git hash-object` contra GitHub. Evidència: `documentacio/05-proves-i-evidencies/UC-118/2026-10-24-group-price-guard-offline.json`.
- **Revisió estructural** de la integració a `DescompteGrup.php` i classificació HTTP a l'endpoint; inspecció del blob a GitHub, no `php -l` ni execució del monòlit complet.

### Límits i NO-GO

- **NO EXECUTAT:** MYSQLI/MySQL 8 real, taules `curs`/`preu`/`descomptes_grup` reals i `DATAI/DATAF`, rangs `NUM_ALUMN_MAX=0/NULL`, collation/edicions, transaccions amb SMTP i prova de carrera de tarifa modificada entre la relectura i el COMMIT de l'alta. Aquesta última carrera requereix un bloqueig/versió comercial compatible amb l'SMTP intern pre-INSERT, abans de certificar el flux.
- **NO EXECUTAT:** PHP lint de `web/DescompteGrup.php` complet, test de 3 participants contra classe completa, `web/tests/group_enrollment_channel_contract_test.cjs`, sessions HTTP autoritzades, Redsys, cobrament, PDF/QR, AEAT, outbox, hosting o desplegament.
- **Cap acció d'entorn:** no merge, DDL, FTP, flags, migració, proveïdor bancari ni correu real.
- **Decisió funcional del múltiple curs actualitzada:** WEB = **un curs/edició**; gestió empresarial multi-curs i pactes **UC-130 separada**. Per tant, la frase antiga «decidir si el grup WEB ha d'incloure cursos diferents» queda **SUPERADA PER** la delimitació confirmada i registrada a #1301; no convertir-la en un bloqueig nou de UC-118.

**Conseqüència:** s'ha reduït el risc de tarifes de sessió obsoletes amb codi real de revalidació, però **UC-118 encara PARCIAL**, perquè falten concurrència, persistència de versió/snapshot comercial pre-TPV, places i validació integral amb PAY/SIF.


## 8. Revalidació bloquejada de tarifa al COMMIT WEB — continuació UC-118

**Motiu:** la primera relectura abans de SMTP reduïa el risc de preu caducat però deixava una cursa entre el SELECT i el COMMIT de les inscripcions. Aquesta continuació adapta únicament el front WEB propi de PR #1287, no les PR SIF/GRUP #976/#1099 ni la nova UC-130.

### Modificació executable en la mateixa PR

1. `web/inc/Uc118GroupCurrentPriceGuard.php` incorpora el paràmetre opcional `$lockRows = false`. La primera prevalidació és SELECT sense bloqueig; el mode final emet **tres SELECT ... FOR UPDATE** (curs/edició, preu base i tram, en aquest ordre).
2. `web/DescompteGrup.php::enviarDades` desa una única oferta esperada a partir del preu que s'havia presentat, manté intacte el replay d'alta ja confirmada, reserva IDPAG pel procés original i preserva el correu intern **anterior als INSERT**. Una vegada fa `beginTransaction()`, **abans del primer INSERT** repeteix les tres lectures amb `FOR UPDATE` i compara imports en cèntims, curs/edició, tram i preu amb el mateix snapshot de sessió.
3. Si l'oferta ja no coincideix **abans del primer SMTP/IDPAG**, l'endpoint conserva 409 per forçar una nova consulta. Si el canvi es detecta **dins la transacció després del primer correu intern**, fa rollback i propaga `UC118_GROUP_OFFER_CHANGED_AFTER_INTERNAL_MAIL` com a **503 / resultat potencialment indeterminat**, no 409 de reintent segur. Les lectures desaparellades i errors de BD també bloquegen l'alta.
4. `inscripcions.DATA_INSC` està definit com a `DATETIME` a l'esquema candidat WEB inspeccionat; el `INSERT` grupal ara usa `CURRENT_TIMESTAMP` en lloc de `CURRENT_TIME`. No canvia columnes, placeholders, IdPag ni el model comercial.
5. Es publica el contracte de regressió `web/tests/uc118_group_locked_price_wiring_test.cjs` per comprovar ordre dels passos i l'ús obligatori de tres bloquejos. No substitueix cap prova de dues sessions MySQL.

### Proves que s'han pogut executar en aquesta continuació

- PHP 8.4.24 CLI sobre fonts exactes de la branca: `web/tests/uc118_group_current_price_guard_test.php` **18 PASS**, `web/tests/uc118_group_current_price_reader_fake_db.php` **25 PASS** (inclou nou mode de tres SELECT ... FOR UPDATE sobre statements simulats), **43 PASS / 0 FAIL en total**.
- `php -l` del guard PHP i dels dos runners: **PASS**. Blobs locals contrastats per `git hash-object` amb els de la branca (guard `700752da9b4545f421b9251a769e372150649d3d`, runner DB `4717ee17eebc44f16d521765a686bcad3d15a4ca`).
- Contracte de cablejat: comprovació estàtica contra contingut GitHub, inclosa la posició `replay < preflight < IDPAG < SMTP < beginTransaction < locked recheck < INSERT < COMMIT`. **Node/runner de checkout complet encara NO EXECUTAT**; no anunciar que aquest runner CJS hagi passat en un checkout real.
- `web/DescompteGrup.php` de més de 130 kB, endpoint real, MySQL 8, correus, PHP/JS de tota l'aplicació, E2E i hosting: **NO EXECUTATS**.

### Límits i condicions d'activació

- Els locks protegeixen **les files llegides** durant aquesta transacció. No està demostrat encara que impedeixin **insercions concurrents de noves regles de tram**, canvis administratius en altres files, caducitat de tarifa just al COMMIT o una substitució de tarifa fora de l'índex o aïllament transaccional real. Per declarar seguretat de concurrència completa, executar dues sessions MySQL 8 amb l'esquema real, verificar índexs i política dels escriptors de `preu`/`descomptes_grup` i, si cal, establir un protocol de versió/mutex compartit amb Gestió.
- Primer SMTP intern abans d'INSERT: un canvi tardà de tarifa encara pot generar **correu de recuperació d'una alta no confirmada**; la nova relectura evita files comercials obsoletes, però no garanteix lliurament exacte ni resol la remediació manual. Cal un procediment d'incidència que recuperi aquest cas sense repetir el mateix SMTP com si no hi hagués hagut efectes.
- No s'han fet migracions, merge, flags ni desplegament. L'alta fiscal i cobrament estan fora d'aquest lot i continuen sota les PR propietàries de SIF.

**Conclusió del lot:** el segon control amb `FOR UPDATE` queda **implementat i publicat en PR #1287**, amb prova unitària/fake estesa i prova estructural preparada; **no** es declara acabada la UC-118 fins a validar concurrència real, contacte amb PAY i proves d'entorn.


## 9. InnoDB de tarifes, recuperació UX i diagnòstic de només lectura — continuació UC-118

**Nova troballa real:** el guard de motors de `DescompteGrup::enviarDades` exigia InnoDB només a les quatre taules d'alta `respGrups`, `inscripcions`, `poblacions_validar` i `group_enrollment_attempts`. Tanmateix, `Uc118GroupCurrentPriceGuard::loadCurrent(..., true)` depèn també de `SELECT ... FOR UPDATE` sobre `curs`, `preu` i `descomptes_grup`. Sense verificar que aquestes tres taules són transaccionals, la protecció a la tarifa no es pot donar per vàlida.

### Codi corregit en la mateixa PR #1287

- **Preflight InnoDB ampliat de 4 a 7 taules:** consultar `information_schema.TABLES` una vegada i denegar abans de reservar `IDPAG` o enviar SMTP quan falti una de les set taules o el seu ENGINE no sigui InnoDB. Error intern estable `UC118_GROUP_TABLE_ENGINE_INVALID`, exposat pel wrapper com a error genèric del servidor; no deduir que l'esquema candidat s'hagi aplicat realment.
- **UX client en el JS WEB existent:** `web/js1619773569/mostrarDescompteGrup.min.js` tanca el modal de càrrega després d'error i informa de forma diferenciada: **409** tarifa canviada → tornar a seleccionar curs i revisar imports, **422** menys de tres participants → completar el grup; **503** resultat potencialment incert → contactar amb Secretaria **abans de repetir**. No hi ha reintent automàtic, remissió de POST ni visualització de dades externes no escapades.
- **Traça operativa acotada:** quan la tarifa canvia entre el primer SMTP intern i la segona lectura bloquejada, el PHP fa `error_log` de `hash('sha256', REQUEST_KEY)`, sense nom, DNI, email ni token original. És una **pista de diagnòstic en el log**, no és un journal durable ni prova que el correu hagi arribat. La transacció continua fent rollback i retorna 503; la revisió manual és obligatòria abans d'una nova alta.
- **Diagnòstic de només lectura** `web/database/diagnostics/uc118_group_price_lock_preflight_readonly.sql`: consulta versió/aïllament MySQL, motors reals de les set taules, índexs efectius de tarifa, trams actius i possible solapament; no fa cap DDL ni DML. Preparat per a **WEB-DEV/TEST via phpMyAdmin, no executat**, i no substitueix prova de dues connexions.

### Limitació crítica que continua oberta

L'esquema candidat WEB del 11/10 mostra `descomptes_grup` amb **únicament PK(ID)**, no índex secundari per `ID_PREU`. Els bloquejos `FOR UPDATE` en InnoDB poden acabar escanejant/bloquejant més files de les desitjades; el comportament davant un **INSERT concurrent de tram nou solapat** depèn d'índexs, pla, aïllament de transacció i escriptors reals. **No certificar absència de phantom ni serialització de totes les escriptures amb aquesta PR.** En test, contrastar `@@SESSION.transaction_isolation`, `EXPLAIN`, noves insercions i la política dels administradors que canvien `descomptes_grup`. Si manca la garantia, acordar i implementar la serialització compartida/versió a l'escriptor de tarifes abans de GO. **No modificar l'esquema ni activar cap motor de pagaments en aquesta continuació.**

### Verificacions i dependències

- **Executades de nou en PHP 8.4.24** contra els mateixos tres blobs natius de guard + dos runners: **18 + 25 = 43 PASS, 0 FAIL**, lint del guard PASS; aquests fitxers no canvien en el present lot.
- **Només inspecció estàtica** de la barrera InnoDB, la nova branca de 409/422/503, l'ordre pre-SMTP/pre-INSERT i l'error `error_log` sense PII. `web/tests/uc118_group_locked_price_wiring_test.cjs` ampliat perquè ho comprovi, però **encara NO EXECUTAT amb Node en un checkout complet de WEB**.
- **NO EXECUTATS:** `php -l web/DescompteGrup.php` complet, HTTP de navegador autoritzat, MySQL8 real i phantom, schema del hosting, SMTP real, Redsys/SIF E2E i desplegament. Cal conservar aquestes tasques a #887.
- **Branques que no hem de duplicar:** UC-130 Intranet/preus pactats a #1301; UC-016/088 fiscal i pagaments a #976/#1099.

**Estat del lot:** implementat **en PR draft #1287** amb comprovació estructural i unitats de codi pur; **NO integrat a main, NO desplegat, NO GO** d'UC-118 completa.


## 10. Càrrega de trams exclusiva del curs seleccionat — correcció WEB

**Defecte concret acreditat a la font del formulari:** `mostraFormulariInscripcionsGrup()` feia el primer `SELECT NUM_ALUMN_MIN, NUM_ALUMN_MAX FROM descomptes_grup` de **totes les files vigents**, sense `ID_PREU`. Posteriorment consultava el preu per cadascun d'aquells rangs i per l'`ID_PREU` seleccionat, sense comprovar si el rang pertanyia realment al curs. A més, el formulari escrivia `$this->preus[$i]` sense esborrar les posicions sobrants d'una selecció anterior guardada a la mateixa sessió. Això podia barrejar rangs comercials o deixar preus antics visibles en triar un altre curs. La validació final del nou guard detectava alguns errors, però **no corregia la llista equivocada presentada a l'usuari**.

**Codi implementat a la PR #1287, sense tocar la UC-130:**

1. `web/DescompteGrup.php::mostraFormulariInscripcionsGrup` reinicialitza `$this->preus = []` en començar a carregar els trams del curs. Executa **una consulta preparada** que recupera `NUM_ALUMN_MIN`, `NUM_ALUMN_MAX` i `PREU` de `descomptes_grup` **amb `ID_PREU = ?`**, vigents per `CURRENT_TIMESTAMP` i ordenats. Elimina la lectura prèvia global de rangs i les consultes individuals redundants. No crea ni dedueix trams d'altres cursos, ni adopta cap regla multi-curs.
2. `Uc118GroupCurrentPriceGuard::normalizeActiveTiers` valida que hi hagi almenys una fila, que els límits siguin enters i el màxim no sigui inferior al mínim, que el preu sigui monetari de màxim dos decimals i que els intervals de membres **no se solapin** dins d'aquell `ID_PREU`. Els valors llegats `NUM_ALUMN_MAX = 0` o `NULL` representen interval obert. Amb dades ambigües o incompatibles fa **fail closed**, no un import inventat. Torna la mateixa estructura normalitzada per sessió i resum que el guard final valida abans del cobrament.
3. `web/tests/uc118_group_current_price_guard_test.php` amplia la suite pura amb 8 casos de llistes de trams (dos trams vàlids, rang obert 0/NULL, solapament inclusiu, tram obert que se solapa, mínim/màxim invàlids, import amb massa decimals i límit no numèric). `web/tests/uc118_group_locked_price_wiring_test.cjs` incorpora contractes de la consulta per `ID_PREU`, el buidatge de sessió i la normalització.

**Proves EXECUTADES contra els blobs exactes de GitHub:** PHP 8.4.24, SHA comprovats amb `git hash-object`: `Uc118GroupCurrentPriceGuard.php@e90451929e88a15315c420a0967cceb90caf2d43` i `uc118_group_current_price_guard_test.php@a56430447e4027dba87614dbc4e6c7ff0b63119e`. **26/26 PASS** de política pura i **25/25 PASS** del lector SQL simulat existent; `php -l` guard i runner pur PASS, **51/51** proves PHP totals. **16/16 comprovacions estructurals** sobre els quatre fitxers de la branca, no prova Node nativa. Aquest resultat no implica `php -l web/DescompteGrup.php` complet ni validació d'un MySQL amb tarifes reals.

**PENDENT VERIFICACIÓ D'ENTORN:** contrastar amb WEB-DEV/TEST els rangs reals i el significat efectiu de `descomptes_grup.CURS` i `MES` (el lector llegat i la nova consulta segueixen la clau `ID_PREU`, sense assumir una regla comercial addicional aprovada), validar edició/curs seleccionats i simular canvis entre la previsualització i el `COMMIT`; provar renovació de formulari després de 409 i comparació exacta d'imports, PHP lint de l'arxiu gran, Node complet, HTTP/SMTP i PAY/SIF.

**Estat:** codi de consulta i validador publicats a **PR DRAFT #1287, NO MAIN**; no DDL, migració, FTP, integració fiscal ni desplegament.


## 11. Resum de compra: curs i edició de sessió, relectura de preus i total en cèntims

**Defecte real abordat:** `mostraResumDades()` rebia `codi`, `any`, `edicio`, `dates` i `conegut` per GET, assignava l'edició sol·licitada a la sessió i construïa imports amb les tarifes de grup ja guardades en memòria. La revalidació existia al POST, però podia arribar a mostrar-se i acceptar-se un **resum comercial obsolet** o un curs aportat pel navegador que no coincidís amb el curs seleccionat pel servidor. Una revalidació tardana del POST no substitueix una previsualització coherent.

### Canvis executables publicats a PR #1287

1. **Validació pura de selecció:** `Uc118GroupCurrentPriceGuard::assertSelectedEdition()` contrasta amb `hash_equals` el codi del curs real guardat al servidor amb el codi de GET, comprova any en format de quatre dígits i que `MES` sigui un codi d'edició alfanumèric d'una o dues posicions, coherent amb `curs.MES varchar(2)`. Rebutja arrays i valors malformats. Aquest guard no accedeix a DB.
2. **Resum amb tarifa vigent:** un cop verificats el mínim de 3 i l'existència d'un tram a la sessió, `mostraResumDades()` valida la selecció, llegeix **l'edició exacta** amb `loadCurrent` i compara el preu base, el tram i el preu unitari amb els de la sessió **abans de mostrar els imports**. La connexió es desconnecta amb `finally`. La validació del POST i la segona lectura `FOR UPDATE` continuen necessàries perquè la tarifa encara pot canviar després del resum.
3. **Estat acadèmic mínim:** la lectura del curs/edició rebutja explícitament `curs.ESTAT IN ('0','T')`, coherent amb l'exclusió de cursos anul·lats i tancats del selector `__buscarEdicions()`. No s'han inventat altres criteris de capacitat ni s'ha replicat silenciosament tota la política acadèmica d'edicions.
4. **Controlador de resum GET:** `web/ajax/mostrar_resum_dades_descompte_grup.php` valida els paràmetres de tipus string, l'objecte de sessió i el resultat. Retorna **409** per selecció/canvi de tarifa i curs que ja no està disponible, **422** per menys de tres, **503** per errors desconeguts. No es mostra SQL, token ni PII en els errors. És lectura sense efectes monetaris, i els errors 409 d'aquest endpoint **no s'han de traslladar indiscriminadament** al POST que pot haver executat SMTP.
5. **JS de recuperació:** davant 409 del resum, `mostrarDescompteGrup.min.js` torna al pas 2 de selecció de curs; davant 422 torna al pas 4 d'alumnes. Sense POST d'alta automàtic.
6. **Totals comercials en cèntims:** `Uc118GroupCurrentPriceGuard::formatGroupTotal()` multiplica el preu unitari normalitzat en **cèntims enters**, amb format de presentació llegat `1.234,56`. `mostraResumDades()` i la preparació dels totals dels correus a `enviarDades()` ja no multipliquen imports comercials amb `floatval`. El `Numero` d'import unitari al POST rep el valor de tarifa original sense forçar-lo a `floatval`. La persistència decimal SQL i la fiscalitat SIF mantenen els seus propietaris i proves pròpies; això **no** certifica el contracte monetari E2E.
7. **Escapat de GET en HTML:** els textos `dates` i `conegut` s'escapen amb `htmlspecialchars(..., ENT_QUOTES, 'UTF-8')` per mostrar el resum, sense modificar-ne el valor de dades comercial.

### Tests i evidència

- **Preparats, NO EXECUTATS en aquest nou HEAD:** s'han afegit set escenaris purs `assertSelectedEdition` (curs correcte i canviat, any, mes i arrays invàlids), sis casos de `formatGroupTotal` (incloent `79.99 × 4 = 319,96`, `0.01 × 3 = 0,03`, milers i decimals) i l'assercció del lector SQL per filtrar les edicions anul·lades/tancades. També s'ha ampliat el runner CJS de contracte de cablejat per detectar regressions de resum, errors GET, textos escapats i productes monetaris amb `float`.
- **PASS 30/30 controls estructurals** sobre blobs reals de GitHub d'aquest lot: identitat de curs i edició abans de DB, relectura de tarifa abans d'HTML, suma amb cèntims, separació GET/POST, estats de curs, errors 409/422/503 i escapes de visualització. **NO equival a executar PHP o Node sobre el checkout final.**
- **Antecedent executat en lots anteriors:** PHP natiu 51/51 (guard/lector fake del tall anterior); **no traslladar aquells resultats al HEAD actual** perquè el guard, els runners i el monòlit han canviat.
- **NO EXECUTAT:** `php -l` de `web/DescompteGrup.php` i dels dos PHP modificats, tests PHP i JS exactes d'aquest HEAD, sessions de navegador, MySQL real, dues connexions concurrents, valors de `descomptes_grup.MES/CURS`, SMTP/replay/IDPAG, WEB-DEV→PAY-DEV i SIF.

### Pendents i advertiments

- La tarifa pública continua associada al `ID_PREU` del formulari; **validar a DEV** les regles de trams específics de `descomptes_grup.CURS/MES` i possibles `ID_PREU` diferents per edicions posteriors. Si una altra edició utilitza una tarifa diferent de la mostrada, ara es bloqueja el resum en lloc de cobrar amb preu incorrecte, però falta definir com es torna a construir comercialment la proposta de manera transparent.
- La relectura del resum i els `SELECT FOR UPDATE` del POST no demostren encara serialització dels escriptors de noves tarifes (phantoms), cobertura de places, disponibilitat ni remediació durable del correu pre-INSERT.
- **Separació:** grup WEB d'un curs UC-118; grup comercial multi-curs i preus pactats UC-130/#1301 en un altre xat; COBRAMENT/FACTURACIÓ UC-016/088 a #976/#1099.

**Estat:** nous controls executables publicats a **PR #1287 OPEN/DRAFT, NO MAIN**, proves natives d'aquest nou HEAD pendents. No merge, FTP, DDL, migracions, flags ni desplegament.


## 12. Edició amb tarifa diferent — oferta mostrada i acceptació explícita (24/10/2026)

**Problema verificat en el codi:** `mostraFormulariInscripcionsGrup()` carregava els trams del `ID_PREU` de la primera edició oberta, però `mostraResumDades()` permetia triar una edició posterior. Fins a aquest lot, el resum feia `assertSameOffer` comparant la tarifa de sessió anterior amb la de l'edició escollida: quan el `ID_PREU`, el preu base o el tram era legítimament diferent, donava 409 i no permetia acceptar explícitament l'import correcte de la nova edició. Era un fals bloqueig, no una prova que l'edició escollida no tingués tarifa.

### Correcció implementada en la mateixa PR #1287

1. **Una proposta autoritativa del curs/edició real:** `web/DescompteGrup.php::mostraResumDades()` comprova mínim tres persones i que el codi de curs de GET coincideixi amb el de la sessió. A continuació consulta `Uc118GroupCurrentPriceGuard::loadCurrent(curs, ANY, MES, membres)` de la **edició exacta**, obté la seva tarifa i calcula els totals en cèntims. Només després de validar la resposta actualitza la proposta **a la sessió** (`preuSenseDescompte`, un únic tram aplicable `preus`, `edicio` i `groupQuotedPriceId`). No hi ha `IDPAG`, correu ni INSERT al GET. El resum diu expressament que els imports s'han revisat per a l'edició seleccionada i que cal comprovar-los abans de prémer «Envia dades». **El POST d'alta posterior constitueix la confirmació de l'oferta mostrada**. No hem implementat ni modificat el recàlcul negociat de la UC-130.
2. **La identitat de tarifa és part de la proposta:** `Uc118GroupCurrentPriceGuard::loadCurrent()` retorna `priceId` int positiu de `curs.ID_PREU`. `DescompteGrup` desa `groupQuotedPriceId` a la seva sessió serialitzada i `assertSamePriceId` compara idènticament aquest valor en el preflight **abans d'IDPAG/SMTP** i en la relectura `FOR UPDATE` **dins la transacció i abans del primer INSERT**. El canvi d'`ID_PREU` rebutja l'alta fins i tot quan dues tarifes tenen el mateix preu en euros; un objecte de sessió antic sense `groupQuotedPriceId` ha de tornar a mostrar el resum, no registrar una nova compra directament. Un replay ja confirmat es resol abans del preflight.
3. **Compatibilitat idempotent històrica:** una proposta nova calcula `groupPayloadHash` incloent `uc118_quoted_price_id`, per diferenciar ofertes amb tarifa de procedència diferent. Conserva també el hash de les dades llegades **sense ID_PREU**, però aquest hash alternatiu només s'utilitza en `groupEnrollmentCommittedToken` per **llegir una fila ja COMMITTED** de `group_enrollment_attempts`. No serveix per executar una alta nova, emetre factura, reservar IDPAG, reenviar SMTP ni considerar un intent pendent com a confirmat. El segon punt de recuperació després del rollback també consulta el token per tots dos hashes; sense fila confirmada, no retorna res.
4. **Conservació dels altres límits:** els controls de tres participants, lectura `ID_PREU` seleccionat, InnoDB, precisió monetària, dates actives, POST-CSRF, concurrència `FOR UPDATE` i ruta de recuperació 503 no canvien. El curs continua sent únic per grup WEB; la UC-130 multi-curs/Intranet segueix a #1301.

### Regressions afegides

- El runner pur PHP `uc118_group_current_price_guard_test.php` afegeix quatre casos: ID de tarifa igual, ID diferent amb euros idèntics, absència d'ID en una proposta nova i tipus no vàlid. 
- `uc118_group_current_price_reader_fake_db.php` prova que el lector retorna `priceId` de l'edició seleccionada i que dues edicions amb imports idèntics però `ID_PREU` diferents no comparteixen identitat comercial.
- El contracte CJS comprova la seqüència del resum abans de serialitzar la proposta, la doble comprovació `assertSamePriceId` del POST, la inclusió de l'ID al hash nou i l'ús limitat del hash llegat com a recuperació read-only.
- **Prova executada en aquest lot:** el **codi exacte del contracte CJS** del repositori s'ha executat en V8 amb adaptadors de només lectura que subministren els **blobs exactes de GitHub** i emulen `node:fs`, `node:path` i les assercions estrictes: després de corregir un patró massa rígid del test, **91/91 assercions PASS** (execució de contracte estructural en V8, **NO Node CLI**, no PHP, no MySQL ni E2E). La primera execució va fallar a l'assercció de la sintaxi del bloqueig SQL i el patró de prova es va corregir; **no s'ha canviat la semàntica SQL per satisfer el test**.
- **NO EXECUTAT en aquest HEAD:** `php -l` de guard/monòlit/runner, execució nativa dels tests PHP actualitzats, prova Node en checkout local real, MySQL 8 concurrent, HTTP/SMTP, sessió serialitzada amb diferents edicions, Redsys/PAY/SIF i desplegament.

**PENDENT:** validació WEB-DEV amb curs que tingui dues edicions i `ID_PREU` diferents; resultat d'acceptar nova tarifa al resum i de repetir una alta ja COMMITTED anterior al canvi de desplegament. `descomptes_grup.CURS/MES` continua pendent d'inspecció de dades, sense inventar cap política de prioritat transversal. A més, cal acreditar serialització dels **escriptors** de tarifes i la política de reintents post-SMTP, no només els `SELECT ... FOR UPDATE` del lector. **NO MERGE, NO FTP, NO DDL, NO FLAGS NI DEPLOY.**


## 13. Invalidació obligatòria de l'oferta quan canvia el grup — continuació UC-118

**Defecte real anterior:** `afegirDadesAlumne()` incorporava qualsevol participant directament al `dadesGrup` serialitzat de la sessió sense invalidar `groupQuotedPriceId`, preus o dades que s'havien mostrat al resum. Afegir una persona dins del mateix tram de descompte podia deixar **mateix preu unitari i mateixa tarifa**, però canviar membres i total sense una nova acceptació expressa. Igualment el retorn a la pantalla de dades de contacte podia modificar les dades del responsable després d'haver generat el resum. El client també actualitzava `dadesGrup[numAlumnesGrup]` **abans de confirmar l'OK del POST de membre**, deixant possible discrepància local/servidor en errors o timeouts.

### Implementació efectiva a la PR #1287

1. `web/DescompteGrup.php::afegirDadesAlumne` rebutja un nou membre quan el grup ja és `groupEnrollmentCommitted`, un document en blanc i una **identitat de document duplicada dins de la sessió** (comparació case-insensitive i trim), abans de modificar l'array. Després d'incorporar un membre nou, buida `groupQuotedPriceId` i `groupQuotedSnapshotHash`, obligant a obtenir un resum nou. El mateix ocorre quan es torna a entrar a `mostraFormulariDadesCursIGrup` per modificar responsable/curs, i en seleccionar un nou curs a `mostraFormulariInscripcionsGrup`.
2. `groupQuoteFingerprint` calcula una empremta SHA-256 de la composició `dadesGrup`, el contacte, el curs, edició, dates, origen, categoria de tarifa, preu base i trams. En construir el resum vigent, l'objecte desa `groupQuotedSnapshotHash` **després de validar l'edició i preus**. No transmet l'empremta ni els documents al navegador.
3. Al `enviarDades` el fingerprint es calcula a l'entrada **abans de normalitzar els objectes Text**; després de consultar si un `REQUEST_KEY` ja té una alta **COMMITTED** (replay retornat sense efectes), qualsevol alta **nova** necessita que el fingerprint actual coincideixi exactament amb el del resum. Si no, `DomainException('UC118_GROUP_QUOTE_CHANGED')` → **HTTP 409** pre-IDPAG/SMTP/INSERT. El control del `ID_PREU` i les revalidacions de tarifes posteriors, inclosa la lectura transaccional `FOR UPDATE`, continuen vigents.
4. `web/ajax/afegirAlumne_desompteGrup.php` retorna **409** per grup ja confirmat/document duplicat, **422** per document buit i 503 per error inesperat, sense exposar PII o SQL. El contracte d'escriptura segueix POST + CSRF i guarda l'objecte a sessió només després d'afegir correctament el participant.
5. `mostrarDescompteGrup.min.js` mou l'actualització local de `dadesGrup[numAlumnesGrup]` i l'increment del recompte **al callback de resposta `OK`**. En error 409/422 avisa i no introdueix un alumne fictici en memòria; en error/timeout de resultat incert avisa de revisar el grup **sense repetir automàticament el POST**.
6. **Proves/regressió:** el runner PHP sense BD `web/tests/uc118_group_minimum_no_db.php` incorpora cinc proves més d'alta: invalidació de proposta, DNI repetit, DNI absent, addició bloquejada després de COMMIT i canvi de fingerprint en variar participants. No modifica el mínim de tres participants.

### Evidència d'execució real, delimitada

- S'ha executat el **contracte CJS de font exacte** `web/tests/uc118_group_locked_price_wiring_test.cjs` en un entorn V8 amb adapters de fitxers/asserccions estrictes, alimentat pels **blobs actuals de GitHub**: **113/113 assercions PASS**. S'han comprovat ordre de replay vs validació de l'oferta i IDPAG, guard de document duplicat abans d'append, invalidació de la proposta després de l'append, 409/422, i actualització JS només després de l'ACK de servidor.
- **NO EXECUTAT en aquest HEAD:** PHP natiu dels nous tests, `php -l web/DescompteGrup.php`, tests Node CJS en Node CLI, HTTP/CSRF amb sessió, concurrència de dues connexions MySQL8, SMTP/REDSYS i E2E WEB→PAY/SIF. Les 51 assercions PHP d'un SHA anterior són històriques, no certificació del nou HEAD.

### Riscos conservats

- La deduplicació de documents dins de la sessió no substitueix la UC-107, la comprovació contra inscripcions ja persistides ni validació documental real. Dues persones diferents amb el mateix correu continuen admeses; no se'n dedueix identitat.
- En un timeout després que el servidor hagi actualitzat la sessió, la còpia local del navegador pot quedar incompleta; la UI indica revisar el grup, però **falta un lector de reconciliació explícit del recompte server-side** per recuperar-se sense tornar a enviar. Això queda pendent de disseny/validació i no es declara resolt amb la millora del callback.
- `groupQuoteFingerprint` acredita la composició revisada dins de l'objecte de sessió, no és un snapshot fiscal immutable ni bloqueja phantoms dels editors de tarifes. La versió real de la transacció/TPV i les proteccions SIF pertanyen a les UC-016/112/088.

**Estat:** correccions al codi WEB publicades en la PR #1287, **NO integrades ni desplegades**, amb contracte estructural 113/113 PASS i validació PHP/BD/entorn pendent. UC-130 queda exclusivament a la seva PR i xat.


## 14. Recuperació del recompte després d'un POST de participant amb resultat incert

**Correcció del pendent de §13, encara sense certificació HTTP:** anteriorment `mostraFormulariDadesCursIGrup($codi, $numAlumnes, ...)` mostrava el nombre de persones rebut per GET del navegador i el JS conservava només el seu comptador local. Si el POST d'afegir una persona persistia en la sessió però el navegador perdia la resposta, el client podia quedar endarrerit, sense una recuperació segura de la composició real.

### Implementació en PR #1287

- `web/DescompteGrup.php::mostraFormulariDadesCursIGrup` **ignora `numAlumnes` del GET** per al recompte presentat i substitueix el valor pel `count($this->dadesGrup)` de l'objecte de sessió. El llistat de persones ja era server-side i continua així.
- `mostrarDescompteGrup.min.js` consulta `#num-alumnes` de la pàgina retornada, valida que sigui enter segur no negatiu i reconstrueix `numAlumnesGrup` i la longitud de la llista local. El navegador només utilitza `dadesGrup` per saber si hi ha almenys 3 membres; les dades personals continuen a la sessió i a la taula del formulari, no s'envia cap nou JSON de PII.
- Quan `afegirAlumne.fail` no pot confirmar el resultat, la UI torna a cridar **`mostrarPagina()` de l'etapa 4, que fa un GET de renderització del formulari**, mai repeteix el POST d'alta, i mostra un avís perquè es revisi la llista.
- L'existència d'aquesta recuperació **NO** demostra la distribució exactament-una-vegada de transport ni substitueix la deduplicació per document i la idempotència d'alta final.

**Precisió important:** el GET existent `ajax/mostra_dades_curs_i_grup.php` **no és estrictament read-only de sessió**: reconstrueix dades de contacte i torna a desar l'objecte del grup, invalidant la proposta comercial anterior. No emet factura, IDPAG, SMTP ni alta a la BD, però l'actualització de la sessió s'haurà de validar amb navegació real. No anunciar una nova API purament de consulta.

### Evidència

- **PASS 120/120** assercions del contracte estructural CJS exacte del repositori executat en V8 sobre blobs GitHub amb adaptadors de fitxer read-only. Les últimes 7 comproven que el recompte server-side precedeix l'HTML, que el client reconcilia els comptadors després de llegir la resposta, i que l'error de participant pot recuperar-se amb el GET de la pantalla sense `$.ajax` nou de tipus POST.
- **NO EXECUTAT** en el nou HEAD: Node CLI real, PHP natiu/lint del monòlit, servidor HTTP amb sessions reals, simulació d'ACK perdut, prova MySQL8, FTP, SMTP o PAY/SIF.
- Continua pendent verificar que el GET de recuperació de la pàgina 4 preservi les seleccions d'edició/contingut quan es produeixen errors de xarxa i que no reapliqui cap proposta comercial anterior. El codi ja invalida la proposta en entrar de nou a la pàgina d'edició, però falta prova integrada.

**Estat:** reconciliació del recompte mitjançant la vista de sessió implementada en PR #1287; contracte font executat 120 PASS; **no declarada verificada en entorn**.


## 15. Confirmació explícita de l'oferta en dues peticions GET→POST (25/10/2026)

**IMPLEMENTAT EN BRANCA DRAFT #1287; NO A MAIN, NO-GO FISCAL.** La pantalla de resum WEB d'un sol curs i edició ara presenta una casella de confirmació d'imports i participants, desmarcada inicialment. El seu endpoint GET genera una prova aleatòria de presentació, exposa al navegador només el token (amb CSRF separat) i desa a la sessió únicament el SHA-256 del token, empremta comercial, hash de sessió i instant de visualització. El POST d'alta exigeix expressament la casella confirmada i el mateix token amb vigència màxima de 900 segons, juntament amb la mateixa sessió i empremta; rebutja amb HTTP 409 abans d'invocar `enviarDades` quan no hi ha GET previ o qualsevol prova no concorda.

La proposta està vinculada a `DescompteGrup::obtenirEmpremtaOfertaGrup()`: dades del responsable, membres, curs/edició, tarifa identificada per `ID_PREU`, trams/base/preu i selecció `grup` o `centre-escolar`. Aquesta darrera selecció està validada en GET i no pot canviar-se al POST sense nova visualització. L'empremta de l'oferta es manté **diferent del `PAYLOAD_SHA256` final d'idempotència**, que només es forma en el POST i també conté comentaris i mailing: no es fabrica cap demostració retrospectiva de l'oferta amb un hash que no existia al GET.

**Canals i fitxers:** `web/inc/Uc118GroupPresentedQuoteGate.php` (regla pura), `web/DescompteGrup.php` (empremta i UI de confirmació), `web/ajax/mostrar_resum_dades_descompte_grup.php` (presentació GET), `web/ajax/enviaDades_DescompteGrup.php` (verificació POST abans de qualsevol efecte de l'alta), `web/js1619773569/mostrarDescompteGrup.min.js` (casella i token), `web/tests/uc118_group_presented_quote_gate_pure.php` (regressió), `web/tests/uc118_group_locked_price_wiring_test.cjs` (asserts estructurals ampliats).

**Evidència real i límits:** `php -l` dels dos fitxers PHP independents i `php web/tests/uc118_group_presented_quote_gate_pure.php` executats amb PHP 8.4.24: **14/14 PASS, 0 FAIL**, comparats amb `git hash-object` dels dos blobs idèntics publicats a GitHub. Onze controls estructurals sobre els blobs exactes del GET, POST, classe, JS i gate: **11/11 PASS**. El runner Node ampliat i el lint del monòlit PHP **no s'han executat** sobre un checkout complet; tampoc HTTP real, CSRF amb navegadors, MySQL8, SMTP, Redsys, PAY/SIF/AEAT, concurrència, migracions, ni desplegament.

**Límits necessaris per completar UC-118/091/016:** aquest gate no substitueix l'HMAC de `Uc091GroupQuotePresentationGate` en PR #1291, la custòdia irreversible en el COMMIT comercial, els locks sobre tarifes i participants, ni la comprovació fiscal SIF sota saldo bloquejat abans de `DS_ORDER` (owners #1291/#1099/#976). Cal integrar els contractes sense crear un token d'acceptació només al POST i sense duplicar els escriptors. No s'ha fet merge, DDL, FTP, flags ni desplegament. UC-130 d'Intranet és independent.

**Enduriment posterior en el mateix HEAD (25/10):** `DescompteGrup::enviarDades` ara exigeix el quart paràmetre `$uc118PresentedQuoteVerified === true` abans d'obrir la BD, reservar `IDPAG`, activar SMTP o fer inserts; l'endpoint només passa `true` després de validar el token GET, CSRF, checkbox i sessió. Una crida directa amb la signatura legacy de tres paràmetres es denega quan arriba al guard, sense saltar-se la recuperació d'errors anteriors al control. El test de contracte CJS inclou dues comprovacions més, **preparat però no executat en Node CLI**. Inspecció estructural específica nova sobre els blobs GitHub: **14/14 PASS**; aquest resultat no equival a PHP lint, HTTP ni E2E.


## 16. Escapament HTML de les pantalles de participants i del resum — 26/10/2026

**Detectat i corregit en PR #1287 (branca, no `main`).** Els camps lliures del responsable i dels participants es concatenaven sense escapar als atributs HTML `value` i a les cel·les de la llista, tant a `mostraFormulariDadesCursIGrup` (pantalla 4 / recuperació d'un POST incert) com a `mostraResumDades` (pantalla 5 / consentiment). Això podia interpretar text aportat al formulari com a HTML en el navegador; la confirmació de l'oferta no s'ha de presentar sobre un resum manipulable.

### Abast del fix

- Nou `web/inc/Uc118GroupSummaryHtml.php`: `htmlspecialchars` amb `ENT_QUOTES | ENT_SUBSTITUTE` en UTF-8, per a representació exclusiva; rebutja arrays i objectes no convertibles en text. No normalitza DNI, preus ni dades persistides.
- `web/DescompteGrup.php`: els **11 usos de dades de contacte** del resum es renderitzen des d'una còpia HTML escapada. També s'escapen nom del curs i cel·les de participants al resum i a la pantalla 4 de recuperació. L'HTML de la interfície i `alertaInscripcio()` continuen separats; aquest fix no acredita auditoria de totes les altres plantilles.
- L'escapament s'aplica **després** de `groupQuoteFingerprint()`; `groupQuotedSnapshotHash`, sessió, preus, `PAYLOAD_SHA256`, `IDPAG`, SMTP, inserts i cobrament queden sense modificacions.
- Nous tests `web/tests/uc118_group_summary_html_escaping_pure.php` (casos hostils d'atribut, script, cometes, accents, ampersand, nuls i tipus invàlids) i `web/tests/uc118_group_html_rendering_wiring_test.cjs` (contracte estructural de les dues pantalles).

### Evidència i límits

- **PHP 8.4.24 executat, 11 PASS / 0 FAIL**: helper i test reproduïts localment, amb `php -l` PASS i comparació de `git hash-object` amb els blobs GitHub **`e26ff5498a63f1247cdc44cc52fc17e319d28730`** (helper) i **`ee39e6c9b274ba0da1bf1c98fe172c500857f4bb`** (test).
- **13/13 comprovacions estructurals PASS** en una inspecció read-only del blob real del monòlit `c545f738f970901685125f2a3d51c92ec001260d`. Aquest control no és execució PHP del monòlit.
- El runner Node de cablejat ha quedat publicat, **no executat al checkout complet**. `php -l web/DescompteGrup.php`, navegació HTTP/session real, verificació de renderitzat en browser i E2E continuen **PENDENTS**.
- **Dependència de release:** incorporar el helper nou a l'inventari/manifest WEB del tall de deploy quan es prepari la integració, sense tocar ara el manifest dels fronts #976/#1099 que avancen en paral·lel.
- **Resta pendent** el contracte durador UC-091 i la verificació comercial/fiscal de UC-016 abans de `DS_ORDER`; la correcció d'XSS no els substitueix.

**Estat:** correcció tècnica en branca DRAFT, no merge, no FTP, no DDL, no flags ni desplegament. No es declara UC-118 completada.
