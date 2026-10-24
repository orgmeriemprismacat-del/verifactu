# UC-020 · Execució PHP nativa dels repositoris comercials (18/10/2026)

**Unitat de verificació:** quatre classes de producció reals del SIF i un runner sense serveis. **SHA `main` de partida:** `2e896a69ed75921cf65d157b1264f8590341eec5`. **Lliurament:** PR #1162, DRAFT, cap merge autoritzat.

## Fonts byte-a-byte verificades

Els cinc fitxers següents s'han materialitzat en PHP local aïllat i verificat amb `git hash-object`, coincident amb el blob de GitHub creat abans de construir el commit:

| Fitxer | SHA GitHub = SHA local |
| --- | --- |
| `sif/src/Repository/CommercialOperationRepository.php` | `1c7ad52f058f7bf67820e6151ef3b8bc16e57928` |
| `sif/src/Repository/CommercialOperationPartyRepository.php` | `6f757ed85e4f13ff13e518c72a5f54c271fa12cb` |
| `sif/src/Repository/CommercialOperationLineRepository.php` | `0f529cc91834d91b5b254fbbc5f81bb4e41cbd3d` |
| `sif/src/Repository/OperationalEventRepository.php` | `8765f00bce674af634fafb5d736d0d418094dbe9` |
| `sif/tests/run-uc020-commercial-pdo-no-db.php` | `d730706ba25f048c61ba11664099950d6080b19c` |

Dependències reals **sense modificació:** `sif/src/Exception/SifException.php@666b776e462322f5112b52908a178e9a026cc979`, `sif/src/Domain/UuidGenerator.php@7576a02193023ac92b6385964a7a40986fac3d23` i `sif/src/autoload.php@90a706911186688d3f4e81cdcd3ef137dddadbd8`. També verificades byte a byte. Les dades de test són exclusivament sintètiques.

## Comandes executades i resultat

**Entorn:** PHP 8.4.24 CLI (Linux), sense connexions de BD i sense serveis de xarxa. Directori temporal local descartable; cap credencial, domini extern, pagament o SMTP.

```sh
php -l sif/src/Repository/CommercialOperationRepository.php
php -l sif/src/Repository/CommercialOperationPartyRepository.php
php -l sif/src/Repository/CommercialOperationLineRepository.php
php -l sif/src/Repository/OperationalEventRepository.php
php -l sif/tests/run-uc020-commercial-pdo-no-db.php
php sif/tests/run-uc020-commercial-pdo-no-db.php
```

- **Resultat final:** **110 PASS / 0 FAIL**, procés exit 0. Els cinc `php -l` han retornat **PASS**.
- **Tres càrregues independents amb autoload real:** en processos PHP nous, instanciar directament `CommercialOperationPartyRepository`, `CommercialOperationLineRepository` i `OperationalEventRepository` resol correctament la classe interna `CommercialPdoBoundary` a través de `require_once CommercialOperationRepository.php`. **3/3 PASS**.
- **Regressió reparada abans del PASS final:** `updateStatus()` passava encara per `PDOStatement::rowCount()` directament. La prova `countThrow` va fallar inicialment (109 PASS / 1 FAIL); el repositori s'ha ajustat per consumir `CommercialPdoBoundary::affected()`, reproduint després **110/110 PASS**. No s'ha amagat ni omès el FAIL.
- **GitHub Actions** s'ha de valorar per HEAD després del commit final. L'evidència anterior dels runners amb `steps=[]` no acredita execució de cap test; no atribuir PASS de CI a una prova local.

## Cobertura funcional de les 110 comprovacions

El runner executa les classes de producció, amb dobles que estenen `PDO/PDOStatement` i controlen expressament:

- `prepare/execute`: `false` o `PDOException` → **503**, no fila absent ni escriptura confirmada
- `fetch`: fila vàlida, absència legítima (`00000` o `02000`), SQLSTATE `HY000`/`23000` i excepció
- `fetchAll`: resultat buit vàlid, `false` i excepció
- `fetchColumn`: recompte fiscal `0` o enter positiu i rebuig de `false`, text invàlid, negatius i overflow
- `rowCount`: 0/1, negatiu i excepció, sense convertir error en confirmació
- `commercial_operation`: idempotency key, UUID, source, UUID_INTENT, `INSERT` amb 21 paràmetres, `FOR UPDATE`, CAS de `UUID_INTENT` i `UUID_FACTURA`, comprovació de línies fiscals i `STATUS` amb replay idempotent
- Parts/línies: lectures buides, duplicats per rol/ordre, `INSERT` de 11/22 bindings, error de consulta/escriptura
- `operational_event`: `INSERT` 20 bindings, UUID v4 i traça d'import congelat, hash SHA-256 consistent i rebuig de camp obligatori buit

Cap test crea una taula o modifica dades reals. Una fallada retorna error sense exposar el text intern sintètic de PDO.

## Resultats separats i portes pendents

**Revisió estàtica:** SQL, signatures públiques, camps d'operació, count de bindings, `FOR UPDATE`, reintents i fonts del manifest comparats amb `main`; cap migració o canvi de càlcul de descompte.

**Proves executades:** 110 PASS del runner versionat i 5 sintaxis correctes, més 3 comprovacions d'autoload independents.

**No executat (deliberadament):** tests de MySQL/InnoDB i dues connexions, acoblament complet de `PrismaStudentCourseCheckoutService` (#1060), Redsys, navegació/HTTP WEB↔PAY, SMTP, PDF/QR, AEAT, grans dades històriques, permisos, DEV/PRE/PROD i desplegament. L'UC-020 no queda certificada com a operativa; mantenir la verificació final conjunta expressament ajornada.

**Enllaços:** [dossier funcional i procedència](../../04-casos-us/UC-020/2026-10-18-commercial-pdo-persistence.md) · [consolidació anterior AP/PDO](../../04-casos-us/UC-020/2026-10-18-sif-ap-pdo-history-failclosed.md). Sense merge, SQL destructiu, DDL, flags, FTP ni dades reals.

## Reconsulta GitHub Actions del HEAD exactament publicat

**HEAD de PR:** `f169968c4e54a4d66af9d7c4a1fac1d68fdebf84`. [Workflow específic #39169691707](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/39169691707) `UC-020 AP SIF history and SQL parity offline`: `status=completed`, `conclusion=failure`. El job `ap-sif-pure` ID `117799978044` retorna **`steps=[]`** en la lectura de passos. Per tant **CI: NO EXECUTAT / NO VERIFICABLE** per a les proves PHP; ni PASS ni FAIL funcional acreditat. Això no supera els gates d'infraestructura o entorn.

**El PASS local sí és independent:** 110/110 a PHP 8.4.24 amb SHA de fonts exactes, 5/5 lints i 3/3 autoload; el workflow no és la font d'aquest resultat. No es pot fer un merge ni un GO a partir del test local sense els controls acordats.
