# UC-049 · Prova nativa del lector de confirmació fiscal de UC-069 (25/10/2026)

> **RESULTAT: PHP NATIU 19 PASS / 0 FAIL**, només sobre el lector `Uc049FiscalContactEvidenceReader`, sense servidor, BD ni enviament. Codi encara a la PR #1188 en DRAFT; aquest resultat **no** acredita el recorregut UC-049 complet.

## 1. Què s'ha executat realment

S'ha preparat una còpia local mínima dels fitxers originals de GitHub, preservats byte a byte i comprovats individualment amb `git hash-object`, i s'ha executat:

```bash
php -l sif/tests/run-uc049-contact-evidence-pdo-no-db.php
php sif/tests/run-uc049-contact-evidence-pdo-no-db.php
```

PHP **8.4.24**, `19 PASS / 0 FAIL`, `exit 0`, cap error de sintaxi. La classe sota prova, el validador de hash, la interfície, `SifException`, l'autoload i el test són exactament els blobs Git llistats a [evidència JSON](../../05-proves-i-evidencies/UC-049/2026-10-25-contact-evidence-php-native.json).

L'entorn sintètic usa `PDO/PDOStatement` subclasses sense connexió ni driver. La fixture obliga el binding exacte dels paràmetres i prohibeix qualsevol SQL d'escriptura, bloqueig `FOR UPDATE`, efecte SMTP o filesystem extern. Els warnings PHP es tracten com errors.

## 2. Cobertura efectiva

- Perfil UC-069 absent: només `PROFILE` read-only; resultat `NO_OPERATOR_CONFIRMATION_RECORD`, `NOT_PROVEN`, `send_allowed=false`.
- Perfil amb hash correcte i **exactament una** auditoria `CONFIRM_FISCAL_SNAPSHOT/SUCCEEDED`: `UC069_OPERATOR_SNAPSHOT_CONFIRMED`, però segueix `send_allowed=false`.
- Cap auditoria o dues auditories: 409.
- Substitució del nom, NIF o correu amb hash del perfil recalculat: 409.
- JSON invàlid, hash incorrecte, versió no escalar, motiu incorrecte i tipus de hash invàlid: 409.
- Duplicació de perfils, correu demanat aliè o absència d'identitat fiscal congelada: 409.
- Els últims dos errors bloquegen abans de consultar SQL.

S'ha creat el test versionat `sif/tests/run-uc049-contact-evidence-pdo-no-db.php` amb barrera `PHP_SAPI === cli` i integrat a `sif/tests/run-uc049-offline-suite.cjs` perquè es pugui reproduir sense GitHub Actions.

## 3. Límits i estat funcional

**NO EXECUTAT encara:** la suite offline completa, el runner integrat ALTA+PDF, MySQL 8, HTTP/HMAC real, PDF/QR final, SMTP de prova, navegador, host, GitHub Actions efectiva, desplegament.

**No es pot donar per implementat l'enviament UC-049:** una confirmació fiscal d'UC-069 no demostra la titularitat/representació de la bústia ni autoritza per si sola adjuntar-hi un PDF. Es manté la separació de responsabilitats UC-058 (transport/outbox/reintents), PACK #976, GRUP #1017 i manifest PAY.

**Sense merge, DDL, FTP, flags, email ni deploy.**
