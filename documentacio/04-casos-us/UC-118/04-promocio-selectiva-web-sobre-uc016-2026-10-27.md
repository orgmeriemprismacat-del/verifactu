# UC-118 / UC-091 — promoció selectiva de components WEB no conflictius

**27/10/2026 — CANDIDATA, desenvolupament del conjunt encara NO COMPLET; validació ajornada (issue #1368).**

Base UC-016: `427ddd7de2d6131401201d06b16ba6c4a8740c28`, propietat UC-016/UC-088/UC-130 preservada. Fonts WEB des de `integration/uc118-uc091-consolidated-academic-sif-20261027@bfa26d7efe508689b3e0608a5228b6093386423a`.

Transferència per SHA exacte de 17 helpers nous `web/inc`, 29 tests de contracte i 5 SQL de migració/diagnòstic **sense aplicar cap DDL**. El manifest WEB-runtime és la unió de 706 dependències preexistents i 17 addicions, total **723**, sense esborrar rutes antigues. Els controls UC-087/UC-107/UC-130/UC-088 de main es mantenen.

**Exclusió deliberada per evitar regressió:** no copiar `web/DescompteGrup.php`, els POST/GET, JS i formularis amb solapaments de canvis entre els dos fronts; aquests encara s'han de reconciliar abans de qualsevol integració final o marca `DESENVOLUPAMENT COMPLET`. Comparació de tres versions del monòlit WEB (base `62755589d449ea8ba2ce49a43f37bf2987e4bd74`): 44 hunks nous, 98 hunks de candidata UC118 i **40 solapaments**, especialment identitat documental i renderitzat. No es resolen amb una còpia cega.

**Les proves no s'han executat en aquesta promoció.** Els tests són font versionada, no PASS. Cap `main`, DDL, SMTP, flags, pagament, AEAT o desplegament.
