# Evidència UC-023 — terminal orfe no pot validar un CHARGE

**Data:** 21/10/2026. **PR:** #1145. PHP CLI 8.4.24. Sense MySQL, xarxa, dades reals ni secrets.

## Reproducció de defecte, abans del fix

S'ha executat una reconstrucció sintètica del mètode `hasMatchingPairedAuditTrail` tal com estava estructurat en l'inspector de la branca (no era la classe completa versionada). Sortida observada:

```text
valid PASS expected=true got=true
extra orphan action terminal FAIL expected=false got=true
extra orphan SIF terminal FAIL expected=false got=true
unlinked terminal invalid key FAIL expected=false got=true
unlinked SIF terminal invalid key FAIL expected=false got=true
exit 1
```

Aquests quatre FAIL són **defectes detectats a la política anterior**, no errors acceptables en la versió corregida. No proven que hi hagi rebuts defectuosos en dades reals.

## Validació posterior al fix

Amb la lògica corregida de la funció publicada a `Uc023InstallmentEvidenceInspector.php` (blob `72436513903e5fdd88f9fcb64e589e188f5e7dfb`), reconstruïda **selectivament** en una classe mínima local, sense pretendre igualtat de bytes de la classe completa:

```text
PHP 8.4.24
php -l sif/src/Service/Uc023InstallmentEvidenceInspector.php    PASS (classe selectiva)
php -l sif/tests/paired_smoke.php                               PASS (harness local)
php -d error_reporting=-1 sif/tests/paired_smoke.php
15 PASS / 0 FAIL, exit 0
```

Escenaris: rebut vàlid, quatre terminals orfes/malformats, dues peticions completes en la mateixa correlació, segon REQUESTED absent, tipus terminal SIF inconsistent, pagament aliè complet (no invalida el nostre), terminal FAILED amb el nostre UUID (refusat), terminal FAILED sense UUID (no registra un pagament), duplicat, UUID estranger, absència de terminal i absència de REQUESTED SIF.

## Prova integrada preparada a la branca

`sif/tests/run-uc023-paired-audit-pure.php` amb blob remot `9a1b87935d6331eb9cfcbc8e9ff2330752a2c4ab` inclou **40 casos de prova definits** i s'executa dins del workflow de cobertura fiscal. No s'han executat els 40 sobre la classe sencera GitHub en aquest muntatge: cap recompte de 40 PASS acreditat. El runner pur de destí MySQL, en canvi, s'ha reexecutat amb **37 PASS / 0 FAIL** i els blobs PHP exactes, en un lot anterior d'aquesta continuació.

**NO EXECUTAT:** CLI complet, els fitxers PHP sencers de l'inspector sobre checkout real, MySQL8, 2 sessions, HMAC, entorn, banc, F1+CHARGE fiscal, SMTP/AEAT/PDF/QR, HTTP i CI amb passos útils. La verificació és només del contracte diagnòstic, no un GO de UC-023.

Sense escriptures econòmiques, migracions, flag, secrets, FTP, desplegament ni merge.

## Reexecució del runner versionat complet (21/10/2026)

**SUPERADA PER aquesta execució** la limitació de l'harness de 15 escenaris per al runner de parelles. S'ha reconstruït localment exactament el runner publicat:

- `sif/tests/run-uc023-paired-audit-pure.php` — Git blob **`9a1b87935d6331eb9cfcbc8e9ff2330752a2c4ab`**, verificat amb `git hash-object` sobre 9958 bytes.
- `Uc023InstallmentEvidenceInspector::hasMatchingPairedAuditTrail` — mètode extret de la classe publicada en el blob **`72436513903e5fdd88f9fcb64e589e188f5e7dfb`**, reconstruït dins una classe mínima local perquè el checkout complet no està accessible. Comparació programàtica de **codi del mètode sense comentaris/espais**: FNV-1a `0x550d4295`, longitud normalitzada 2135, idèntic en la font GitHub i la còpia local. No equival a una comprovació byte a byte de la classe completa.

```text
PHP CLI 8.4.24
php -l sif/src/Service/Uc023InstallmentEvidenceInspector.php  PASS (classe selectiva)
php -l sif/tests/run-uc023-paired-audit-pure.php          PASS (runner exacte)
php -d error_reporting=-1 sif/tests/run-uc023-paired-audit-pure.php
UC-023 paired action/SIF audit: 40 PASS, 0 FAIL
exit 0
```

S'han executat **els 40 casos del runner oficial complet** contra el mètode corregit funcionalment equivalent, incloent els deu negatius i positius addicionals. Abans del fix, la reproducció sintètica de cinc casos tenia 4 FAIL per falsos positius; ara aquests casos passen. **No sumar** els 15 PASS de l'harness parcial als 40 del runner.

**Limitació que es manté:** no s'ha executat la classe sencera `Uc023InstallmentEvidenceInspector.php` byte-idèntica ni el CLI complet, tampoc MySQL real, dos processos, hosting, banc, F1 MANUAL, AEAT/SMTP/PDF/QR. Els resultats de la resta d'inspectors i guards continuen vinculats als seus SHA i talls respectius.
