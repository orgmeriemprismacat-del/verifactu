# UC-020b · Lectures PDO silencioses i confirmació de COMMIT incert

25/10/2026, Europe/Madrid. Continuació de la **PR #1317**, sense merge, DDL, flags, FTP ni desplegament.

**Referències fixades abans dels canvis:** main `175bb506144a2b13223f310a83e5a79e8eb4536f`; HEAD #1317 `4767f3e0695a81291a66a4281f32c76a0aec8920`. Reconsultats registre/AGENTS i issue #1304 amb comentaris: cap nova aprovació documental, fiscal, de permisos o consentiment. **Codi corregit:** `de55834ef89abdb198535f1da2b9e484bdc84e13`.

## Errors reproduïts i correcció executable

### Writer WEB: absència falsa i duplicació

`web/inc/UC020bPendingEnrollmentWriter.php` tractava `fetchAll=[]` amb SQLSTATE `HY000`, buit o desconegut com a absència de rebut/matrícula. La mateixa clau acadèmica podia arribar a un nou INSERT malgrat no haver-se verificat la lectura d'idempotència/duplicats. Els errors de `prepare/fetch` previs a BEGIN tampoc es normalitzaven a 503.

Ara els lectors comproven SQLSTATE i forma del resultat; només `00000`/`02000` són acceptats. Prepare/execute/fetch/fetchAll tècnics donen 503; cap intent d'INSERT davant de lectura incerta. S'han conservat SQL, imports, selecció, mutex UC107, claus, catàleg i resultats de negoci.

### COMMIT i recuperació: resultat desconegut no és absència d'escriptura

Una excepció de COMMIT, fins i tot després de quedar durable, podia propagar-se com a error PDO genèric/503, en lloc del 409 de reconciliació que ja s'aplicava al retorn `false`. El writer WEB, el journal i el finalitzador/stager SIF han reproduït el defecte amb els **mateixos tests** contra les classes exactes de l'HEAD anterior en un arbre temporal independent.

- WEB normalitza retorn false i excepció de COMMIT a `UC020B_WEB_COMMIT_UNCERTAIN`/409 tant a l'alta com al replay. Una fallada de rollback o d'alliberament del mutex també obliga reconciliació, sense afirmar rollback ni èxit.
- `sif/src/Service/SensitiveDiscountCommitAcknowledgement.php` concentra la confirmació del commit en deu serveis UC020b, **17 punts de commit**, i conserva els missatges neutres anteriors. No modifica dades, no decideix permisos ni repeteix transaccions. `rollbackBestEffort()` no permet que una excepció de neteja substitueixi la resposta de commit incert, ni evita intentar la neteja de la segona BD.
- Aplicat a binder, registre de cas, staging, lock d'intake, outbox, journal, reconfirmació, WEB CAS, verificador de rebut i finalitzador. El stager també conserva 409 si falla RELEASE_LOCK després del commit.
- Proves before/after modelen el resultat real: el commit pot no haver passat o haver deixat rebut/operació/journal durable. El reintent amb **la mateixa clau** acaba amb una sola matrícula/rebut, operació/beneficiari o feina de projecció; un replay del finalitzador reutilitza DONE.
- El helper és dependència explícita al manifest i als includes dels serveis, també per als runners sense autoload. No hi ha provider permissiu ni cap nova política de cobrament.

## Proves natives del tall final

PHP 8.4.27, Node 24.19.0, contenidors PHP sense xarxa ni credencials de negoci. Cap MySQL iniciat ni DDL executat. Els arbres de baseline són còpies de treball temporals amb les classes de producció exactes de `4767f3e...`; els tests ampliats són els del candidat, no una reconstrucció de la lògica productiva.

| Prova | Baseline #1317 anterior | Candidat |
| --- | --- | --- |
| Writer provisional FakePDO | **70 PASS / 22 FAIL** | **92 PASS / 0 FAIL** |
| Journal FakePDO | **47 PASS / 3 FAIL** | **50 PASS / 0 FAIL** |
| Finalitzador FakePDO | **47 PASS / 2 FAIL** | **49 PASS / 0 FAIL** |
| Stager WEB→SIF FakePDO | **63 PASS / 5 FAIL** | **68 PASS / 0 FAIL** |
| Nou helper commit/rollback | No existia | **23 PASS / 0 FAIL**, sense reintent automàtic |
| Bateria `php sif/tests/run-uc020b-offline-suite.php` | 39 runners al tall anterior | **40 runners PASS / 0 FAIL** |
| Node UC020, incloent Secretaria i dependències | 27 runners al tall anterior | **27 runners PASS / 0 FAIL** |
| Lint PHP del delta | — | **18 fitxers PASS**, més revalidació dels 2 fitxers de staging després del seu últim canvi |
| Selftest del runner documental | — | **7/7 PASS** |
| Runner HMAC/cURL | — | **2/2 PASS**, 32+15 comprovacions ja incloses a la suite documental |

[Evidència, hashes Git de cada fitxer i logs baseline/final](../../05-proves-i-evidencies/UC-020b/2026-10-25-commit-recovery/). Els logs previs es conserven com a fotografia del seu tall; no se sumen als resultats finals. Els tests d'ACUM0/1, UC107 i UC116 del primer tall continuen referits als seus blobs: **49 paths protegits de main encara byte-idèntics**. No s'atribueixen noves execucions a suites no repetides.

## Estat i límits

**IMPLEMENTAT EN BRANCA i PROVAT EN DESENVOLUPAMENT** al commit indicat. Aquestes correccions no depenen d'una nova decisió comercial; fan efectiu el contracte ja existent de fail-closed i recuperació per clau estable.

Es mantenen els pendents exactes del [dossier de consolidació](../UC-020/2026-10-25-consolidacio-tecnica-main.md): provider privat de set closures, consentiment, qualificació provisional INSCRIPCIO/IDPAG0→checkout, fence intercanal, polítiques documentals/retenció/rols, notificació neutra i validació fiscal. No s'han substituït amb defaults.

MySQL/concurrència/COMMIT de xarxa real, HTTP/CSRF/HMAC/TLS, navegador, SOAP, Redsys, SMTP, factura/PDF/QR/AEAT i E2E continuen **NO EXECUTATS**. Les proves FakePDO no acrediten aquests entorns. PR revisable, sense GO de merge o d'activació.
