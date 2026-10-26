# UC-111 #1109 — execució PHP i límit d'integració (26/10/2026)

Branca propietària `fix/uc111-jasom-enrollment-atomicity-20261017`, HEAD inicial
`d2f1dd8ba6d75a6961255e080894b5c864805c7a`, sobre
`main@cf062bcf0260d551f0c0f2d6dfd4471adfbc718c` (0 commits darrere).
Dependència #1018 contrastada a `81dfe148ca6dd8d9f1e0a207184c3ac1a47a1560`,
OPEN/DRAFT, no integrada. No es modifiquen `original/` ni `codi-drive/`.

## Correcció del runner i del testimoni acadèmic

Execució inicial real amb PHP 8.4.27 CLI, imatge local `verifactu-php:8.4`
(`8edcd39082e7`), `--network none`, checkout muntat només lectura:
31 `php -n -l` correctes; 15/16 runners WEB UC111 acaben amb codi 0.
`uc111_jasom_enrollment_facts_fake_mysqli.php` surt amb codi 2 i «Requires php -n».
No era un PASS: PHP registra la classe fictícia `mysqli` incondicional abans
del `class_exists()` inicial. Es declara condicionalment, com als altres runners.

El testimoni v2 inclou també `inscripcions.INSC CURS`. L'inspector admet els
estats acadèmics 0 i 1, però un canvi entre aquests dos valors durant PAY ha de
canviar el testimoni. Es normalitza int/string i es rebutgen altres estats.
El digest només es compara dins d'un dispatch; no es desa ni es transmet a PAY,
de manera que el canvi de versió no altera snapshots persistits. Continua sense
acreditar identitat personal ni preu fiscal. La prova cobreix lectura SQL real
amb doble mysqli, canvi d'estat, paritat numèrica i estats corruptes.

Reexecució del lot: els dos lints modificats PASS; runner de fets acadèmics
**84 PASS / 0 FAIL**, coordinador integrat **57 PASS / 0 FAIL** i coordinador
aïllat **79 PASS / 0 FAIL**, tots amb `php -n`. El coordinador d'aquesta prova
encara era el del HEAD inicial; la reexecució final cobrirà també els guards nous.

Regles comercials intactes: `DEC-USOC-JASOM-SALDOS-2026-10-15-01` i DN-111-DEC-01…19.
Cap concessió, cap verificació manual nova de Secretaria. #1173 és una dependència
de procedència tècnica, no una petició d'aprovació comercial.

La matriu de proves final i les fonts/contractes absents es completen en aquest
mateix dossier amb els resultats executats. No confondre els dobles amb MySQL,
HTTP/TLS, hosting o E2E. No merge, desplegament, DDL/migracions, activació de
flags d'entorn, SMTP, Redsys o operacions fiscals reals.

## Sessions MySQL, claim et recuperació

Correcció del guard: `@@autocommit=1` i els comptadors d'instrumentació actuals
no acrediten l'absència d'una transacció iniciada quan la instrumentació estava
desactivada. Ara s'observen fil/event, es fa `SELECT 1 FROM
web_sif_integration_outbox LIMIT 1` i es torna a observar Performance Schema.
Cal el mateix `THREAD_ID`, `EVENT_ID` nou, `STATE=COMMITTED`, `AUTOCOMMIT=YES` i
instrument/consumidors actius a les dues observacions. Un event antic o absent,
`ACTIVE`, permisos insuficients, taula absent/no transaccional o canvi de fil
fallen tancats. No s'executa COMMIT, ROLLBACK, SET, DDL o canvi d'instrumentació.
L'outbox existent ha de ser InnoDB; no es crea ni modifica esquema.

El coordinador comprova la sessió també després del primer `resolve()` i abans
del claim: el proveïdor no pot deixar un claim no confirmat que torni a PENDING
en tancar-se la connexió. La disposició a REVIEW_REQUIRED exigeix sessió neta;
si no es pot acreditar, queda el claim PROCESSING ja confirmat i no reintentable.
No es confirma una escriptura de review pendent dins d'una transacció aliena.
La consulta de recuperació exigeix sessió neta abans del primer SELECT i després
de PAY, evitant dues lectures iguals d'una instantània antiga de REPEATABLE READ.
Continua retornant només classificació, sense ACK ni reenviament.

**Executat després d'aquests canvis:** 31 lints PASS i 16/16 runners WEB amb codi
0. Resultats de les suites afectades: guard **113**, coordinador integrat **63**,
coordinador aïllat **81**, recovery origin **73**, recovery preview **64**
comprovacions PASS / 0 FAIL. Dobles de mysqli/transport; **MySQL real no executat**.
El comportament d'`EVENT_ID`/transacció de lectura i permisos de Performance Schema
ha de qualificar-se al MySQL 8 del hosting abans d'activar. Un resultat offline
no acredita aquesta compatibilitat. No s'ha iniciat MySQL ni executat DDL local.
