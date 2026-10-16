# UC-063/22 · Identitat de notificació signada, correlació i tancament de codi del lector

> **AMPLIADA / SUPERADA PARCIALMENT PER [UC-063/23 · Validació de signatura, IDPAG i cua](23-finalitzacio-contracte-estat-curs-usoc-2026-10-17.md)** per les noves garanties tècniques i fixtures del 17/10. Les proves 27 estàtiques i 35 PHP microfixture d'aquest dossier són històriques, no s'han convertit en proves de la versió posterior. La informació de procedència es conserva íntegrament.

**Revisió 16/10/2026.** Inici d'aquest front: `main@d86dbe48e24dc3156296b071f99cc0354ad4f418`. Revalidació concurrent: `main@ee8a0c1db9c89a8e9158818d86420eb4440926a1`, que conserva idèntics els blobs de producció UC-063 abans del delta. **Branca única:** `audit/uc063-status-request-identity-20261016`, PR **#1019**; sense merge/desplegament/FTP/DDL/flags ni escriptures econòmiques.

Aquest dossier **amplia i SUPERA PARCIALMENT el límit de codi diagnosticat a [21](21-reauditoria-postmerge-dsorder-status-2026-10-16.md)**. Conserva intactes els dossiers 01–20 i la seva evidència històrica. El README UC-063 pertany a **#955**; se n'ha informat la PR propietària, no es crea un canvi documental competidor.

## 1. Contracte funcional revisat (sense nova decisió fiscal)

Una intenció CURS/USOC_ALUMNE pot existir i continuar pendent sense pagament. Només el callback signat, la seva custòdia, el journal i el job autoritatiu permeten projectar un estat. Una notificació retornada per MySQL no és necessàriament la mateixa notificació **literal** quan la col·lació fa iguals majúscules/minúscules. El lector havia validat exactament el `redsys_payment_intent.DS_ORDER`, però no `redsys_notifications.DS_ORDER`. El repositori de notificacions utilitza `WHERE DS_ORDER = ?` i, en una col·lació permissiva, podia retornar una notificació amb caixa diferent. Amb un job PROCESSED antic, l'estat podia arribar a `CONFIRMED` si el journal no existia (rebuts històrics), sense comprovar de nou la identitat de la notificació. **Defecte demostrable estàticament i amb contrafactuals; no s'afirma explotació o cobrament real al hosting.**

El lector ara verifica, **després de la comprovació mínima del journal** i abans d'accedir al job:
1. `DS_ORDER` de la notificació és cadena i coincideix byte a byte (`hash_equals`) amb la petició/intent.
2. `IDPAG` del rebut, quan existeix i no és `NULL`, és enter positiu o cadena decimal canònica i coincideix sense conversions destructives amb l'`IDPAG` de la intenció. `NULL` històric es respecta; no inventem un pagador.
3. Qualsevol desajust retorna `REVIEW`, amb `queue_status`, `uuid_factura` i `uuid_payment` nuls, **sense consultar la cua aliena**. La BD, el journal i la notificació es mantenen intactes. Fallada SQL, taula absent o permisos insuficients continuen propagant l'error i mai no es converteixen en `PENDING`/èxit.
4. El retorn `REJECTED` per KO coherent, `PROCESSING` per callback validat sense job, `CONFIRMED` per job complet i `REVIEW` per quarantena/múltiples rebuts conserven la precedència prèvia. `CONFIRMED` només acredita aquest intent, no liquidació integral del curs/USOC, ni PDF, ni email.

`/api/redsys/course-status.php` exigeix HMAC i rol `PAYMENT_CHANNEL` i valida el `DS_ORDER` JSON com a **literal**, sense cast/trim. Patró de consulta històric 4–40 alfanumèrics; el productor de noves ordres segueix estrictament 4–12 (primers quatre dígits). El navegador accedeix per selector privat de sessió PAY; no s'afegeix query bancària, un endpoint públic, drets de cobrament ni renovació automàtica.

No alterem les decisions DEC-GOV-2026-10-11-01, DEC-FRAC, DEC-UC112-RENEWAL-2026-10-16-01 (nou intent només amb comprovació bancària de tancament definitiu impagat), DEC-UC106 (matrícula persistent) ni UC-115 PAUSADA.

## 2. Inventari exacte i procedència

| Ruta | Main revisat (blob) | Branca (blob) | Classificació |
| --- | --- | --- | --- |
| `sif/src/Service/RedsysCoursePaymentStatusService.php` | `eb6c9b1e026c8592686b0b07f5cf101bdb2359b6` | `9e93d76d51c6a7c6020e60af189e7b4b50babaff` | **Adaptat**: literal de petició, notificació i IDPAG. Conserva 100% del journal i la projecció de #993/#998/#1001. |
| `sif/public/api/redsys/course-status.php` | `9e8a9d407f96b2384739d606585f8bdfb23510c2` | `1f49dcc88db9d6e693bd6dfb1bd3ac4e87962457` | **Adaptat**: no més `trim((string) DS_ORDER)`; firma i rol intactes. |
| `sif/tests/run-uc063-course-status-offline.php` | `ab24dd9697ce13de085827bc26b99c6fd472d7d7` | `1c295c55022944fbce8f7e2228fa1698107668ea` | **Adaptat**: fixtures SELECT* amb DS_ORDER real, 7 noves variants ×2 fonts, inclou negativa de no lectura de cua. |
| `sif/tests/run-uc063-signed-status-probe.php` | `af3e06f87d74198be5190d52ea8c659edc10ca4d` | `f3c708e79baa9c22db27d2643d323b607944d6eb` | **Adaptat**: journal coherent/contradictori, 7 variants ×2 fonts i evidència de zero fuga d'UUID. |
| `sif/tests/run-uc106-course-status-no-db.php` | `894b3b037bbedd561c058db6174ca7157aca71ff` | `238d30525609bdad363e721aabd48268e61bb8a4` | **Adaptat només fixture** de retorn de `DS_ORDER` que existeix en SELECT*; cap regla UC-106 modificada. |
| `sif/tests/run-uc063-course-status-request-no-db.php` | No existia | `b2164bf07cf222dbd743082ef8b6184c0f65becd` | **Nou**: 5 acceptacions literals, 16 rebutjos 422 i 7 comprovacions de rutes/ordre de gates. |
| `.github/workflows/uc063-offline-idempotency.yml` | `7a7ee592eed3fa6d8d732d18db927904928c1201` | `76f4b47e121d2fa9e64ca65778de4c1a5be60c05` | **Adaptat**: nou runner als 3 fusos i lint; job MySQL 8.4 conservat literalment. |
| `documentacio/04-casos-us/UC-063/21-...`, aquest /22 i evidència JSON | -- | #1019 | **Nous/adaptats** amb integració, rutes, decisions i proves. |
| `documentacio/04-casos-us/UC-063/README.md` | `e650c9e125dd6dbbdd6f8bbaf7b71ae9b2722044` | Mateix SHA | **Pendent de promoció per front #955**, no tocar aquí. |

**Canònic i codi-drive:** `web/pagina_efectuar_pagament_automatic.php@361cfe89...` és una adaptació de `codi-drive/pay-prisma-cat-canvis-verifactu/pagina_efectuar_pagament_automatic.php@a3a56208...` i de `original/web/...@8f3487a2...`. El client PAY `web/SifRedsysCourseIntentClient.php@5d448ab6...` conserva confirmació fiscal i identitat exacta que no oferia el client drive `@81b6a19c...`. Retorn PAY privat `PayCourseReturnContext@3700c169...` / `PayCourseStatusClient@ff2e36a6...` substitueix el retorn legacy amb `order` i `idPag` a URL. **No copiar codi-drive en bloc ni tocar original**. No s'ha detectat cap altre fitxer de drive que calgui promocionar per a **aquest lector nou**; cobertura transitiva del canal i hosting no certificada.

## 3. Proves i resultats no intercanviables

- **PASS verificat de revisió estàtica: 27/27** comprovacions sobre blobs complets recuperats directament de GitHub, comparats amb main `ee8a0c1d...`: ordre de HMAC/rol/parse, predicats literals, fallada tancada, journal previ, lectura de cua posterior, no SQL de mutació, fixtures de proves, workflow i preservació literal del job MySQL. És **revisió estàtica**, no execució dels scripts PHP canònics.
- **PASS verificat PHP CLI 8.4.24 local: 35/35**, `php -l` PASS sobre **microfixture sintètic aïllat** que reprodueix els dos guards: 5 cadenes acceptades, 16 valors rebutjats amb 422, 14 combinacions de notificació/IDPAG (coherents i contradictòries). Aquest fitxer temporal local **no és un blob GitHub ni el servei complet**, no certificar-lo com a PHPUnit/MySQL.
- **NO EXECUTAT** en aquest tall: el PHP real complet dels runners UC-063, UC-106, UC-112, lint del checkout complet, PDO MySQL 8 dues sessions, cap POST TLS/HMAC de hosting, Redsys signat, banc, worker econòmic, CHARGE, factura, PDF/QR, SMTP, AEAT i proves WEB/PAY E2E. L'entorn local disposa de PHP CLI però no de checkout privat complet ni `pdo_mysql`; no s'han executat proves diferides ni sobre dades reals.
- **Històric**: 372 execucions offline UC-063 dels heads #993/#1001 no es reetiqueten com a prova d'aquesta PR. CI de #1019 abans d'aquesta ampliació [#38915037161](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/38915037161) havia acabat `failure` amb 3 jobs `steps=null`, i lectura explícita del job PHP8.4 `steps=[]`: **CI_BLOCKED / NO EXECUTAT**, no FAIL PHP demostrat. Cal comprovar el nou HEAD sense inferir PASS.

Resultats i límits estructurats a [evidència](../../05-proves-i-evidencies/UC-063/2026-10-16-status-notification-identity-offline.json).

## 4. Límits del desenvolupament i dependències

**Nucli propi UC-063:** creador genèric, col·lisió i idempotència, EUR/terminal/ordre, caducitat, entrada HMAC i callback, lector CURS/USOC signat, quarantena del journal, correlació literal i presentació READ-ONLY disposen de codi **main + aquesta PR**, després de revisar les rutes citades. No s'ha reproduït un tercer buit propi de codi dins d'aquests fitxers. Les correccions de status continuen **EN BRANCA**, no integrades en main. No equival a afirmar *totes les variants ecommerce* verificades.

**Altres propietaris, sense implementació competidora:** #955 README; #874/#885 client CURS i paritat del retorn; #994 worker/contracte terminal; #976 PAY packaging, GRUP i connexió de retirada bancàriament verificada; #852 assumpció escola; #856 PACK/multireceptor; #1002 retorn GRUP; #1010 gates UC-112; UC-014/015/016/017/019 i UC-003/051/052 són recorreguts dependents. Els NO-GO de REGAL, escola, multireceptor, fraccions i fiscalitat especial no són autoritzats per aquest fix. A diferència d'una fallada pròpia, les proves i configuració d'aquests canals es gestionen als seus fronts.

**Criteris de fase d'entorn:** confidencialitat claus, separació PAY/WEB/INTRANET per entorn, grants SELECT journal, esquema/migracions vigents, lock/dues sessions InnoDB i col·lació efectiva, HMAC actors, flags de tall/drenatge amb autorització, URLs gateway de prova, callback signat + replay/quarantena, reconciliació de cua, no segon CHARGE, guard de factura i documents, retorn privat sense exposar identificadors, operació amb banc i revisió humana de recuperació. Mai reemetre només pel venciment. No es decideix aquí activar res.

**Estat a la conclusió d'aquest lot:** DOCUMENTAT / IMPLEMENTAT a la branca de la PR #1019 per les correccions; PROVAT únicament a nivell microfixture i estàtica declarats; tests natius/E2E pendents; VERIFICAT d'entorn NO; DESPLEGAT NO; **UC-063 global NO ACABADA mentre no hi hagi integració aprovada i gates de dependències/entorn**. Tot merge queda expressament fora d'autorització.
