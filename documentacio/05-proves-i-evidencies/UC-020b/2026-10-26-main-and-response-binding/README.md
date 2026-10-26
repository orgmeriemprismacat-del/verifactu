# Evidència UC020 · 26/10/2026

Reconciliació de `main@c9cea28632b15d041b5e1bd3fd20cf9daa1f6a45` dins la branca de treball: `c39c915ed441cb9e39dceb2bd8dcc02a09dfcb56`. Correcció posterior: `9d3280777fefc8065ffdc558cec06307c969e619`. [Dossier 62](../../../04-casos-us/UC-020b/62-reconciliacio-main-i-respostes-finals-2026-10-26.md).

- `provenance-and-results.json`: blobs productius i tests, igualtat dels tests baseline/candidat, ordres/resultats/estat i restriccions.
- `main-reconciliation.json`: els 154 paths entrants, 151 preservats íntegrament, tres composicions manuals, manifest i 49 paths protegits.
- `baseline/`: vuit regressions sobre els set fitxers productius exactes anteriors. Els FAIL són esperats i acrediten el defecte previ; la UI s'atura a la primera asserció fallida.
- `documentary-42.log`, `node-27.json`, `secretary-ui.log`, `lint.log`, `runner-selftest.log`: candidat final, 42/27 runners, 40 casos UI, 16 lints i 7 controls del runner.
- `integration-16.log`, `uc130-pure.log`: execucions del commit de reconciliació abans del canvi de respostes; 16 runners inclòs preview66/saldo67 i 25+18+20 controls UC130.

PHP 8.4.27 sense xarxa, Node 24.19.0, dades sintètiques. Cap MySQL, DDL, flag operativa, SMTP, FTP, desplegament o merge a main. No és evidència d'HTTP/HMAC/TLS real ni tancament global de les UC.
