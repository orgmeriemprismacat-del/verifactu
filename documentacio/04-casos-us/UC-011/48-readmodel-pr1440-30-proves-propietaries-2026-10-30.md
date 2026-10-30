# UC-011 · Dossier 48 — PR #1440 read-model: abast depurat i 30 proves originals executades

**Data:** 30/10/2026. **Estat:** validació parcial del motor de consulta econòmica, **DRAFT / NO-GO de migració**. Propietat: #870 funcional; #1410 estructural; #1432 preflight estricte; #1440 staging de consulta privada.

## Staging selectiu, sense substituir la facturació fiscal

La [PR #1440](https://github.com/orgmeriemprismacat-del/verifactu/pull/1440) està basada en #1432 i conté **cinc fitxers PHP funcionals** (CLI read-model, reconstructor, preflight d'identitats, parell de lots i publicador atòmic), dos diagnòstics SQL **només SELECT**, dos documents propietaris, **set suites originals del read-model**, una regressió smoke de 16 casos, un runner d'orquestració de set suites i evidència/guia. No crea ni modifica factures, càrrecs, assignacions econòmiques, hash fiscal, ledger ni AEAT.

El contracte `UC011-HISTORY-EXPORTS-V1` de C26 conserva **9/9 SHA owner exactes**. La revisió de dependències incorpora a #1440 el publicador `HistoricalStudentPrivateAtomicPublisher`, que no apareix entre els nou pins però és invocat per `HistoricalStudentPrivateBatchPairPublisher`. Els fitxers originals de #870 que es mantenen al staging són byte-idèntics.

## Correcció d'abast de les suites

S'han retirat **només de #1440** dos runners de #870 que no pertanyen al read-model:

- `sif/tests/run-uc011-no-invented-payment-no-db.php`: valida el repositori de migració de factures, que difereix entre #870 i #1432; transportar el test sense l'owner correcte donaria una falsa garantia.
- `sif/tests/run-uc011-private-input-paths-no-db.php`: depèn del guard de camins d'entrada fiscal, absent en la branca candidata. Aquest guard correspon al circuit de migració de factures.

**Ambdós tests continuen disponibles a #870.** No s'han alterat ni les seves expectatives, ni el repositori fiscal de #1432, ni el guard de camins. Això redueix la validació de la PR #1440 a **set suites realment pertanyents al read-model**.

## Proves oficials efectivament executades

El 30/10 s'han copiat les dues suites originals des del HEAD de #1440 en una carpeta local de test i se n'ha verificat el **blob SHA Git byte per byte**, juntament amb les dues classes reals exercitades:

| Suite oficial owner | Resultat | Què comprova |
| --- | ---: | --- |
| `run-uc011-student-source-preflight-no-db.php` | **22/22 PASS** | Grups, IDs duplicats/amb zeros, referències òrfenes, límit de 20.000 inscripcions |
| `run-uc011-private-atomic-publisher-no-db.php` | **8/8 PASS** | Permisos `0600`, fitxers immutables, symlinks, bytes grans i vuit processos concurrents |
| **Total original** | **30/30 PASS** | **PHP 8.4.24, només dades sintètiques** |

Al test concurrent, exactament **un dels vuit escriptors** crea el fitxer i els altres set detecten el conflicte, sense temporals residuals. Els dos logs tenen SHA-256 fixat i s'han lliurat com a ZIP. Les **27 proves smoke** d'un increment anterior tenen cobertura parcialment solapada: no s'han sumat aquí per fingir 57 funcionalitats diferents.

[Rebut sanititzat amb els SHA originals i logs](https://github.com/orgmeriemprismacat-del/verifactu/blob/integration/uc011-student-readmodel-c26-20261030/documentacio/05-proves-i-evidencies/UC-011/2026-10-30-pr1440-owner-30-real-13pins.json).

## Automatització de les set suites sense BD, encara pendent d'execució conjunta

`sif/tests/run-uc011-student-readmodel-owner-suite-c26-no-db.php` és el runner de conjunt afegit a #1440. Abans d'executar cap fill exigeix **13 blobs Git SHA exactes** (autoload, cinc components PHP i set tests); els **13/13 estan comprovats** contra la branca GitHub. Executa cada suite en un procés PHP independent i exigeix codi d'èxit, JSON de contracte, `failed=0` i `mysql=NOT_EXECUTED`.

**Aquest runner complet encara no ha estat executat** perquè falta reconstituir localment els cinc runners i el motor de lots sencer; les dues suites que sí han passat han estat executades individualment. No convertir els checks de blobs en un PASS de funcionalitat.

Per reproduir la validació en un checkout complet de la PR DRAFT #1440 (fora del hosting i amb els tests en un directori privat):

```sh
php sif/tests/run-uc011-student-readmodel-owner-suite-c26-no-db.php
```

El runner no demana MySQL ni credencials, però executa tests que escriuen **només fitxers temporals sintètics** i fan proves de concurrència.

## Cinc suites originals del motor encara pendents

- `run-uc011-student-economic-history-no-db.php`
- `run-uc011-student-economic-technical-match-no-db.php`
- `run-uc011-student-economic-batch-no-db.php`
- `run-uc011-private-batch-pair-no-db.php`
- `run-uc011-cross-batch-source-binding-no-db.php`

Aquestes validen la reconstrucció de l'històric d'alumnes, conservació de pagaments, vinculació entre lots, reintents i publicació privada. Cap d'elles no es declara PASS sense executar-la.

## Frontera de la migració fiscal

Els CSV de C26 són **fonts preparades**, no autorització de pagar, rectificar, emetre ni importar. Segueixen pendents la revisió documental de 293 R, 81 A no-SL i 49 pagaments sense atribució externa, cinc dates, documents originals i 81 identitats no qualificades del lector (conjunt diferent de les 81 factures A no-SL). Les 121 A-SL continuen excloses. Els 17 àlies històrics no es dupliquen.

**No hi ha cap GO de producció:** pendents laboratori MySQL8, DDL/replay/postflight en còpia descartable, destí actual/ledger i permisos reals. Cap DDL/DML fiscal, cobrament, factura, AEAT, FTP, desplegament o merge a main.
