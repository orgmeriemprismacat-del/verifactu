# UC-111 A111-01 — Conciliació amb main 19/10/2026

**Font main revisada:** `2e896a69ed75921cf65d157b1264f8590341eec5`. **HEAD font PR #1109:** `8ae83b654c763ce845dfecafec8a01b187790a5d`.
**Arxiu preservat:** `archive/uc111-pr1109-before-main-2e896-8ae83b-20261019`.
No s'ha fet merge, deploy, SQL, DDL, FTP, SMTP o activació de flags.

## Comparació i trasllat
La diferència des de `main@ae658a01e82964281ab362dd01c89dd441b589c4` fins al nou main contenia 34 commits i canvis de custòdia documental, decisions i releases d'altres UC. Cap fitxer del manifest de 26 paths de la #1109 hi solapa. El productor `web/ajax/enviarInscripcio.php` a main encara partia del mateix blob `1268f890a1018eb9e694fc6420eb4a186c57c9d9`; es conserva el writer de #1109 `642a15ab8c7aae43bb9aa4b19d578d7ecaa49ff8` i els altres 25 blobs sense copiar `original/` ni `codi-drive/`. Tots els blobs particulars del lot s'han preservat exactament.

## Dependències externes i límits
- #1018: client `web/inc/SifNoviceEnrollmentStageClient.php` (blob `db91b5a17196239670b53f40d73ed09f0285af14`), `stageCommitted(int,string,array)`, PAY `stage.php` i recovery. Continua DRAFT, no és a main. La #1109 injecta un objecte de transport que exigeix `stageCommitted`, sense copiar/activar el client de #1018.
- #915: Secretaria en branca DRAFT; #1046: concessió postpagament en branca; #965/#1044: custòdia/bridge documental en branca. No atribuir funcionalitat integrada.
- #1173 P0 **pendent de codi i decisió**: proveïdor real de persona canònica i preu/fiscalitat immutable JASOM. No substituir per DNI, USUARI Moodle, valor de formulari, hash de l'intent ni instantània de checkout posterior. El selector batch de #1109 continua sense entrada CLI ni execució autoritzada.
- DEC-USOC-JASOM-SALDOS-2026-10-15-01: el saldo promocional només es concedeix després de validació i cobrament íntegre conciliat. DEC-UC106-IDENTITAT-AUTOMATICA-2026-10-17-02 és correspondència de titular acadèmic, no acreditació fiscal de persona.
- Proves **NO EXECUTADES en aquesta reconciliació**: PHP del HEAD nou, MySQL, HMAC HTTP, dues sessions, worker, E2E i hosting. Els 62 PASS de remeses pertanyen al HEAD anterior i no es traslladen automàticament.

**Estat:** desenvolupament de matrícula/outbox/batch en PR; integració de les dependències i font d'autoritat pendents; verificació i deploy ajornats; UC-111 global NO ACABADA.
