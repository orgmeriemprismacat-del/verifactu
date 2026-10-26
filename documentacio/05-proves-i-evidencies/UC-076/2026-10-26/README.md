# UC-076 — evidència del tall de 26/10/2026

Base `c9cea28632b15d041b5e1bd3fd20cf9daa1f6a45`; fonts corregides i tests al
commit `d1125b2344fd5e2eb8f278b3dbdb1730d0284059`. Linux, **PHP 8.4.27 CLI**,
imatge local `verifactu-php:8.4`, extensions DOM/XML/libxml/PDO/mbstring disponibles.
Contenidors amb **`--network none`** i repositori muntat **read-only**. PDO dels
tests és simulat; cap credencial de negoci, BD o servei extern s'ha utilitzat.

Els logs capturats es conserven sense retocar la sortida. Alguns contenen espais
finals emesos per `var_export` o per casos de dades com `NIF `; el control de
whitespace s'aplica al codi/documentació excloent només aquests logs.

## Resultats reproduïbles

```bash
php sif/tests/run-uc076-offline.php
```

[offline-final.log](offline-final.log): **32 PASS / 0 FAIL**, 30 mètodes de test
PHP sense BD i 2 contractes de fonts estàtics. Inclou matriu de quatre modalitats,
identitat immutable, XML/XSD i correlació de resposta, parser, tipatge textual,
fingerprint i errors transaccionals. No són 32 recorreguts E2E.

- [baseline.log](baseline.log): amb builder original i 25 tests, **23/2**;
  [offline.log](offline.log): mateix lot després del fix, **25/0**.
- [transaction-baseline.log](transaction-baseline.log): amb builder corregit,
  TransactionRunner original i 32 tests, **28/4**. Quatre fallades reproduïdes:
  BEGIN=false, COMMIT=false i error primari ocult pel rollback en dues vies.
- [lint.log](lint.log): **6/6 PHP PASS**, els dos fitxers runtime i els quatre de
  prova/runner del commit de codi.
- [existing-sif-inspector.json](existing-sif-inspector.json): inspector existent
  de només lectura, **913 PHP declarats**, cap absència/error de sintaxi.
  Ordre: `php sif/scripts/inspect-sif-code-release.php /ruta/al/repositori/sif`.
  És verificació estàtica del manifest; no certifica funcionalitat de totes les UC.

## Dependència #1316 exacta i composició separada

Checkout immutable **`404dfe239e5ec9ad9e8279b8d7bf524839007cde`**, sense superposar
fonts d'aquest lot: [7 runners i codis de sortida](owner1316-results.json),
**7/7 PASS**, 74 casos segons els recomptes dels runners. Ordres:

```bash
php sif/tests/run-uc074-aeat-origin-no-db.php
php sif/tests/run-uc074-fiscal-record-approval-no-db.php
php sif/tests/run-uc074-fiscal-record-http-contract-no-db.php
php sif/tests/run-uc074-legacy-cli-gate-no-db.php
php sif/tests/run-uc074-service-legacy-default-deny-no-db.php
php sif/tests/run-uc074-service-legacy-pdo-no-db.php
php sif/tests/run-uc074-subsanation-source-no-db.php
```

Logs individuals al mateix directori. Són guards, DTO/ACL i doubles PDO; el nom
«HTTP contract» **no significa prova HTTP real**. No s'ha executat el runner MySQL.

Una còpia temporal d'aquell checkout rep **només els sis fitxers del commit de
codi d'aquest lot**: [composed1316-final.log](composed1316-final.log), **32/0**.
És prova local de composició, sense commit, push o integració de #1316 a main.
[composed1316-offline.log](composed1316-offline.log) és el tall intermedi de 25 tests;
no sumar resultats repetits. L'intent inicial de superposar un fitxer nou sobre
un mount read-only va fallar abans d'arrencar PHP:
[composition-mount-error.log](composition-mount-error.log). Corregit preparant
la còpia temporal abans de muntar-la; és una incidència de harness, no un FAIL PHP.

[probe-owner1316.php](probe-owner1316.php) s'executa contra el checkout **sense
modificar** de #1316:

```bash
php /ruta/probe-owner1316.php /ruta/checkout-1316
```

[probe-owner1316.log](probe-owner1316.log): **tres buits reproduïts**, no tres
funcionalitats superades. Els helpers de `AeatWorkflowTest` i
`FiscalLifecycleCoverageTest` queden 403 abans de BD després del default-deny;
la projecció d'una aprovació `REGISTER_SUBSANATION` retorna null. No s'ha
executat tota la suite MySQL ni es modifica el codi propietari.

## Regressió de la dependència transaccional compartida

[shared-transaction-results.json](shared-transaction-results.json) i logs
individuals: **5/5 runners PASS**, executats amb fonts del commit de codi:

```bash
php sif/tests/run-uc055-invoice-queue-no-db.php          # 5/5
php sif/tests/run-uc055-document-queue-no-db.php         # 29/29
php sif/tests/run-uc069-persistence-no-db.php            # 23/23
php sif/tests/run-uc078-pdf-backfill-lock-no-db.php       # 7/7
php sif/tests/run-uc087-issuance-boundaries-no-db.php     # 254 comprovacions
```

No s'han ampliat aquelles UC: es verifica la compatibilitat del `TransactionRunner`
que consumeix UC-076. No extrapolar a locks, triggers, persistència o concurrència
MySQL. El commit de correcció no elimina la necessitat de reconciliar un COMMIT
incert ni garanteix que un rollback fallit hagi desfet l'escriptura.

## Procedència i límits

[pr-snapshot.json](pr-snapshot.json): SHA/estat de fonts i altres fronts.
[provenance.json](provenance.json): classificació individual, SHA Git i SHA-256,
comparacions original/codi-drive, dependències/accions i paths protegits.
[callers.txt](callers.txt): cerca completa dels callers del motor als cinc canals
canònics i `sif/`, més el checkout #1316, separant codi i tests.

**NO EXECUTAT:** suite general o MySQL (implica migracions/TRUNCATE), concurrència
real, COMMIT/ACK de xarxa real, HMAC/HTTP/CSRF/navegador, certificat/AEAT TEST,
SMTP, PDF/QR visual d'entorn i hosting. Verificacions ajornades preservades.
Cap merge, FTP, migració, flag o desplegament.

## CI després de publicar #1325

[ci-observation.json](ci-observation.json), HEAD de codi/documentació
`d914b8f09c55ba5a1ba4aff394a3a7784cc492bb`: GitHub marca **12 workflows FAIL**.
Els tres jobs examinats (UC055, SIF checks i SIF PHP MySQL) retornen `steps=[]`;
el log UC055 retorna **404 BlobNotFound**. **Causa concreta desconeguda**, sense
evidència d'una assert funcional executada. No es declara CI PASS ni s'atribueix
el resultat al codi sense logs. Sense reruns ni canvis als workflows. Aquesta
observació és datada per SHA; no certifica checks de commits documentals posteriors.
