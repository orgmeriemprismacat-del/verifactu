# UC-087 · Evidència històrica 25/25 · guard XML 1.0 (17/10/2026)

**SUPERADA PER:** [32/32 PASS amb província estrangera opcional](2026-10-17-xml-text-pure-32-pass.md). Aquest document preserva el primer tall executat i els SHA anteriors; els 25 casos originals **formen part** dels 32 finals.

**Execució real primer tall:** PHP CLI 8.4.24 Linux sense DB ni xarxa, `php` i `php -n`: **25/25 PASS, 0 FAIL** en ambdues invocacions; `php -l` de classe i runner PASS. Files temporals del contenidor confrontats amb GitHub mitjançant `git hash-object`.

- `sif/src/Service/FiscalTextXmlGuard.php` en el primer tall: Git blob `410dc17de2c46044972b5e273413f1be8cb463d4`.
- `sif/tests/run-uc087-xml-text-pure.php` en el primer tall: Git blob `9c6f0f6f85f44672d3d45e51d01a5cfad811b71a`.
- 11 casos positius: text normal/accentuat, àrab, ciríl·lic, combinacions i XML escapable (`&`, `<`), espais XML legals dins de text.
- 14 casos negatius: `null`, número, text buit, NBSP, format invisibles, NUL, U+0001, U+000B, U+FFFE, U+FFFF i UTF-8 il·legal.

**Control negatiu reproduït:** amb la comprovació original només de presència Unicode, una cadena visible amb NUL o U+FFFE era classificada com a no buida; el primer guard XML la rebutjava.

**NO EXECUTAT en aquest primer tall:** runner complet de freeze/validator (aleshores 31 asserts addicionals preparats), mapeig XSD, PDF, HTTP, MySQL, AEAT i DEV/PRE/PROD. Les ampliacions posteriors de província opcional, blobs i 7 tests són documentades a l'[evidència vigent](2026-10-17-xml-text-pure-32-pass.md).
