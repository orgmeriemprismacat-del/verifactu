# #880 — preservar auditoria del CLI en la composició UC005

27/10/2026, Europe/Madrid. Font #880 `b3ad8d3b3ca2a1f13737737a92035287fd67de3a`, main `1597450897953a9b8f4252aebec943292a21376b`. AGENTS, registre/protocol i decisions UC005/074 consultats. Mateix encàrrec autoritzat de consolidació; cap nova regla fiscal.

La data immutable del builder i les línies del proxy continuen essent deltes necessaris de #880. Imports exactes i identitat original ja són majoritàriament a main; no es torna a copiar la PR en bloc. La comparació detecta que `preview-manual-rectification.php` de la branca antiga perdia `PaymentCliReportAudit::start` integrat a main. Es conserva el fitxer actual de main byte a byte; no es retira auditoria, gate ni cap canvi d'UC086. Builder/proxy no reimplementats aquí.

Composició selectiva amb main159 i els propietaris #1296/#1322/#1333: imports 111, identitat 30 i data 8 PASS, línies de proxy PASS, CLI safety PASS;43 runners locals finals totals. Persistència/transport sintètics; no són MySQL/hosting ni CI. Fonts i ordres al [dossier conjunt en #1322](https://github.com/orgmeriemprismacat-del/verifactu/blob/audit/uc005-consolidacio-20261026/documentacio/04-casos-us/UC-005/2026-10-27-reconciliacio-main159.md).

**SUPERADA PER aquest tall** l'atribució de proves main46 al main nou i la promoció del CLI antic que retirava auditoria. La revisió manual explícita R1/R3/R4 I/S ja és admesa per decisions UC074; no la bloqueja globalment una matriu jurídica automàtica absent. Fonts/polítiques insuficients continuen en revisió; PENDENT VALIDACIÓ FISCAL dels supòsits reals.

Original/Drive immutables; no promoció de legacy ni secrets. Codi preparat/provat en composició de candidates, no integració efectiva ni release completa. MySQL, hosting, PDF/QR/AEAT/SMTP/banc i crash ajornats. Cap merge/main/deploy/FTP/migració/flags/pins. La CI del nou SHA s'acredita després de publicar.
