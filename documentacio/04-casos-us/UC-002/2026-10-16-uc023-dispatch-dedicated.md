# UC-002 → UC-023 — Derivació dedicada de fraccions (16/10/2026)

**Canvi a la PR propietària #903**, sobre `1b674027f3358bd9896fc9a142f2569ff3b03a37`. Receptor/connector a #929, commit [`28289e9004adef212c078ba75b03e0a1150735fb`](https://github.com/orgmeriemprismacat-del/verifactu/commit/28289e9004adef212c078ba75b03e0a1150735fb). No és una segona pantalla ni un segon writer. Cap merge o activació.

## Canvi de consumidor

Després de la mateixa sessió/ACL/CSRF, relectura SIF, decisió i buildPaymentPayload de #903, `is_installment === true` usa SifInternalInstallmentClient::registerWorkspace. La resta conserva SifInternalApiClient::registerPayment. ISSUE_AND_PAY i APPLY_CREDIT no es modifiquen.

El connector UC-023 és una dependència explícita. Si manca el fitxer o la configuració d'entorn/path no és vàlida, l'AJAX retorna 503 abans del dispatch. No es fa fallback silenciós a la ruta genèrica. Les primeres línies de l'AJAX continuen retornant 503 incondicionalment.

El payload no es reconstrueix: es conserven clau INTRANET|PAGAMENT|COMMAND, actor del servidor, mètode i data normalitzada, matrícula, factura, import i referència. El receptor UC-023 preserva el mateix hash i usa el mateix InstallmentEnrollmentFundAllocationService que register.php, dins la transacció i abans de l'auditoria positiva. No hi ha F1 nova ni segon CHARGE per canviar de ruta.

SifPaymentCommandResult i la relectura de #903 no es modifiquen: ACK ambigu exigeix recuperar el rebut, cap segon POST automàtic; relectura fallida no elimina un UUID confirmat; reús implica mutation_performed=false.

## Proves i abast

- `php intranet/tests/uc023-command-routing-test.php`, amb mòdul #929 i mbstring nativa: **15 PASS**. Inclou projector/constructor real del workspace → validador SIF amb mateixa estructura i hash, transport doble, resultat/reús/timeout/relectura, binding de les dues derivacions i 503 CLI.
- `php intranet/tests/uc002-command-result-test.php`: **21 PASS**, regressió prèvia sense canvis.
- Dos PHP d'aquest canvi amb lint PASS; 12 PHP del lot coordinat amb lint PASS.
- #929: 24 tests SIF, 52 comprovacions legacy, 18 de connector/configuració i 10 de signatura canònica capturada sense xarxa.
- **NO EXECUTAT:** cos de l'AJAX per HTTP després de la barrera, sessió/ACL/CSRF amb BD, HTTP/TLS/HMAC/nonce real, MySQL, transaccions/rollback/concurrència, navegador, SMTP, PDF/AEAT i entorn. Les fixtures de creació/replay/lot a MySQL s'han afegit al receptor, no executat.

El test de consumidor retorna exit 2 si manca el mòdul de #929. És una combinació explícita de branques de desenvolupament, no una afirmació d'integració a main.

## Estat

**SUPERADA PER aquest lot** la manca de connexió de fraccions del workspace a l'API dedicada, només en aquestes branques. El transport compartit de #852 roman intacte; #929 el reutilitza per API pública, sense duplicar HMAC/HTTP.

Continuen els pendents propis de #903: notificació manual/modal, projecció acadèmica WEB, shell/modal/fonts sense factura i altres circuits. Variants compartides/lifecycle de #702 romanen separades. Les regles aprovades DEC-FRAC-2026-10-11-01/05 i DEC-GOV-2026-10-11-01 no canvien.

Cal integrar les peces #929/#903 i validar configuració/dades/proves d'entorn abans d'autoritzar el cutover. Els 503/410 es preserven. No s'ha fet merge, desplegament, FTP, migració ni activació de flags.
