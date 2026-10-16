# UC-117 — Revalidació de `main`, recorregut i bypass del camí de compatibilitat (16/10/2026)

**Estat:** UC-117 **PARCIAL / NO-GO funcional**. Aquesta és una revalidació nova dels blobs de `main`; **SUPERADA PARCIALMENT PER aquest tall** la fotografia d'integració dels documents 01, 04 i 05, que es conserven com a evidència històrica. No representa merge, desplegament, DDL ni flags.

## 1. Fonts i SHA fixats

- `main` revisat i reconsultat: **`d86dbe48e24dc3156296b071f99cc0354ad4f418`**. És un tall, no l'afirmació que aquest sigui el desplegament actual.
- `AGENTS.md` blob `c30d3d58bd74c7b2ffb4e474b734f8ab41eab9c3`; protocol de decisions `cbaed7b42c4f4134b3d9ecce75b8af2ecc1c63da`; registre canònic `384772e83d6d31df6d1cf3aa6fd5d7869bb4df0f`.
- Consultats README arrel, documentació i WEB; fitxa funcional UC-117 i UML **històrics pendents de revalidació**; precedents #943 i #957; fronts #953, #963, #967, #978, #976, #900 i UC-106/107. La F-117 de PACK/UC-015 **no** és aquest cas d'ús.
- #943 és el lot propi de proves i documentació; el codi del preview de trobades continua en **[#953](https://github.com/orgmeriemprismacat-del/verifactu/pull/953)**; el claim transaccional en **[#967](https://github.com/orgmeriemprismacat-del/verifactu/pull/967)**; el writer/temporal en **[#978](https://github.com/orgmeriemprismacat-del/verifactu/pull/978)**; el JS d'UC-020 també es comparteix amb **[#963](https://github.com/orgmeriemprismacat-del/verifactu/pull/963)**. No són codi de main pel fet d'estar en PR.
- #957 està **CLOSED / UNMERGED** en consultar-la, però els **blobs concrets** de preview personal i tres tests ja són **idèntics a main**: no reimportar ni atribuir-ne la integració a un merge inexistent. El JS de main és posterior/divergent i té POST; no copiar la versió antiga de #957.

## 2. Recorregut real que es pot seguir estàticament

1. `web/pagina_inscripcions.php` carrega `mostrarInscripcions.min.js?ver=pay-5-uc107-aead-fragment`. El JS consulta GET `ajax/obtenirCodisPromo.php?codi=...` per promocions de `trobades`, i POST `ajax/obtenirDadesPromo.php` amb `promo,codi,hores,edicio,document` per codis personals. **Previsualitzar no autoritza ni consumeix cap codi**.
2. La consulta personal de main exigeix POST, valida el format i la cardinalitat exacta d'una fila, llegeix `promocions` i calcula `VALID_NOW` a MySQL amb `CURRENT_TIMESTAMP`. `PersonalPromotionPreview::render` rebutja titular, curs, hores, edició, ús, acumulació, mode, percentatge i veredicte temporal incompatibles. La resposta té onze camps i **el quart (DNI) buit**. Les entrades no vàlides donen resposta neutra; error de consulta HTTP 500 amb `0`. El document aportat és **declaratiu; no autentica identitat**. No s'ha qualificat anti-enumeració, taxa ni logs.
3. La consulta de `trobades` a main fa `CURS_DESCOMPTE LIKE ?` amb prefix `codi|%` i concatena comes abans de descartar ofertes expirades: pot confondre abasts i produir fragments buits. L'endpoint/helper/test corregits existeixen a #953, **no a main** en aquest SHA. Els codis de trobades són reutilitzables, no `UNIQUE.USED`.
4. POST `web/ajax/enviarInscripcio.php`: el writer actual incorpora mutex acadèmic/rebut UC-107, journal UC-106 i barrera d'entorn DEV per correus. Si `CourseRegistrationDevActivation::pricingFromEnvironment()` és TRUE, `CourseRegistrationPriceGuard` i `CourseRegistrationPromotionGuard` recalculen servidor, titular, abast i preu. El bridge fiscal promocional no confirmat retorna 409. `claimUnique()` marca `USED=1` i el snapshot `course_enrollment_pricing_snapshot` es desa dins la transacció WEB de matrícula/IDPAG/rebut, amb rollback quan falla. El correu **intern de recuperació anterior a l'INSERT** està expressament previst per la decisió vigent: no traslladar tots els SMTP com si fossin un defecte.
5. **Defecte condicional addicional si el pricing autoritatiu és FALSE:** el bloc `else` reusa `preuCar` i `preuDescompte` del navegador; només tracta promoció dins del rebuig de `tipusDescompte=1`. Amb tipus 0 + `promocioAplicada` o `promocioATrobadaplicada` no buits no força cap validació/claim/snapshot i pot arribar a reservar IDPAG, SMTP i INSERT amb import no acreditat. El candidat #978, fins al writer blob `afe03c12a5557740f4ddc6cf031fed64441282cc`, afegeix rebuig per `tipusDescompte=11..99`, però **no cobreix aquesta variant tipus 0**. És **risc de camí executable, no evidència d'explotació al hosting**. Defecte comunicat al **front propietari #978**: [comentari amb regressió](https://github.com/orgmeriemprismacat-del/verifactu/pull/978#issuecomment-6217383765). No tocar el writer aquí.
6. A `main`, `claimUnique()` condiciona l'`UPDATE USED=1` per ID/codi/estat i temps, però **no rellegeix amb `SELECT ... FOR UPDATE` la resta de la regla abans del claim**. Un canvi comercial entre `fromUnique()` i `claimUnique()` podria passar amb preu calculat sobre regla antiga. #967 en té fingerprint/relectura, pendent d'integració i MySQL.
7. PAY/SIF: `LegacyCourseSnapshotRepository` llegeix la prova immutable `course_enrollment_pricing_snapshot` només sota `SIF_COURSE_PROMOTIONAL_SNAPSHOT_READ_ENABLED=1`, valida IDPAG, `A_PAGAR` i `BASE - DISCOUNT = NET`, sense rellegir `promocions`. `LegacyCourseInvoicePayloadBuilder` té construcció de reducció fiscal diferenciada. **No s'han executat emissió, retorn Redsys, PDF/QR ni AEAT** en aquest lot.
8. Recuperació: UC-106 manté matrícula impagada i UC-107 tracta replay sota capacitat. Ni Redsys KO/TTL ni matrícula pendent autoritzen `USED=0` automàtic. GIFT (valor prepagat), NOVICE/JASOM (saldo després de conciliació) i promocions temporals són famílies amb regles i persistències específiques, **no un gestor universal provat**. Cicle genèric d'emissió/reserva/consum/expiració/anul·lació/reversió amb events append-only, idempotència i outbox **no acreditat** com a recorregut complet.

## 3. Procedència dels fitxers (blobs Git, no hashes de producció)

| Fitxer | Main d86d | codi-drive/web-actual | original/web | Classificació / propietari |
| --- | --- | --- | --- | --- |
| `web/ajax/obtenirDadesPromo.php` | `38688a5f` | `be54e211` | `be54e211` | **ADAPTAT, INTEGRAT**; POST privat i `VALID_NOW`, mateix blob a #957 |
| `web/inc/PersonalPromotionPreview.php` | `4920c1e7` | Sense equivalent | Sense equivalent | **JA CONSOLIDAT**; parser fail-closed |
| `web/ajax/obtenirCodisPromo.php` | `ef1bca7b` | `89a77887` | `89a77887` | **ADAPTAT PARCIALMENT**, correcció pendent #953 |
| `web/inc/MeetingPromotionPreview.php` | **Absent** | Sense equivalent | Sense equivalent | **PENDENT DE PROMOCIÓ** des de #953 |
| `web/ajax/enviarInscripcio.php` | `1ed5040a` | `8bbb14c7` | `2c730d91` | **ADAPTAT/JA CONSOLIDAT PARCIALMENT**, bypass pendent front #978 |
| `web/js1619773569/mostrarInscripcions.min.js` | `c10503f1` | `b425a4bf` | `73368bf3` | **ADAPTAT/INTEGRAT** amb POST i UC-107; compartit #963, no sobreescriure |
| `web/pagina_inscripcions.php` | `5a2465e8` | `73ed6351` | `73ed6351` | **ADAPTAT/INTEGRAT**, versió de caché UC-107 actual |
| `web/inc/CourseRegistrationPromotionGuard.php` | `1fde33b9` | Sense equivalent | Sense equivalent | **CANÒNIC PARCIAL**, relectura sota lock pendent #967 |
| `sif/src/Repository/LegacyCourseSnapshotRepository.php` | `faaace01` | Sense equivalent | Sense equivalent | **CANÒNIC PARCIAL**, lector temporal en #978 |
| `sif/config/pay-domain-deployment.json` | `c1d4e4d2` | Sense equivalent | Sense equivalent | **ADAPTAT**, inclou helper personal; manca Meeting perquè #953 no és a main; manifest compartit #967/#976 |

Les diferències respecte d'`original` **no són regressions per definició**. No restaurar GET que revela DNI, enviaments fiscals legacy, campanyes amb escritures antigues, secrets ni biblioteques senceres. La fitxa i UML de `documentacio-pendent-validacio` es conserven sense promoció cega.

## 4. Proves del tall actual vs evidència anterior

**COMPROVACIÓ ESTÀTICA EXECUTADA SOBRE BLOBS MAIN:** 15 condicions inspeccionades amb les fonts reals: **11 PASS ESTÀTIC / 4 GAP ESTÀTIC**. PASS: POST, temps decidit en SQL, fila única, DNI buit, parser estricte, JS POST+context, cache bust, helper personal al manifest, UPDATE condicional, lector SIF amb gate/IDPAG/preu. GAP: helper de trobades no integrat al manifest, `LIKE` imprecís, manca de relectura `FOR UPDATE` del claim i bypass promocional en pricing OFF. **No són 11 proves PHP ni E2E**.

El test afegit `web/tests/uc117_promo_pricing_off_static_contract_test.cjs` és un **gate de regressió estàtic deliberadament VERMELL** fins que el propietari del writer asseguri el rebuig d'ambdues classes de codi abans d'IDPAG. No s'afegeix com a CI global, perquè #943 és una PR documental i el fitxer executable s'ha de reconciliar amb la branca del writer abans del merge.

**EVIDÈNCIA HISTÒRICA, NO reexecutada en aquest tall:** els dossiers 04/05 documenten `13 PASS / 7 FAIL` del guard main amb mysqli simulat, `20/20` del candidat #967, 15 comprovacions de lector congelat, 27 proves pures i 8 subprocessos de preview personal a #957, 10 proves pures de trobades a #953, i reparació de dos helpers al manifest candidata #967. Aquestes són execucions locals en els talls i blobs **allí identificats**, no una execució PHP/MySQL del `main` d86d. Les fallades CI amb `steps=[]` del tall històric no demostren una regressió de l'aplicació.

**NO EXECUTAT en aquest tall:** PHP CLI natiu del checkout actual, MySQL 8/InnoDB dues sessions, connexió real, HTTP/browser, rate limit, SMTP, Redsys KO/retorn, factura/PDF/QR/AEAT, generació física de release, DEV/PRE i E2E; proves compartides UC-107 ajornades fins al final del desenvolupament. No s'han fet migracions, dades de prova a BD real, flags, deploy ni FTP.

## 5. Requisits per continuar i límits no substituïbles per un informe

**Codi en altres fronts:** #953 corregir GET de trobades i empaquetat; #967 revalidar amb lock/fingerprint i reconciliar manifest amb #976; #978 blindar el fallback de promoció quan pricing OFF, preservar correus i snapshot temporal; #963 preservar fallback AP i JS actual. No crear implementacions competidores. Comprovar que el paquet WEB/PAY final inclou els helpers presents a la mateixa integració i que tots els flags continuen OFF fins a l'autorització separada.

**Regla pendent d'aprovació per família:** un codi `UNIQUE` actualment es marca usat al commit de matrícula, no quan es confirma cobrament. Una reserva fins a pagament amb recuperació posterior seria una regla diferent que exigeix estat durable, TTL i idempotència. Cal decidir explícitament titularitat/transferència, acumulació, zero net, cancel·lació i restitució; cap TPV KO, `USED=1` històric o caducitat d'intent autoritza reobertura silenciosa. Separar regal prepagat i saldo JASOM dels descomptes comercials; validar el detall fiscal abans d'emissió.

**Configuració i verificació diferides:** preflight read-only de motors InnoDB, claus/índex de `promocions.CODI_DESCOMPTE`, taula i contingut de snapshots, TIME_ZONE SQL, compatibilitat `web-dev.prisma.cat`→`pay-dev.prisma.cat`, flags dels dos costats, mock/sink correus, i prova de dos titulars i dos processos contra esquema descartable. No presumir que el DDL històric és l'estat actual de WEB-DEV: els dumps posteriors poden diferir.

**Conclusió:** el preview personal està en el codi canònic; `trobades`, revalidació de claim i blindatge del fallback continuen com a dependències de codi, i la gestió universal continua pendent de regla i implementació. Documentació revisada no és implementació UC-117 acabada. Sense merge/desplegament/activació.