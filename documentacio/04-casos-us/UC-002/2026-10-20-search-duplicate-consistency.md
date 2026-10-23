# UC-002 — Coherència estricta en respostes de cerca superposades (20/10/2026)

**Estat:** correcció executiva a la branca propietària [#903](https://github.com/orgmeriemprismacat-del/verifactu/pull/903). El canvi no activa cap endpoint. Baseline `main@0e2d556e8c12c67d9f3e128f37069dbf1ea2de54`; branca existent revalidada abans d'escriure. `original/` i `codi-drive/` intactes.

## Defecte reproduït

`intranet/Uc002PaymentSearch.php::merge()` fusionava factures retornades per dues cerques SIF (DNI + matrícula, regal + factura, o número visible + referència) utilitzant la comparació PHP permissiva `$merged[$uuid] != $invoice`. PHP considera `'100.00' == 100` i `'0.00' == 0` en comparacions d'arrays. Dos snapshots del mateix UUID amb imports de tipus diferents podien semblar consistents. Com a conseqüència, es mostrava una lectura aparentment reconciliada, sense marcar 409. **No hi ha evidència que hagués generat diners indeguts**: l'entrada de cobrament continua HTTP 503 i el nucli SIF revalida.

## Correcció selectiva

- Per un UUID de factura repetit, normalitzar només el **casing del UUID** i l'ordre de claus d'objectes associatius (recursivament); no normalitzar imports, valors, tipus JSON ni l'ordre de llistes.
- Comparar amb `!==` estrictament els snapshots normalitzats. Qualsevol divergència econòmica o de camp produeix 409: cal repetir la consulta i conciliar abans d'obrir el cobrament.
- Si són equivalents, conservar la **primera instantània** i les seves claus; no substituir-la amb la segona resposta.
- Preservar `has_more`, validació d'UUID, `count`, límits de resultats i `invoice_issuance_allowed=false` en cerques sense resultat.

La normalització és una comprovació de lectura de la UI, no una font autoritativa de saldo ni una forma d'autoritzar factures. `SifPaymentWorkspace`, `PaymentRepository` i tots els writers es mantenen sense canvis. No es modifiquen decisions fiscals aprovades, credencials ni migracions. **SUPERADA PARCIALMENT** només la discrepància de tipus silenciada per `!=`; la resta del NO-GO UC-002 continua vigent.

## Fitxers i proves

- Adaptat: `intranet/Uc002PaymentSearch.php`.
- Nou: `intranet/tests/uc002-search-duplicate-consistency-test.php`.
- Adaptats: `intranet/tests/run-uc002-tombstones.sh` i `documentacio/04-casos-us/UC-002/README.md`.
- Aquest dossier actualitzat conjuntament amb el codi.

**PASS local (PHP 8.4.24):** la còpia exacta de la classe anterior a la correcció tenia blob Git `c74cba588f04d6fa9ce4f57c5d482edb2f3d8760`, comprovada amb `git hash-object` abans d'editar. S'han executat amb la classe local corregida `php -l` (2 fitxers) i **15/15** casos PHP: duplicats idèntics, ordre de claus, UUID case-insensitive, 409 per tipus `string/int/float/bool`, 409 per quantitat o estructura divergent, dues factures distintes, paginació incompleta, 502 per resposta malformada i cerca buida que no autoritza emissió. **Una primera prova va fallar** en conservar la instantània primera i s'ha corregit abans de publicar (reexecució final 15/15 PASS). No s'han executat el runner complet del checkout, HTTP autenticat, MySQL/InnoDB, navegació, CI fiable, AEAT, SMTP ni entorns.

```bash
php -l intranet/Uc002PaymentSearch.php
php -l intranet/tests/uc002-search-duplicate-consistency-test.php
php intranet/tests/uc002-search-duplicate-consistency-test.php
bash intranet/tests/run-uc002-tombstones.sh
```

**Dependències:** #929 manté el registre UC-023, #1167 el modal de notes, #1130 la seva font, #969 el worker CURS i #946 el journal WEB. Cap solapament d'aquests fitxers. 503/410 romanen intactes. Sense merge, FTP, DDL, secrets, flags, CHARGE, SMTP ni desplegament.
