# UC-029a · Commit, reconciliació i integració autoritzada

La responsable ha autoritzat explícitament «fes commit i merge amb el main doncs»:
DEC-UC029A-MERGE-2026-10-27-02 al registre canònic.

- Commit d'implementació: `5421e1cbe`.
- Main incorporat: `0250a89b0a23af2a9180bfdfd51030052afe4d4a`.
- Commit de reconciliació: `826c023c9054d581610682c99d700511ca6f16b6`.
- PR d'integració: [#1351](https://github.com/orgmeriemprismacat-del/verifactu/pull/1351).

S'han conservat els canvis UC081/UC088 de main, inclòs el control
`PaymentSingleRecipientGuard` a PaymentRepository. Els dos conflictes d'índex
s'han resolt conservant les entrades de totes les UC. Inventari SHA actualitzat.

Proves repetides sobre aquesta composició: [72 PASS / 0 FAIL PHP/MySQL/HTTP](../../05-proves-i-evidencies/UC-029a/2026-10-27-main-reconciled-tests.log)
i [45 comprovacions Chromium PASS](../../05-proves-i-evidencies/UC-029a/2026-10-27-main-reconciled-browser.log).
No són resultats de CI remota ni de hosting. L'estat efectiu i el SHA de fusió
es consulten a la PR; aquest document registra el candidat validat abans de fusionar.
Les notes anteriors de «checkout sense commit/main» són el tall històric previ.
Hosting, desplegament, DDL i activació d'entorns continuen fora d'aquesta autorització.
