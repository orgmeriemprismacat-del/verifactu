# UC-009 — Comprovació executable local sense GitHub Actions (24/10/2026)

**Branca:** `integration/uc009-main-sync-20261024` · **PR:** #1297 (DRAFT; no merge).

## Objectiu i ordre segur

GitHub Actions no està assignant runners. Les comprovacions natives de la UC-009 ja existien, però només estaven agrupades al workflow. Aquesta entrada única és un **orquestrador**, no un worker AEAT nou ni una implementació duplicada.

Des de l'arrel d'un **checkout complet** de la mateixa branca:

```sh
php sif/scripts/run-uc009-offline.php --list
php sif/scripts/run-uc009-offline.php
```

Necessita PHP CLI amb `proc_open`, Node.js i les extensions que exigeixen els tests originals. Té un allowlist immutable de **18 comprovacions**: inventari/procedència, barreres 503 i PROD OFF, lint dels guards, contractes PHP purs amb excepció SIF real i FakePDO, proves estàtiques de la Intranet i tests Node dels manifests PAY/WEB. Cada procés retorna un codi; si en falla un, el conjunt acaba amb exit 1. Si no hi ha checkout complet, el resultat és FAIL/INFRA, no PASS.

**No executa** `run-uc009-tests.php` perquè aquest demana MySQL i inicialitza BD de test; tampoc executa scripts de worker, SOAP, migracions, FTP, flags, SMTP, HTTP ni AEAT. No permet flags arbitraris ni comandes aportades per l'operador. No és substitut del test MySQL 8, de la concurrència `FOR UPDATE`, de l'autenticació real del panell, mTLS/AEAT TEST, PRE o producció.

## Evidència i límits d'aquesta publicació

- CODIFICAT: orquestrador dins de la candidata #1297, sense modificar els serveis fiscals.
- PENDENT DE PROVA: executar les 18 comprovacions sobre **un checkout complet del HEAD resultant** amb PHP/Node. Les execucions de blobs aïllats anteriors no certifiquen el HEAD global.
- PENDENT DE VALIDACIÓ D'ENTORN: MySQL 8, doble worker, HMAC/CSRF/RBAC amb sessions reals, SOAP/mTLS AEAT TEST i instal·lació/FTP.
- PENDENT DE DECISIÓ: `PROP-UC054-QUEUE-HEAD-2026-10-18-01`; #723 i #732 continuen en els seus fronts.

**Cap canvi de política fiscal.** Panell i bridge HTTP 503, PRODUCCIÓ OFF, sense merge, DDL, FTP, SOAP, flags ni desbloqueig d'operació.
