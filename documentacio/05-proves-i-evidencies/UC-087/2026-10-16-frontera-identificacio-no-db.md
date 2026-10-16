# UC-087 · Evidència parcial de la frontera de NIF — 16/10/2026

> **ACTUALITZACIÓ 16/10/2026 · SUPERADA PARCIALMENT PER [contracte nou](../../04-casos-us/UC-087/01-contracte-identificacio-nif-idotro-2026-10-16.md).** Aquest fitxer manté la traça del primer guard NIF-only (13/13) com a antecedent. La versió nova del guard mapeja NIF o IDOtro amb tipus explícit i flag d'IDOtro desactivat per defecte. **Executat:** PHP 8.4.24 lint i 22/22 casos locals del guard amb còpia SHA idèntica al blob Git `1eb7752902be48d3add73c0e86db3c1e28c302d2`; runner de regressió `sif/tests/run-uc087-recipient-no-db.php` (blob `0a48820e5daf0d1a6c85420f0bb681ad39e18603`) executat amb les dependències mínimes reproduïdes localment: 22/22 PASS. **Només sintaxi PASS:** runner de mapa/XSD `sif/tests/run-uc087-aeat-mapper-no-db.php` (blob `a4ca409d58e03f506a0cb9c6dadc26f0f9f35b63`), encara NO EXECUTAT amb checkout complet. E2E i entorn no executats. No extrapolar cap PASS a un cobrament/registre AEAT.

## Fonts / límits

- Base inicial: `main@e786a4ce04e3d2664dbea5f1f80b87071cc5fcd7`; `main` posterior reconsultat: `ef5b841bb1c6ae5a734bf4e6fd6fdaed95e86be1`.
- PR: [#942](https://github.com/orgmeriemprismacat-del/verifactu/pull/942), branca `audit/uc087-foreign-recipient-boundary-20261016`. La PR no s'ha fusionat.
- Guard exercitat: `sif/src/Service/FiscalRecipientIdentificationBoundary.php`, SHA Git blob **`10263056decb6caf5126380fd0925bafe211be2d`**; còpia local amb bytes idèntics segons `git hash-object`. PHP **8.4.24 CLI**.
- Execució amb stub restringit per a `SifException`; només s'ha exercitat **la funció pura del guard**, no el runtime real ni la cadena fiscal. Sintaxi amb `php -l`.

## Resultats executats

| Verificació | Resultat | Evidència i abast |
|---|---|---|
| `php -l` guard amb PHP 8.4.24 | **PASS** | `No syntax errors detected` |
| Vectors sintètics del guard pur | **13/13 PASS** | `LOCAL UC087 GUARD 13/13 PASS`, cobrint country ES per defecte, no-ES, formats de NIF i errors de país |
| Coincidència amb el fitxer publicat | **PASS** | Hash calculat `10263056decb6caf5126380fd0925bafe211be2d` idèntic al blob publicat |
| `php sif/tests/run-uc087-recipient-no-db.php` en checkout complet | **NO EXECUTAT** | Runner versionat de 15 casos, encara sense execució en checkout amb totes les classes reals |
| Workflow GitHub Actions | **FAIL infraestructura / tests NO EXECUTATS** | Run `38830609691`, job `116748277700`, `conclusion=failure`, `steps=[]`. Cap test/lint PHP remot acreditat |
| E2E HTTP, DB, Redsys, PDF, QR, AEAT, SMTP, DEV/PRE/PROD | **NO EXECUTAT** | Depenen de publicació d'entorn, dades, configuració o aprovacions futures; no inventar evidència |

**Recomprovació de CI després d'actualitzar la documentació:** workflow run `38831702279`, job `116751721724`, `conclusion=failure` i `steps=[]` (com en el primer tall). Es manté **FAIL infraestructura / NO EXECUTAT** i no es computen les 15 proves integrades com a PASS o FAIL.

**Darrer control CI de la PR #942 (head anterior al commit d'aquesta anotació):** run `38836461599`, job `116766599315`, status `completed`, conclusion `failure`, **0 passos retornats**. Classificació: **FAIL infraestructura / NO EXECUTAT PHP/XSD**. Els resultats locals de 22/22 casos del guard proven únicament el guard amb dependència d'excepció simulada, no el mapper complet ni el servidor.

## Defecte observat, comportament i risc conegut

La captura `CourseBillingConfirmation` (WEB/PAY) i `CourseBillingConfirmationPolicy` (SIF) acceptaven un país de dues lletres i un identificador de 5–20 caràcters; el mapper oficial `sif/src/Aeat/FiscalMapper.php` inscriu únicament `Destinatarios.IDDestinatario.NIF` i requereix nou caràcters. Abans de la correcció, una captura podia sobrepassar el contracte de mapper, potencialment arribant a fallada tardana o classificació incorrecta.

El nou guard bloqueja identificadors no representables abans del checkout/intent fiscal, però **no certifica la validesa d'un NIF** ni classifica `IDOtro`. Un document estranger alfanumèric de nou caràcters amb país deixat a ES pot passar el filtre de forma: aquest guard no substitueix una política d'identitat documentada ni la verificació del document. **Fals bloqueig possible**: país no-ES amb NIF espanyol legítim, encara sense camp de tipus documental fiable. Un titular fiscal estranger no ha estat habilitat per aquesta PR; es necessita tipificació validada i regressió de canals.

## Recuperació, seguretat i criteri de merge

Una fallada no ha de reetiquetar país com `ES` ni generar NIF inventat. Si el cobrament ja existeix, conservar `DS_ORDER`, snapshots i conciliació; no editar factures emeses. La revisió per part del responsable funcional/fiscal i les proves d'integració precedeixen l'acceptació de la nova frontera. `main` conté millores de precisió a `sif/src/Aeat/FiscalMapper.php` absents de la base de la PR; **no recuperar aquest blob antic**. No s'ha fet merge, FTP, desplegament, migració ni activació de flags.

**Referència funcional:** [UC-087, dossier de consolidació parcial](../../04-casos-us/UC-087/00-auditoria-frontera-receptor-estranger-2026-10-16.md).
