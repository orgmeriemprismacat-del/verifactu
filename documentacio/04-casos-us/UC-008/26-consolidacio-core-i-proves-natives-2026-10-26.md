# UC-008 · Consolidació selectiva del nucli i proves natives

Continuació expressa «continua», 26/10/2026. Base: main
`c9cea28632b15d041b5e1bd3fd20cf9daa1f6a45`, contrastat també a GitHub.

## Canvi respecte del primer increment

**SUPERADA PARCIALMENT** la implementació mínima de replay descrita al dossier 15:
el servei i els dos repositoris provenen ara, byte per byte, de la composició
#1176 a `b800b8a87c509746fe318acf0a0afb2cfc44588c`. S'ha verificat la relació
amb el propietari #920 a `7a00dd7acf616dd6f68e98382218c10b0750f154`:
servei i regressions de recuperació idèntics; els repositoris només hi afegeixen
els guards de claus byte-exactes de #1176. No es fusiona cap branca sencera.

| Origen i destí canònic | Acció/dependència |
| --- | --- |
| `sif/src/Service/IncidentLifecycleService.php` | Port exacte del propietari #920 via #1176; substitueix el guard local mínim |
| `sif/src/Repository/IncidentActionRepository.php` | Port exacte #1176: hash de criteri v2, compatibilitat legacy guardada, ordre del journal i claus exactes |
| `sif/src/Repository/IncidentRepository.php` | Port exacte #1176: savepoints del caller, journal AEAT atòmic, prefix AEAT_ literal i claus exactes |
| `sif/tests/Integration/IncidentLifecycleRecoveryTest.php`, `Support/Uc081MemoryPdo.php`, `run-uc081-recovery-no-db.php` | Ports exactes de la font; el test d'integració també funciona amb MySQL real |
| `sif/tests/run-uc008-action-key-exactness.php` | Port exacte de les 11 regressions de col·lació simulada |
| `sif/tests/Integration/IncidentLifecycleKeyCollationTest.php` | Dues regressions noves amb MySQL real, sense nous esquemes funcionals |

L'ordre del journal impedeix reutilitzar RESOLVE/REOPEN/ASSIGN o evidències de
cicles antics encara que la capçalera torni al mateix estat. Els nous tancaments
vinculen el criteri al hash i el conserven a l'evidència append-only amb versió;
no es reescriuen hashes històrics. El replay legacy exigeix últim comandament i
criteri conservat. Els savepoints únics preserven el treball previ del caller.
La reconciliació AEAT només registra el tancament validat pel caller, sense
transport fiscal ni enviament nou. Es mantenen les signatures públiques.

S'han conservat els canvis de panell del dossier 15: obertura manual, rols/CSRF,
errors, reintents en memòria, botons i formularis. `original/` i `codi-drive/`
romanen intactes. Cap nova classe operativa fora de les tres rutes ja existents;
cap migració ni canvi de configuració efectiva.

## Resultats locals nous

- `php sif/tests/run-uc008-lifecycle.php`: el conjunt abans d'afegir les dues
  proves noves de col·lació ha passat **122/122** amb MySQL 8.4.13. Inclou els
  36 tests de recuperació, concurrència UC008, journal, seguretat i regressions
  dels callers AEAT, Redsys i documents. Les dues proves noves s'han executat
  separadament amb el mateix esquema i passen **2/2**. Total: 124 casos diferents.
- Regresions Node natives del panell: **57/57**; Chromium amb API/sessió
  sintètiques: **4 escenaris agrupats PASS** (resultats del dossier 15; JS no
  modificat en aquesta consolidació del backend).
- Els runners no-DB d'atomicitat, claus exactes i recuperació es mantenen al
  workflow, diferenciant els models PDO de les proves MySQL.

## Què s'ha comprovat de #1176 sense integrar-ho

Còpia aïllada del HEAD exacte de #1176:

- Sis runners del panell: **152 PASS**, Node CLI natiu amb DOM/HTTP/storage
  simulats. Cache Intranet: **39 PASS**. Contracte estructural durable: **50 PASS**.
- PHP natiu: evidències 24, recuperació 21, preparació durable 41, errors 13,
  claus exactes 11, recuperació UC081 36 (PDO simulat), menú 24 i bridge 23 PASS.
  Contracte de frontera UC081 també exit 0. Origen d'avisos: 46 + 28 + 39 PASS.
- Test handoff: **15 PASS / 4 FAIL** amb warnings per interpolació de variables
  dins de cadenes PHP. Còpia corregida: **19/19 PASS**, mateixes assertions.
  Aquesta correcció es prepara en una PR petita contra la branca #1176.
- MySQL sobre l'arbre antic literal: **0/36**, bloqueig previ als escenaris per
  error 3780 de FK `fk_web_invoice_relation_outbox_invoice`/UUID_FACTURA.
  No es modifiquen migracions històriques. El mateix nucli/test amb les migracions
  actuals de main passa **36/36** en `sif_test_uc008_composed` i després dins
  les 122 regressions de la composició local. No és un PASS global de #1176.
- Gate de manifest de #1176: sis fixtures PASS però `manifest_ready=false`:
  falten les tres classes del protocol experimental. Aquest bloqueig no afecta
  les tres classes ja existents del port acotat actual.

El ledger pre-submit, els seus guards, el recovery HTTP, el projector i el manifest
experimental NO s'han importat. La decisió
`DEC-UC008-2026-10-21-PREPSUBMIT` continua NO APROVADA a la seva branca. No
s'aproven implícitament retenció, alliberament manual, hash compartit ni activació.
El protocol més fort de #1176 no s'ha substituït en aquella branca.

## Estat i següent porta

IMPLEMENTAT i PROVAT localment aquest port acotat; proposta de desenvolupament
per revisió a GitHub. No integra #864/#920/#1176 en bloc ni tanca #733/UC008.
CI sobre el commit publicat pendent de consulta. Hosting bloquejat per política
de xarxa i absència de credencials; no sessió/RBAC/menú/CSRF HTTP reals ni PRE
E2E acreditats. Sense merge, flags, DDL operativa, SMTP, AEAT o desplegament.

Correcció del test de handoff publicada com a [PR #1335](https://github.com/orgmeriemprismacat-del/verifactu/pull/1335),
contra la branca #1176, commit `aa8adbccc4989f0e34215c75d90b5b44cf96b0a0`.

No-DB del port: **20/20 contractes atòmics, 11/11 claus exactes i 36/36
recuperació PDO model PASS**. El contracte atòmic antic també interpolava
`$seed` en una cadena de cerca; s'ha escapat el literal, mantenint l'assertion.

[Evidència local del port amb hashes](../../05-proves-i-evidencies/UC-008/2026-10-26-core-composition-native.json).

## Publicació i consulta CI

Proposta principal [#1336](https://github.com/orgmeriemprismacat-del/verifactu/pull/1336),
commit de codi provat `ec200042e8a54aa6d0c9b95bd050dd83387f323b`.
Les 27 rutes remotes s'han contrastat: cap `original/`, `codi-drive/`, migració
o protocol durable importat. La correcció de tests #1335 és separada.

GitHub Actions retorna completed/failure per als runs:

| Run | Job | Resultat consultat |
| --- | --- | --- |
| 40278318996 (panell) | 121425785155 | steps=null al job, steps=[] a la consulta directa; logs_url=null |
| 40278318785 (journal) | 121425784483 | steps=null; logs_url=null |
| 40278319366 (MySQL) | 121425786144 | steps=null; logs_url=null |
| 40278202041 (companion #1335) | 121425424755 | steps=null; logs_url=null |

**CI NO PASS; cap execució remota de proves acreditada.** La causa d'inici
no s'ha establert; no s'atribueix una regressió funcional a aquests jobs ni
s'inventa un problema de facturació/permisos. No es reintenta repetidament
ni s'omet la porta CI. Aquest registre documental posterior no altera el codi
validat del commit anterior. Hosting encara no verificat; PRs DRAFT sense merge.
