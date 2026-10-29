# UC-063 · Tancament del lot de codi propi i retorn USOC

> **SUPERADA PARCIALMENT PER [19 · Journal i consolidació de fronts](19-journal-status-i-consolidacio-fronts-2026-10-16.md):** el probe posterior identifica quarantena signada absent de la projecció d'estat. No reutilitzar la frase «cap altre buit propi» per donar la UC per acabada. #998/#1001 també modifiquen el lector; correcció compartida pendent, sense variant competidora.

**Continuació expressament sol·licitada per Meriem:** «continuem fins a accabar d'implementar el cas d'ús». Base main inalterada `ac7ca979e6e9019bf425f60054038c9f60a8b6d4`; primer commit de la candidata #993 `0732fc53becad2b4bc2b0ecf4a6c0c94d943021f`. Aquest annex correspon a la seva ampliació, sense merge. [Evidència de continuació](../../05-proves-i-evidencies/UC-063/2026-10-16-continuacio-usoc.json).

**Estat precís:** nucli de creació/reús d'intencions implementat a main; pendents propis del lector CURS/USOC implementats a #993. **No s'ha identificat un altre buit de codi propi del nucli actiu en l'abast contrastat.** No equival a declarar tot WEB/PAY/SIF verificat, tots els canals acabats, ni la candidata integrada. Els fronts de canal/fiscalitat segueixen els seus propietaris i la verificació d'entorn continua ajornada.

## Buit final reproduït i implementació

`RedsysCoursePaymentIntentService::createUsocIntent()` crea `SOURCE_TYPE=USOC_ALUMNE` per a l'aportació de l'alumne en finançament d'entitat. El mateix checkout PAY valida la resposta, conserva ordre/IDPAG en `PayCourseReturnContext` i consulta l'API `course-status.php`. El lector admetia només CURS: una intenció USOC correcta retornava 404 en qualsevol estat. El callback i el dispatcher ja disposen de handler `RedsysUsocInvoiceService`; aquest canvi no els substitueix.

La regressió ampliada de 50 casos contra el primer commit de #993 dona **32 PASS / 18 FAIL**: fallen totes les variants positives USOC. Correcció d'un únic predicat del lector: fonts admeses **CURS o USOC_ALUMNE**, sempre amb DS_ORDER literal i IDPAG coincident. L'API conserva HMAC/rol i la sessió PAY conserva el seu selector privat; no s'afegeix un mode d'accés ni un paràmetre de font governat pel navegador.

L'API continua projectant només el resultat d'aquell intent. CONFIRMED acredita el job complet de la part de l'alumne, **no** que USOC hagi pagat o que el curs complet estigui liquidat. La UI canònica ja diu «Cobrament d'aquest intent confirmat» i adverteix que això no acredita tot el curs pagat ni PDF disponible.

**Exclosos amb proves:** PACK, GRUP, REGAL, USOC_ENTITAT, WITHDRAWN_COURSE_DEBT i font desconeguda → 404 abans de llegir notificació/cua. Es conserven els controls d'identitat, venciment UTC, NULL històric, CANCELLED, REVIEW, KO i el cobrament ja confirmat després del TTL. No es crea una segona intenció, una nova matrícula, cap CHARGE ni escriptura fiscal.

## Matriu final de responsabilitats i desenvolupament

| Acció UC-063 | Implementació contrastada | Situació de codi |
| --- | --- | --- |
| Autenticar preparació | APIs internes POST/HMAC/rol, actor servidor | Main; proves HTTP d'entorn pendents |
| Validar origen i dades comercials | Adaptadors de canal i lector autoritatiu; confirmació fiscal abans de TPV | Main en els trams llegits; casos especials continuen en els fronts de canal |
| Crear intenció | Servei/repositori genèrics, snapshot i contracte DS_ORDER/EUR/terminal | Main, regressions del servei complet executades |
| Recuperar col·lisió | Només MySQL 23000/1062, current read FOR UPDATE, equivalència completa | Main; PDO simulat PASS, InnoDB real ajornat |
| Reutilitzar intent vigent | Guards CURS/USOC/PACK/GRUP, snapshot i ordre original | Main; caducitat i guards revalidats a dossiers 16/17 i UC-112 |
| Rebutjar intent no reutilitzable | 409/caducitat/REVIEW; cap renovació automàtica | Main; una renovació econòmica no és responsabilitat d'UC-063 ni queda inventada |
| Signar el formulari | PAY usa ordre/import retornats; claus privades, retorn sense ordre/IDPAG en query | Main en el caller revisat; no prova d'HTTPS o banc real |
| Recuperar el resultat del mateix intent CURS/USOC | Sessió PAY i client d'estat canònics + lector corregit | Clients a main; correcció del lector en #993, 50 regressions PASS |
| Correlacionar callback signat | Firma, journal durable, lock, identitat exacta, notificació/cua | Main; límit UC-003/051/052, no reimplementat |
| Emetre/cobrar/notificar/documentar | Handlers i serveis fiscals/postcommit | Fora del nucli de creació; #962/#862 i UC de canal continuen separades |

REGAL continua aparcat; no s'activa per certificar aquesta matriu. L'assumpció escolar i els nous receptors fiscals múltiples no es donen per implementats a main perquè el creador genèric accepti un tipus o perquè existeixi una política pura.

## Consolidació del retorn: diferència respecte d'una PR no és absència

Contrast directe de **10 paths necessaris** entre main i #885@`a86de5f8436742b72bc2bca6dce276a74a80317f`:

| Peça | Resultat i classificació |
| --- | --- |
| `PayCourseReturnContext`, `PayCourseStatusClient`, AJAX, JS de retorn, retorn OK, retorn KO, mapa de rutes i manifest de dependències | **8/8 blobs idèntics**: ja consolidats en aquest tall; no tornar a promocionar-los |
| `web/SifRedsysCourseIntentClient.php` | Adaptat a main: manté el contracte estricte de #885 i afegeix error explícit si falla curl_setopt_array |
| `web/pagina_efectuar_pagament_automatic.php` | Adaptada a main: gateway guard, credencials abans de persistir, validació fiscal abans d'HTML/context i imports string escapats; no restaurar el fitxer més antic de #885 |

Els dos deltes s'han llegit i classificat; no són una equivalència de tot el PR #885. No es modifica ni es tanca #885/#874, i no es reauditen aquí els seus altres paths de canal. El contrast drive/original del dossier 17 continua vigent. El lector SIF nou no procedeix d'una còpia fiscal llegada.

## Verificació executada

PHP **8.3.6 CLI**. Fonts completes, repositoris canònics i PDO simulat; cap mètode extret, connexió real ni dades d'alumnes.

| Prova | Resultat actual |
| --- | --- |
| `run-uc063-offline.php` en UTC/Madrid/Tokyo | **36 × 3 PASS** |
| `run-uc063-expiry-probe.php` en les mateixes zones | **2 × 3 PASS** |
| `run-uc063-course-status-offline.php` ampliat, mateixes zones | **50 × 3 PASS**: 18 estats per cada font, 4 identitats negatives per font i 6 fonts excloses |
| `run-uc112-course-usoc-expiry-offline.php` existent, mateixes zones | **24 × 3 PASS**; invoca gates reals mitjançant Reflection, no el checkout comercial complet |
| `php -n web/tests/course_candidate_intent_return_contract_test.php` existent i sense modificar | **50/50 PASS**: client → sessió PHP temporal real → client d'estat, transport simulat; no és navegador ni banc |
| Total d'aquesta continuació | **386 comprovacions / 0 FAIL**, amb cobertura que se solapa entre suites |
| Lint PHP | **46 fitxers PASS**, llista exacta a l'evidència; no tot el repositori |
| MySQL/HTTP/HMAC servidor/Redsys/worker fiscal/E2E/SMTP/PDF/AEAT/hosting | **NO EXECUTAT**, ajornament preservat |

El workflow #993 executarà el mateix runner ampliat; no es crea un workflow competidor del retorn WEB ni es toca el seu test. La CI anterior `38893167092` tenia steps=null als tres jobs, **CI_BLOCKED**; consultar el nou SHA, sense traslladar aquells estats a execucions noves.

## Què queda, separat del codi propi resolt

1. **Integració:** #993 continua en branca; l'ordre «continuem» no autoritza merge. Main encara conserva el lector antic fins a integració expressament autoritzada.
2. **Documentació compartida:** #955 conserva README UC-063; ha de reflectir #875/#984/#986/#989 i aquesta ampliació. Defecte i textos de substitució ja identificats al dossier 17; no es crea un segon delta competidor.
3. **Altres implementacions:** #852/#856/#862/#962 i els fronts de canal mantenen el seu abast. La seva integració no queda assumida; no s'usen com a absència del nucli d'intenció ja existent.
4. **Verificació final:** MySQL/InnoDB dues sessions, HMAC servidor, Redsys sandbox/KO/tardà/replay, timeout i recuperació, mateixa ordre als reintents, worker i únic efecte econòmic, configuració/dades per entorn. Reutilitzar els gates i ajornaments dels dossiers 12/17 i UC-112.

**SUPERADA PER aquest annex**, exclusivament en la candidata ampliada, la frase del dossier 17 «lector només CURS, no ampliat a USOC» i el recompte de 23 casos d'aquell primer commit. Els PASS històrics, el seu SHA i els límits s'han conservat. Cap certificat global de preproducció ni de desplegament. No FTP, DDL, migracions, flags o comunicacions externes.
