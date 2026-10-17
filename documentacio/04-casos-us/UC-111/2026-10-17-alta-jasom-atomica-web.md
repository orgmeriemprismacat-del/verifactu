# UC-111 A111-01 — matrícula i estat JASOM atòmics (candidat WEB)

**Data:** 2026-10-17 · **Base exacta:** `main@e61fb18b00840cf59219fb6d20077e73304e186c` · **Blob escriptor d'origen:** `31d3dcfc6195232a8b50dab12d74b49c3f5fec5e`.
**Àmbit:** només l'alta `JASOM` amb `novell=yes`, dins l'escriptor WEB vigent. Cap canvi de preu, benefici, pagament, fiscalitat, SMTP, identificadors o regla de secretaria.

## Incidència reproduïble en el codi anterior

L'escriptor `web/ajax/enviarInscripcio.php` feia `COMMIT` de `inscripcions` i del rebut UC-107, i només **després** feia `INSERT INTO recent_titulat (ID_INSC)`, amb `bind_param('d')` i sense comprovar l'`execute()`. Així es podia declarar una matrícula confirmada sense la relació de validació de docent novell; la repetició d'un rebut UC-107 antic també podia ocultar l'orfandat.

La versió històrica `web/database/bootstrap/web_dev_2026-10-10.sql` defineix `recent_titulat` **MyISAM**, mentre que `web/database/schema-next/web_dev_greenfield_2026-10-10.sql` la defineix **InnoDB**. Les dues contenen `VALIDAT` amb valor inicial `0` i `ID_INSC` **indexat però no únic** al candidat actual. Sense inspeccionar el motor físic de cada base de dades no es pot prometre rollback.

## Implementació candidata

- El helper `web/inc/Uc111JasomEnrollmentLink.php` comprova **inscripcions + recent_titulat InnoDB** amb `information_schema.TABLES` després d'obtenir el mutex acadèmic però **abans del journal/claim UC-107, reserva IDPAG i SMTP**. Si falta una taula, es detecta un altre motor o l'esquema no és consultable, es rebutja en tancat (`UC111_JASOM_INNODB_REQUIRED`).
- Dins la transacció WEB que ja insereix `inscripcions`, snapshots de preu i el rebut UC-107, insereix `recent_titulat(ID_INSC,VALIDAT) VALUES (?,0)` amb paràmetre **integer** i exigeix una fila afectada. No obre ni confirma cap transacció pròpia.
- Si falla `prepare`, `execute` o `affected_rows`, es dispara l'excepció i s'aplica el **rollback transaccional existent** de l'escriptor. El journal/SMTP pre-INSERT de la UC-106 segueix sotmès al procediment de revisió; no s'intenta enviar correus de nou ni regenerar IDPAG a cegues.
- Si el token UC-107 ja té un rebut confirmat, s'exigeix exactament **una** fila `recent_titulat`, amb `VALIDAT` cru canònic `0/1/2`. Si en falta, n'hi ha dues o l'estat és corrupte, es retorna incidència per revisió, **sense crear cap nova fila ni una nova matrícula**.
- L'absència de `UNIQUE(ID_INSC)` en els esquemes revisats exigeix diagnòstic de duplicats i una decisió de migració posterior; aquesta PR **no executa ni pressuposa DDL**, i es recolza en el mutex UC-107 només per l'escriptor auditat. No es pot garantir que altres escriptors històrics respectin el mateix contracte.

## Proves i evidències

`web/tests/uc111_jasom_atomic_link_offline.php` revisa selecció JASOM, motors, recompte exacte de files escrites, estats cru de replay i ordre de preflight → transacció → vincle → rebut → COMMIT → confirmació. **46 PASS** locals (PHP 8.4.24) amb el helper exacte de la PR i **un scaffold estructural sintètic**, no el PHP complet del writer. `php -l` del helper i del runner: **PASS**. La comparació estàtica del writer real amb la versió modificada és independent i conté 12 invariants PASS. El runner íntegre sobre l'escriptor real publicat i el lint del writer complet encara necessiten una còpia completa del checkout, i les proves MySQL 8 amb dues sessions, fallada INSERT, timeout/SMTP/commit incert i hosting **NO EXECUTADES**.

L'SQL `web/database/diagnostics/2026_10_17_uc111_jasom_atomic_preflight_readonly.sql` és només lectura; no prova ni aplica l'esquema físic per si mateix.

## Coordinació / no-go

- **#1018** té el receptor de staging WEB→PAY; requereix identitat del titular i preu fiscal congelat, però aquest lot **no invoca PAY** ni simula cap alta SIF.
- **#973, #978, #1052, #1000** comparteixen o modifiquen el writer WEB. Han d'incorporar **aquest delta atòmic una sola vegada**, preservant els canvis de preu temporal, prova sensible i codis promocionals. Cap merge/rebase automàtic en aquesta PR.
- **#915** secretaria; **#965/#1044** document privat; **#970/#1061** consulta; **#1046** concessions postpagament: sense canvis.
- **NO-GO** fins a inspeccionar motors i dades reals, preparar/autoritzar eventual conversió a InnoDB o restricció única, verificar el comportament dels errors i les proves integrades.

**Estats:** DOCUMENTAT sí · IMPLEMENTAT en branca sí · PROVAT parcialment offline · VERIFICAT entorn NO · DESPLEGAT NO.

## Ampliació de proves: doble mysqli executable, sense BD

El runner addicional `web/tests/uc111_jasom_atomic_link_fake_mysqli_offline.php` executa **els tres mètodes de connexió del helper PHP exacte**, amb una classe `mysqli` sintètica carregada només sota `php -n`. Injeccions per `prepare/execute/store_result/bind_result/bind_param`, recompte 0/1/2, InnoDB/MyISAM, replay absent, duplicat i corrupte, i verificació de tancament dels statements. **71 PASS / 0 FAIL** locals en PHP 8.4.24 `php -n`, sense connexió real. El runner rebutja entorns on `mysqli` ja està carregat (SKIP amb exit 2, no fals PASS).

Els **46 PASS** anteriors són del helper pur més un scaffold *sintètic* de l'escriptor; **117 comprovacions executades** en total, però no són 117 comprovacions contra el writer GitHub íntegre ni una prova MySQL de rollback. Les **12 invariants estàtiques** sobre el writer remot constitueixen una evidència separada. `php -l` als tres PHP locals del helper/runners: PASS. S'eviten dades, pagaments i SMTP reals.


## Forward-port selectiu des de `main@dcc8e9ebe39fe9284de4cdaab741a9121389e89f`

S'ha incorporat `main` a la **branca Draft #1109**, amb un merge commit que conserva com a primer pare el HEAD previ de la PR i com a segon pare `main@dcc8e9ebe39fe9284de4cdaab741a9121389e89f`. No s'ha escrit ni fusionat res a `main`. El writer base `web/ajax/enviarInscripcio.php@`1268f890a1018eb9e694fc6420eb4a186c57c9d9 ja incorporava UC-020 temporal, oferta acumulada/apilada, contractes de curs/tarifa i UC-019/107; aquests blocs han quedat íntegres. Només s'han reintroduït preflight, replay i insercions atòmiques JASOM+outbox abans de l'actual COMMIT, i s'ha retirat la inserció legacy posterior. La prova estructural exigeix 22 invariants incloent les noves proteccions UC-020. No és una prova de MySQL/HTTP.
