# Revalidació del diagnòstic de coherència · 16/10/2026, main 16e9b300

> **Estat del nou lot: implementat només a la PR #956, no fusionat ni desplegat.** Es preserven més avall els talls històrics. No considerar 21 proves pures com a prova MySQL/Redsys ni com un GO de la UC-020d.

## Defectes corregits en aquest increment

1. **Snapshot únic orfe:** la consulta anterior partia de `promocions` i no podia veure un `course_enrollment_pricing_snapshot` de tipus `UNIQUE` amb `PROMOTION_REF_ID=NULL` o apuntant a una promoció absent. Un segon SELECT sobre snapshots (LEFT JOIN de promotors) en compta els casos sense dades personals; els snapshots `MEETING` no es consideren orfes de promoció d'ús únic.
2. **Codi duplicat:** un tercer SELECT agrupa `promocions.CODI_DESCOMPTE` (mateixa semàntica de comparació que la col·lació de la BD) i compta grups duplicats. Aquesta situació és rellevant perquè el validador de checkout rebutja qualsevol codi que no retorni exactament una fila.
3. **Mètriques invàlides:** `CoursePromotionClaimAudit::summarizeIntegrity` rebutja resultats absents, nuls o negatius en comptes de declarar una integritat correcta fictícia.

Els dos comptadors es mostren sota `global_integrity.counts` i una bandera independent `global_integrity.requires_review`. **Mai es retorna el codi, titular, IDPAG, DNI o identificador de matrícula.** L'script segueix exigint `--read-only`, un entorn WEB no productiu i `START TRANSACTION READ ONLY`; no s'ha canviat cap DDL ni s'ha afegit cap UPDATE/DELETE.

## Evidència del lot (separar graus)

| Comprovació | Estat |
| --- | --- |
| PHP 8.4 `php -l` als tres PHP del diagnòstic | **PASS** |
| `php web/tests/run-uc020d-claim-audit-pure.php` | **21/21 PASS** (abans 16) |
| Tres SELECT extrets literalment del script, dades sintètiques SQLite en memòria | **PASS**: 2 snapshots UNIQUE orfes, 1 grup de codis duplicats, exclusió de MEETING |
| Coincidència de `git hash-object` dels PHP locals amb blobs publicats a la PR | **PASS**: policy `a05a348830bf186e01ba5294537f2193bb1cc82b`, script `105e1111aa326dc79d8734b371bc61e6af71c5d9`, test `ec31848a256d1366939d2a8a0fc4a50404503e60` |
| Execució del script amb MySQL 8 o dades WEB-DEV/PRE | **NO EXECUTAT** |
| Concurrència / flags / WEB-PAY-SIF / Redsys / facturació i notificacions | **NO EXECUTAT** |

**Regles preservades:** una matrícula sense pagament no caduca automàticament (decisió UC-106 al seu front); `USED=1` o `PAGAMENT>0` WEB no acrediten cobrament SIF. Els casos `REVIEW` indiquen investigació, **no autorització per alliberar un codi ni escriure a la BD**.

**Dependències sense duplicar:** #957 és el front de preview privat; #900 és el front de `web/ajax/enviarInscripcio.php`; #933/UC-106 tracta matrícula persistent; #939 tracta integració. No s'ha tocat cap d'aquests fitxers. La PR #956 segueix parcial i en draft.

---

## Ampliació de verificació del diagnòstic · 16/10/2026

- **PASS**: SQL del diagnòstic extret del fitxer publicat, comprovat amb sis files sintètiques en SQLite en memòria (agrupació, claim sense snapshot, impagat, pagament legacy positiu, discrepància IDPAG, dos snapshots). Això acredita la semàntica de SELECT en SQLite, **no** una execució MySQL 8 ni entorn WEB.
- **CI no concloent**: en HEAD 7cb7ce4f2c80e316dc6130a598b51a4005b52060, els quatre workflows PAY domain boundary, UC-111 integration verification, Staged web and intranet route checks i Developed channels checks consten FAILED. Els quatre jobs consultats reporten steps=[]; la lectura d'un log retorna 404 BlobNotFound. **NO EXECUTAT/NO VERIFICABLE el codi d'aquests workflows**, i no es pot atribuir el resultat a aquesta regressió.
- **NO EXECUTAT**: web/scripts/audit-course-promotion-claims.php amb MySQL real o un entorn configurat, ni les verificacions de Redsys/WEB/PAY/SIF expressament ajornades.

---
# ACTUALITZACIÓ VIGENT · UC-020d · 16/10/2026

> **SUPERADA PER PR #957 LA PART EXECUTABLE DE PREVIEW PRIVAT.**
> Les notes originals d'aquest fitxer queden conservades **com a antecedent** del primer delta de PR #956, no com a descripció del diff vigent. PR #956 retira els canvis PHP/JS del preview per no competir amb PR #957 (encara no integrada a main).
> **PR #956 conserva exclusivament diagnòstic de consum/claim read-only, tests i documents. UC-020d PARCIAL / NO-GO.**

## Nou codi efectiu d'aquesta PR (sense escriptures)

- web/inc/CoursePromotionClaimAudit.php: classifica USED, nombre de snapshots UNIQUE, inscripció, IDPAG, net i valor PAGAMENT legacy sense inferir cobrament SIF.
- web/scripts/audit-course-promotion-claims.php: script CLI que exigeix --read-only i entorn no productiu, comprova InnoDB i executa només SELECT dins START TRANSACTION READ ONLY; sortida només de recomptes sense DNI, codis ni identificadors.
- web/tests/run-uc020d-claim-audit-pure.php: regressions sintètiques de consistència, sense connexió MySQL ni dades reals.

## Proves noves i límits

- **PASS** php -l dels tres PHP nous (PHP 8.4). Blobs GitHub comparats amb els fitxers provats.
- **PASS 16/16** execució local del runner pur. Barrera CLI sense configuració: REFUSED exit 2.
- **NO EXECUTAT** MySQL DEV/PRE, SQL de diagnòstic sobre dades reals, concurrència, sandbox Redsys, callback, factura, outbox i entorn.
- USED=1 al commit de l'alta **no equival** a confirmació de pagament. PAGAMENT>0 legacy tampoc no acredita ledger SIF.
- Un claim sense snapshot pot ser històric. L'alta sense pagar **no caduca automàticament** segons DEC-UC106-2026-10-16-01 registrada al seu front. Cap diagnòstic autoritza alliberar/reutilitzar el codi.
- **PENDENT DECISIÓ** reserva, consum després de cobrar, recuperació Redsys KO, compatibilitat de codis antics amb # i visibilitat del codi al PDF.

## Separació de PRs

- **#957:** únic front responsable del preview privat de codis personals i del consumidor WEB; no assumir els seus canvis a main.
- **#953:** previsualització trobades; **#900:** enviarInscripcio.php; **#933:** inscripció pendent de pagament; **#939:** integració transversal. No modificar fitxers competidors.
- **#947:** fusionada; millora PAY, però no demostra el recorregut promocional E2E.

## Document històric preservat més avall

El registre següent descriu el tall anterior de la PR #956, inclosos els tests purs del preview que el front #957 substitueix en titularitat. **No aplicar-lo com a instrucció de merge o desplegament.**

---
# UC-020d — Aplicar codi promocional: auditoria i consolidació (16/10/2026)

> **PARCIAL / NO-GO del circuit complet.** Aquesta és una auditoria nova acotada a UC-020d i dependències. La protecció del preview està implementada només en una branca. Ni els tests purs ni la PR autoritzen merge, desplegament, migracions ni activació de flags.

## 1. Base, governança i estat de fonts

- Repositori: orgmeriemprismacat-del/verifactu. **main@ec5b776ce2a7c9146a2577744c2adc0c705aa092** (consulta 16/10/2026).
- AGENTS.md: blob c30d3d58bd74c7b2ffb4e474b734f8ab41eab9c3; protocol de decisions 00-control/01-governanca/PROTOCOL-DECISIONS-2026-10-11.md: cbaed7b42c4f4134b3d9ecce75b8af2ecc1c63da; registre 00-control/01-governanca/registre-decisions.md: 088fe59cccbf3d1bdc1db92927956c9ffb42f41dad.
- Dossier UC-020/README.md: 55b99a9cabdbfbedda6cb44044e224c9c1b25f1c. Fitxa genèrica original en documentacio-pendent-validacio/06-fitxes-funcionals/uc-020d.md: 2699462fe3db9df39c224c037d3b8637f5c8d357. UML històric 020d-aplicar-codi-promocional.md: aa2af0d549eaa6011befb1682726542d5b8820fd.
- **SUPERADA PER aquest contrast només quant a la disponibilitat de peces WEB i la privadesa del preview:** l'antic dossier descriu un servei de consum no acreditat, però el main actual ja inclou CourseRegistrationPromotionGuard::claimUnique. La seva existència **no** garanteix reserva i alliberament post-TPV. Fonts històriques intactes, no promocionades en bloc.
- Regla vigent DEC-UC014-PREU-WEB-SALDO-2026-10-14-01: WEB recalcula l'import autoritatiu; POST és només un valor a contrastar. La promoció no equival a saldo prepagat, cobrament ni emissió de factura. UC-020d és un codi de la taula promocions; diferent de trobades (UC-020c), regal/crèdit i descompte Alumne PrisMa (UC-020).

## 2. Recorregut d'entrada, persistència, errors i recuperació

1. La UI WEB InscripcioCurs.php presenta el camp promo. El JS mostrarInscripcions.min.js calcula només la previsualització i usa uc020RequestVersion per descartar AJAX obsolet.
2. **Defecte en main:** GET web/ajax/obtenirDadesPromo.php rebia el codi i tornava onze camps separats per barra vertical, amb **DNI del titular en clar** al camp 3. El JS el llegia i escrivia dades en console.log. El codi per si sol no acredita titularitat: divulgació de dades a qui coneix el codi.
3. **Canvi només en aquesta branca:** el consumidor demana el preview per POST amb promo, codi de curs, hores, edició i document; GET ara retorna 405. La política pura comprova codi, titular, vigència, curs/hores, edició, ús i acumulació abans de respondre. Els codis invàlids, d'un altre titular, usats, caducats o amb diversos registres obtenen resposta genèrica 0. La resposta vàlida conserva els onze camps però el camp 3 és buit. No s'exposa DNI ni se'n fa log al JS. Error de BD: 503 i sense detalls personals.
4. La UI que rebutja un codi executa calcularPreuSenseCodiPromo() i torna a consultar web/ajax/calcularPreu.php. La regla funcional acordada és **comprovar automàticament si té dret a Alumne PrisMa** abans de deixar la tarifa ordinària; la crida existeix però el resultat E2E no està acreditat. No s'ha de persistir una tarifa nova sense nova confirmació.
5. web/ajax/enviarInscripcio.php, **fitxer compartit amb PR #900 i no modificat aquí**, en mode de preu autoritatiu invoca CourseRegistrationPriceGuard::validate. CourseRegistrationPromotionGuard::fromUnique comprova el codi contra WEB: DNI, MES, CURS/hores, DATAI/DATAF, USED=0, ACUM=0, mode i imports. El navegador no pot imposar percentatges ni cèntims. Codi/preu obsolet o contradicció: HTTP 409, reconfirmació.
6. Amb WEB_COURSE_PROMO_FISCAL_BRIDGE_CONFIRMED=1 i l'esquema InnoDB correcte, el handler intenta una transacció que marca USED=1 amb UPDATE condicional, insereix inscripcions i congela course_enrollment_pricing_snapshot(ID_INSC, IDPAG, base, descompte, net, codi, mode i origen). Error d'INSERT/snapshot: rollback. La reserva persistent d'IDPAG i els correus anteriors tenen recuperació **separada**.
7. SIF llegeix el snapshot únicament quan SIF_COURSE_PROMOTIONAL_SNAPSHOT_READ_ENABLED=1 i valida IDPAG, A_PAGAR i aritmètica exacta. LegacyCourseInvoicePayloadBuilder pot conservar el descompte i DESC_CODI_PROMO en la línia fiscal; l'existència del builder **no prova** PAY→Redsys→callback→registre cobrament/factura→projecció WEB→notificacions. El callback i la recuperació pertanyen a UC-003/UC-014/UC-001 i requereixen prova pròpia.

**Defecte de cicle no resolt:** el main consumeix USED=1 en el moment de l'alta, abans de confirmar un cobrament. No s'ha acreditat alliberament davant Redsys KO, reintent després d'un abandonament, cancel·lació o alta sense pagament. Cal decisió comercial i recuperació idempotent, no un UPDATE legacy ad hoc.

## 3. Origen, adaptació i responsabilitat

| Fitxer | SHA inicial a main | Procedència i classificació |
| --- | --- | --- |
| web/InscripcioCurs.php | 934c1a2519255e454e3fc452279817e98f2f4ac1 | UI canònica amb camp promo; **ja consolidat** per a l'entrada |
| web/js1619773569/mostrarInscripcions.min.js | 62beec20edb7009eecb86b5b1288e2287a032c94 | codi-drive b425a4bf8b80f14f54c3796cddaea906db20aac2; original 73368bf3e290dc273754bffdccb78462ff913f42. **Adaptat en branca**, preservant races i càlculs nous |
| web/ajax/obtenirDadesPromo.php | be54e211f7f05af64d3de3232140925b7af00d61 | **Mateix blob** a codi-drive/web-actual i original/web; exposava DNI; **substituït selectivament en branca** |
| web/inc/CoursePromotionPreviewPolicy.php | absent | Política pura nova per seguretat i regressions, **en branca** |
| web/inc/CourseRegistrationPriceGuard.php | 20e5d4f3b33f444e6aeefd56aee836d1944d6025 | **Ja consolidat**; autoritat de preu servidor |
| web/inc/CourseRegistrationPromotionGuard.php | 1fde33b90f89461e355f54431c254404bd96ab40 | **Ja consolidat** com a peça de claim/snapshot, no cicle postpagament |
| web/ajax/enviarInscripcio.php | e07c92e348e414e16296e76194e1a8450722facd | codi-drive 8bbb14c764ca4e576ef5da61812e7a3775a5c970; original 2c730d9193ff36b698d341e329a8f77273e3f089. **Pendent de reconciliar amb #900**, no competim |
| web/database/migrations/2026_10_14_course_enrollment_pricing_snapshot.sql | 5e3abb9f9aefbbeea66d60768e1b7ab80ce0d9e5 | DDL **ja consolidat com a fitxer**, migració **no comprovada** |
| sif/src/Repository/LegacyCourseSnapshotRepository.php | 759ef726bd145659ccffc880d2f02915ea56491b | Lector fiscal **ja consolidat**, flag i E2E pendents |
| sif/src/Service/LegacyCourseInvoicePayloadBuilder.php | 84e74296781706bf9a029667448b5d601957c046 | Constructor fiscal **ja consolidat**, no acreditació de pagament |
| web/tests/course_registration_promotion_mysql_test.php | 362fd05490e4b36a622c36e14b98c4fd440e3b3e | Prova destructiva només per a schema disposable test; **NO EXECUTADA** |

No s'ha escrit ni a original/ ni a codi-drive/. Una diferència respecte de l'origen no significa incorrecció. Altres fitxers no contrastats individualment: **PENDENT DE DETERMINAR**, no declarats absents.

## 4. PR en paral·lel i defectes delegats

- PR **#940** (oberta): auditoria general d'UC-020/020a-d. Crea un document diferent; no es dona per integrada ni es duplica.
- PR **#943** (oberta): UC-117, ja assenyala la filtració de DNI i les decisions de cicle; no tocar la seva documentació.
- PR **#900** (oberta): modifica enviarInscripcio.php. No crear implementació competidora. **Defectes a qualificar allà:** quan el preu autoritatiu no està habilitat queda un camí legacy amb imports del navegador; comprovar que cap codi nou s'accepta sense autoritat. El claim a l'alta no té compensació post-Redsys KO demostrada. Exigir prova de fallback AP i de reintent.
- PR **#947 FUSIONADA** el 16/10/2026 (merge 94c00768ee1e04074305431adf3d19035f5b4e6d): client PAY ja incorporat al main posterior ef5b841bb1c6ae5a734bf4e6fd6fdaed95e86be1, **no prova un E2E amb promoció**. PR **#939 OBERTA**: integració d'escriptors encara en branca. Aquest main posterior incorpora 3 commits sense solapament dels sis fitxers d'aquest lot.

## 5. Proves i gates

- **PASS (PHP 8.4 local):** php -l de web/ajax/obtenirDadesPromo.php, web/inc/CoursePromotionPreviewPolicy.php i web/tests/run-uc020d-promo-preview-pure.php. Els blobs comprovats localment coincideixen amb els SHA publicats: endpoint 9cf21b23ce9e337722c2534500ea9e151d2259a0, policy 70a637b19be87337cf4ddbe3ba102b32a36d95aa, runner 5abea61353b37c198e73ca8653cd36564573d6ab.
- **PASS (18/18):** php web/tests/run-uc020d-promo-preview-pure.php; codi privat correcte, DNI absent en resposta, titular absent/diferent, equivalència de majúscules, codi públic, usat, acumulació no admesa, codi/curs/edició invàlids, dates anteriors/posteriors, data i imports malformats, patró històric no admès.
- **PASS (V8/estàtic):** el fitxer JS complet de branca compila, petició POST amb 5 camps, sense logs del DNI i amb la gestió existent de resposta obsoleta.
- **PASS (HTTP local, sense BD):** PHP 8.4 built-in server sobre el mateix endpoint publicat; GET retorna **405** + Allow: POST + resposta 0; POST incomplet retorna **400** + resposta 0; ambdós tenen Cache-Control: no-store, private i X-Content-Type-Options: nosniff. No s'ha fet cap lectura de BD.
- **NO EXECUTAT:** test MySQL de promocions: exigeix SIF_ENV=test, schema aïllat buit sif_legacy_test_priceguard*, autorització destructiva, absents aquí. Tampoc HTTP amb BD, E2E navegador, competència MySQL, configuració privada, PAY/Redsys sandbox, SMTP, PDF, AEAT ni publicació real.

## 6. Pendents no ocultables abans del tancament

1. Decidir **reserva / consum / alliberament** del codi en alta amb pagament pendent, TPV KO i cancel·lació; provar reintents i exclusió mútua sense permetre reús indegut.
2. Confirmar la forma de codis admesos. El guard canònic accepta ASCII d'1–25 caràcters, sense #; exemples antics com MACABODETITULAR#... són incompatibles. No reactivar-los sense política aprovada.
3. Decidir si el codi privat s'ha de mostrar al text fiscal: el lector SIF actual prepara “Descompte promocional + codi”. No publicar secrets comercials innecessaris.
4. Verificar preflight SQL només de lectura, motor InnoDB, taules i dades, flags WEB/PAY/SIF, tipus 11–99 si escau, i el tractament d'Alumne PrisMa després d'un codi rebutjat.
5. Provar amb entorn autoritzat inscripció + tarifa congelada + intenció + Redsys + callback idempotent + factura_linia + cobrament + projecció/notificació i errors de tots els trams. Revisar altres consumidors del GET anterior abans de desplegar.

**Tancament d'aquest lot:** resolta en branca la filtració de DNI del preview i afegits tests purs. **UC-020d continua PARCIAL, NO-GO** de punta a punta.
