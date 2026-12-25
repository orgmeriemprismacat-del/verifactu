# DEC-INTRA-CONSULTA-V12-SHELL-2026-12-25-01

**ACORDADA**, Meriem, 25/12/2026: revisió de paritat original/V12, correcció dels bloquejos de consulta i sidebar antic, integració amb main mantenint mode transitori i sense activar flags. Continuació de DEC-INTRA-CONSULTA-V12-READ-2026-12-25-01, no supersessió de decisions fiscals.

Implementació: shell autenticat únic, ACL actual, lector WEB segregat, missatges i diagnòstic de cerca. La fallada del journal acadèmic opcional no acredita absència de coincidències: només es mostren coincidències històriques amb avís explícit de cerca parcial; cap fallback a operacions antigues, cap accés sense ACL. Es preserven triggers de negoci i gates. Proves offline Node; PHP/MySQL/HTTP i visual DEV pendents. Cap desplegament ni activació. NO GO operatiu fins a QA física. [Dossier i flags](../../documentacio/05-proves-i-evidencies/INTRANET/2026-12-25-consulta-alumne-v12-shell-cerca.md).
