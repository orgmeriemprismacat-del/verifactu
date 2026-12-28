# Consulta alumne · compensacions indirectes i rebuts comptables per membre (28/12/2026)

Àmbits AL-001, AL-008, AL-025 i FAC-044. DEC-INTRA-FAC044-COMP-ACCOUNTING-MEMBER-2026-12-28-01. Mode transitori, cap flag activat, cap escriptura de negoci ni canvi de fiscalitat.

## Correccions

- Relectura física de la compensació aplicada: no confondre els camps addicionals d'un CONSUMES amb la fila de moviment. Les atribucions fiscals contextuals existents es reconcilien amb les columnes originàries; no s'escriuen de nou. S'admeten els ancoratges membres natius INSCRIPCIO i ENROLLMENT, no línies lliures o entitat.
- El lector històric segueix el camí de les compensacions indirectes i de les arribades mixtes amb efectiu. Una compensació és un lot atòmic aprovat, no una arrel de tipus CHARGE. Conserva tots els originals físics i la cadena de titularitat UC029 i d'assignació de crèdits; es torna a verificar l'abast del membre, el productor anterior completat i la factura de **destinació**. Si no hi ha partició persistent per a un romanent mixt consumit parcialment, REVIEW. No es canvien ni els moviments ni els escriptors.
- El format comptable V2 calcula la cobertura global del CHARGE confirmat i les assignacions fiscals efectives, verifica els lots de tots els membres PACK/GRUP dins del cens subjecte al mateix IDPAG i comprova l'acreditació vigent només del membre consultat. Cap aprovació creuada, ni ús del DNI com a prova de propietat. Un germà sense acreditació vigent continua en REVIEW per separat. V1 conserva format, digest i verificació pròpia.
- Es reutilitza la custòdia privada `accounting-owners`, el proveïdor independent `ownership_accounting_receipt_approval`, la lease i guard existents. V2 exigeix l'adaptador de lectura històrica, no és un permís d'escriptura; la cartera informa disponibilitat operativa de traspàs zero per aquests lots (sense amagar l'import econòmic acreditat). Cap bypass de la revisió vigent o del bloqueig compartit.
- Manifest PAY DEV: afegit `src/Service/StudentWalletHistoricalReadEvidence.php`; la resta de serveis i script ja hi constaven.

## Preparació privada real

Només l'operador tècnic/custodi autoritzat, al mateix PAY-DEV, amb connexions i lease existents ja provisionades. Cap HTTP, cap clau privada a PAY ni canvi de flag. El nou subcomandament és de només lectura; l'execució requereix que el propietari de runtime FAC044 existent estigui operatiu. Si està deshabilitat, no activar-lo per obtenir l'esborrany.

```text
php scripts/process-fac044-course-owners.php --prepare-accounting-shared ID_INSC UUID_PAYMENT
```

Treballa amb una matrícula real i el UUID del CHARGE real compartit; adquireix la lease completa, revalida el cens i retorna `UNSIGNED_SCOPE`, `coverage_sha256` i `coverage` sense signar, amb rollback de les dues sessions. Desar stdout només en fitxer privat 0600 per al custodi; no enviar-lo a logs o a l'API pública. El digest és el mateix que revalida el consumidor contra la BD. Un mateix rebut i cens produeixen la mateixa cobertura des de qualsevol membre atribuït.

La font independent de Comptabilitat ha de comprovar el rebut i la titularitat **real** de cada membre, les assignacions i l'evidència original en custòdia. Només aquesta font autoritzada publica `htdocs/private/accounting-owners/<uuid_payment>.json` (0600, directoris privats, sense enllaços; publicació atòmica). El codi PAY no inventa aprovacions ni emet signatures de l'autoritat.

Contracte exacte V2 (camps, no valors aprovats):

- Envelope: quatre camps `schema=ACCOUNTING_RECEIPT_V2`, `uuid_payment`, `coverage_sha256` (del draft reproduït), `members` (mapa objecte per ID_INSC atribuït).
- Cada entrada conté exactament: `enrollment_id` enter, `idpag` enter, `status` APPROVED o REVOKED, `owner_key` SHA-256 de la titularitat canònica acreditada per la font real, `proof_sha256` SHA-256 de l'evidència independent original, `verified_by` identitat autoritzada, `verified_at` i `valid_until` UTC en format `YYYY-MM-DD HH:MM:SS.ffffff`. No introduir un membre sense aprovació independent; és admissible publicar únicament els membres acreditats.
- L'envelope complet, el membre seleccionat i la seva quota de rebut (`accounting_member_id`, `accounting_member_cents`), el lot original, el CHARGE i la cobertura es passen al proveïdor comptable vigent. La seva resposta ha de ser true; es comprova també que els bytes del certificat i la vigència no han canviat. Si el proveïdor no està configurat, rebutja V2 o falta la prova, REVIEW: no hi ha fallback a TPV ni cap grant nou.
- L'esborrany no és un fitxer d'aprovació ni una font de signatura. No substituir V1 per V2 sense l'aprovació real de la font. No usar aquest format per una família diferent, un rebut amb altres IDPAG, USOC entitat o REGAL.

## Validació

- PHP WASM: `student-wallet-summary-no-db.php` 123 assercions PASS (inclosa compatibilitat V1, V2 exacte per membre i rebuig de cobertures incompletes, fiscals discordants, membre aliè, certificat copiat, revocat, caducat i consentiment no acreditat; context compensació, particions i àlies).
- PHP WASM amb SQLite: `fac044-historical-credit-chain-sqlite.php` complet PASS, amb lectura física d'una aplicació indirecta i de l'atribució històrica absent, conservació de la fila raw, i proves natives de graf, crèdits, repartiment i transaccions.
- PHP WASM: `historical-compensation-fiscal-attribution-no-db.php` 32 assercions acumulades PASS. Lint dels cinc serveis, script i dues suites; contractes Node V12 de cartera/HTML i sintaxi JS PASS.
- No s'ha executat MySQL físic, HTTP DEV, desplegament ni el cron/CLI real de custòdia. No s'han llegit ni creat certificats comptables reals. Els tests locals són de contracte i BD aïllada, no una validació del hosting.

## Límits de conciliació

Cal evidència real per als crèdits llegats sense aprovació UC029 o assignació del titular, els cobraments compartits sense certificats vigents, els lots amb partició parcial desconeguda, canvis d'alumne sense vinculació autoritzada i imports/assignacions discrepants. El codi conserva REVIEW, no acredita casos reals a partir de la sola existència de la fila i no permet un nou traspàs/desemborsament per aquestes lectures.
