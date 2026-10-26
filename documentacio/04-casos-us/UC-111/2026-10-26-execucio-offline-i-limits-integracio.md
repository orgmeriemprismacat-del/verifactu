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
