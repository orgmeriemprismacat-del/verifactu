# UC-078 · Gate de composició de tres PR (test-only, 27/10/2026)

> **ESTAT POSTERIOR VIGENT — SUPERADA PER [dossier 20](20-hmac-real-http-composicio-2026-10-27.md) per a la prova local:** s'ha afegit un runner HTTP signat que exercita l'`InternalApiAuthenticator` real i el servei documental complet contra PDO sintètic (43/43 PASS); el gate QA ha passat a **327/327 tests PHP** amb **29/29 lint**. Les fotografies de 163/250 PASS més avall són històriques i no se sumen separadament. Segueix pendent la suite Node/PHP en checkout complet, MySQL8 i hosting.

> **ACTUALITZACIÓ EXECUTADA 27/10/2026 (VIGENT / SUPERADA PER AQUEST RESULTAT la fotografia 163 PASS inferior):** #1363 UC-080 ha publicat el runner [`run-uc080-unresolved-attempt-http-no-db.php`](../../../sif/tests/run-uc080-unresolved-attempt-http-no-db.php) (blob `26bf2194cceb114ac58d0f33865aec56cfca0436`), el workflow i el dossier sobre la decisió de registrar denegacions sense factura. Els seus fitxers exactes s'han actualitzat **selectivament** a aquesta branca QA, sense merge ni alterar cap front. Executat `bash sif/tests/run-uc078-uc080-composition-gate.sh --php-only` en PHP CLI 8.4.24, subset local amb blobs Git verificats: **10 runners, 250/250 PASS (inclou 87/87 HTTP loopback real sobre endpoint i `SifAuditEventRepository` reals, autenticació/PDO sintètics), 27/27 `php -l` PASS**. [Evidència actual](../../05-proves-i-evidencies/UC-078/2026-10-27-composicio-codi-qa-1362-1363-1288.json). Els **40/40 controls estructurals de QA #1288** continuen sent inspecció V8 sobre el tree de fonts, **no execució Node nativa**. Això **SUPERa la qualificació inferior «sense prova de denegacions sense UUID» només per als tests sintètics**; MySQL8 real, HMAC real i hosting encara NO EXECUTATS. No activar ni desplegar.


> **Lliurament executable de QA, no candidat de release.** Branca `qa/uc078-uc080-1288-composed-20261027`. Aquest arbre té com a punt de partida `main@85f5205795b3e4051810d6a3d2fc499ae1733cfb` i incorpora selectivament els blobs originals de les PR obertes, amb commits **d'un únic pare**: cap `git merge`, cap modificació de `main`. **No convertir aquesta branca en una PR competidora ni fusionar-la**. Cap FTP, DDL, migracions, flags, SMTP o AEAT.

## Fonts i procedència exactes

| Propietària | HEAD de referència | Files/estat |
| --- | --- | --- |
| [UC-078 #1362](https://github.com/orgmeriemprismacat-del/verifactu/pull/1362) | `d41ad866322e40b9d7fab9b84ded91bcd5953b18` | 12 paths; política PDF-only, document/factura, scopes i proves; DRAFT / no main |
| [UC-080 #1363](https://github.com/orgmeriemprismacat-del/verifactu/pull/1363) | `928cb5e5af96ff8f6e06069a81f86bdd10a0e79c` | 15 paths totals (13 codi/docs inicials i 2 de governança), incloent endpoint actualitzat posteriorment dins del mateix path; DRAFT / no main |
| [QA #1288](https://github.com/orgmeriemprismacat-del/verifactu/pull/1288) | `cf83a7342489aebb0f5b21fe64afca345a5ce0a9` | 11 fitxers QA; 428 commits per darrere de main, import de **blobs**, no rebase de la branca |

**Composició original verificada:** commit `d55496b5336ebf8ea451393fae0628ef309aba8e`, tree `fdaea28697d5e7b5f6075be92d274e5ce5f797ed` = **36 paths exactes, 0 col·lisions**, sobre main amb un sol pare. Després s'han incorporat els dos blobs de governança que #1363 va publicar i, posteriorment, el nou blob del seu endpoint `sif/public/api/documents/download.php@1ae94a0698c8d1cfe714922bdb13e73b270d8cd0`, més dos fitxers exclusivament de QA i aquesta evidència. `original/` i `codi-drive/` no han estat tocats.

**Nou criteri aprovat per UC-080 (no per la QA):** [DEC-UC080-AUDITORIA-SENSE-FACTURA-2026-10-27-01](../../../00-control/01-governanca/DEC-UC080-AUDITORIA-SENSE-FACTURA-2026-10-27-01.md) existeix només a la PR #1363/instantània de proves. Usa el journal existent `sif_audit_event` per denegacions sense UUID fiscal fiable, mai factures fictícies ni una taula nova. **No passa a ser autoritat de main per haver-la copiat aquí**.

## Contracte executable de QA

En un checkout complet d'aquesta branca, amb PHP 8.4 i Node 22:

```bash
bash sif/tests/run-uc078-uc080-composition-gate.sh
```

El gate invoca deu runners PHP sense BD de servidor (el nou runner utilitza HTTP local a 127.0.0.1 amb PDO sintètic) (UC-078, UC-080, QA original i prova transversal) més els scripts **propietaris de QA #1288** `uc078-composed-runtime-preflight.test.cjs`, `uc078-composed-preflight-mutations.test.cjs` i `uc036-manifest-coverage.test.cjs`. `--php-only` deixa els tests Node explícitament **NO EXECUTATS**, útil per a un subconjunt local parcial:

```bash
bash sif/tests/run-uc078-uc080-composition-gate.sh --php-only
```

La prova transversal nova `sif/tests/run-uc078-uc080-compose-smoke-no-db.php` és **només QA d'integració**. Exercita política real #1362, servei i repositori d'auditoria reals #1363 i lector privat real de main amb PDO fals i dades temporals sintètiques. No afegeix cap endpoint ni servei competidor.

## Evidència real en aquesta continuació

[**Evidència JSON detallada i blobs Git**](../../05-proves-i-evidencies/UC-078/2026-10-27-composicio-codi-qa-1362-1363-1288.json).

- **PHP CLI 8.4.24 local sobre subconjunt d'arxius amb blobs Git exactes:** 9 scripts = **163/163 PASS**, amb `php -l` **25/25 PASS**. Per al `InvoiceReadRepository` s'han reproduït només els dos mètodes de main consumits pel servei, en un stub: **no equival a un checkout complet**. El script final de QA (17/17) és una regressió nova; una prova exploratòria local més llarga (27/27) no se suma al gate publicat.
- **Regressió HTTP/Redacció UC-080 revalidada** després del nou endpoint `@1ae94a0698c8d1cfe714922bdb13e73b270d8cd0`: **15/15 PASS**, només amb config sintètica que falla abans de PDO. Això no prova la nova auditoria de denegacions **amb PDO real**; posteriorment la suite UC-080 87/87 comprova l'endpoint real amb PDO i HMAC sintètics (vegeu actualització superior).
- **40/40 checks estàtics PASS** reproduint els predicats exactes del preflight #1288 en V8 contra fonts de GitHub del tree compost original. **No és una execució nativa Node al checkout físic**. La suite de mutacions Node tampoc s'ha executat nativament.
- **GitHub Actions no acredita execució PHP**: runs previs amb `completed/failure`, jobs amb `steps=[]` i logs no recuperables (404 `BlobNotFound`); no atribuir-ho a fallades de codi ni declarar CI en verd.

## Pendent que NO pot donar-se per resolt

**Bloqueig de composició de codi: RESOLT** (tree reproduïble, sense conflictes ni merge). **Bloqueig de validació completa: PARCIALMENT RESOLT**: 250 PASS de PHP (incloent HTTP loopback sintètic), 27 lints i 40 PASS estàtics, però **NO EXECUTATS** checkout complet PHP/Node, MySQL8/transaccions reals/concurrència, peticions HTTP HMAC reals, permisos d'empresa/alumne/grup, custòdia amb permisos físics del hosting, QR òptic dels bytes finals, i auditories sense UUID fiscal **amb MySQL real i HMAC real**. La prova de crash físic #696 continua **AJORNADA EXPRESSAMENT**.

La decisió sobre registres d'accés sense factura i la seva execució són responsabilitat UC-080 #1363; no crear una implementació competidora a #1362 ni en aquesta QA. Els finals de cada PR segueixen sense merge; **NO-GO per desplegar ni activar** sense autorització i proves d'entorn.
