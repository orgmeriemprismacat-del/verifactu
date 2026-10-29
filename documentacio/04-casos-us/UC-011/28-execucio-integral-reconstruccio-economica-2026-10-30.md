# UC-011 — Primera execució integral acreditada del processador econòmic (30/10/2026)

**Propietari:** PR #870. **Tall de codi executat:** `#870@9d417386ed746c09440203b89f96571476238a25`; `main@bb95be488c51ab96be01252af434f083fad696b6`. La migració estructural, els DDL i els claims continuen sota la PR #1410.

## Resultat executable

S'ha reconstruït el checkout de proves amb el **codi PHP exacte de GitHub**. Els fitxers antics de la Biblioteca només han servit de base de transferència: s'han aplicat els canvis dels blobs del HEAD i **s'ha exigit que `git hash-object` de cada fitxer resultant coincideixi amb GitHub**, abans d'executar-los. No s'ha usat un stub del reconstructor, ni una segona implementació del processador, ni una fixture modificada com a codi de producció.

**PROVAT amb PHP CLI 8.4.24:** `run-uc011-student-economic-batch-no-db.php` ha superat **29/29 casos en tres execucions independents**, amb **87 PASS / 0 FAIL**. Els tres logs tenen el mateix SHA-256 `2f0890318a19a1b9e29f922bde2995af3e249bef76d8f1f1db5cbd0e7d2f898f` i les tres sortides del procés tenen exit code 0. El log sanititzat queda versionat, juntament amb els SHA dels blobs i les característiques de l'entorn.

A més: `run-uc011-student-economic-history-no-db.php` **21/21**, `run-uc011-student-source-preflight-no-db.php` **22/22**, `run-uc011-private-batch-pair-no-db.php` **33/33** i `run-uc011-private-atomic-publisher-no-db.php` **8/8**. **Total d'aquesta bateria, comptant els tres runs integrals: 171 PASS / 0 FAIL.** Els tres fitxers principals passen `php -l`.

## Fitxers exactes del recorregut integral

| Fitxer de GitHub | SHA-1 de blob executat |
|---|---|
| `sif/scripts/rebuild-uc011-student-economic-history.php` | `32b70cfc1e6372a4118ad9eb313b15bedd6ae79d` |
| `sif/src/Service/HistoricalStudentEconomicReconstructor.php` | `485925c91f23a1950329cb011671edbc3479b1f8` |
| `sif/tests/run-uc011-student-economic-batch-no-db.php` | `b317caf3b762f16b42843877eff50a7e4e0ca861` |
| `sif/src/Service/HistoricalStudentPrivateBatchPairPublisher.php` | `c5ad1168b513a511932c1fcee9dc973b2646c214` |
| `sif/src/Service/HistoricalStudentHistorySourcePreflight.php` | `9e4a0b9cd2cb136bdca6784432dc10acf4565112` |

La sortida del CLI és un *read-model privat*, `fully_reconciled=false`, sense saldo autoritatiu ni escriptures a SIF. Les fixtures cobreixen pagaments SIF incomplets i distribuïts entre factures, duplicats entre DNI, aliases `00011/11`, lifecycle/orígens orfes, privadesa de rutes, HMAC, manifest, idempotència, recuperació d'un lot interromput i rebuig de dades divergents.

**Execució reproduïble (en un checkout autoritzat de la mateixa branca):**

```sh
php -d memory_limit=1024M sif/tests/run-uc011-student-economic-batch-no-db.php
php sif/tests/run-uc011-student-economic-history-no-db.php
php sif/tests/run-uc011-student-source-preflight-no-db.php
php sif/tests/run-uc011-private-batch-pair-no-db.php
php sif/tests/run-uc011-private-atomic-publisher-no-db.php
```

[Evidència JSON](../../05-proves-i-evidencies/UC-011/2026-10-30-student-economy-full-batch-29x3.json) · [log dels 29 casos](../../05-proves-i-evidencies/UC-011/2026-10-30-student-economy-full-batch-29.log).

## Actualització d'estat i NO-GO

**SUPERADA per aquesta execució** la menció dels dossiers 19–27 que deia `runner integral no executat`: aquelles afirmacions són fotografies històriques anteriors, no un bloqueig encara vigent per a aquesta suite. **PROVAT localment** el processador econòmic amb fonts sintètiques i fitxers exactes.

**Continua PENDENT:** MySQL8 real, revisió de dades històriques materials, conciliació bancària, 293 rectificatives encara no acreditades individualment, orígens/atribucions ambigüs, custòdia dels originals i permisos d'intranet. El runtime d'aquesta prova no tenia `pdo_mysql` ni `mbstring`, però aquesta suite no les requereix. La PR #870 continua en esborrany i no fusionable; #1410 manté el contracte/ordre de la migració.

**Cap** DDL, backfill, importació real, `CHARGE`, factura, AEAT, FTP, desplegament o merge s'ha executat o autoritzat per aquestes proves. No es pot declarar encara **DESENVOLUPAMENT COMPLET** de tota la UC-011.
