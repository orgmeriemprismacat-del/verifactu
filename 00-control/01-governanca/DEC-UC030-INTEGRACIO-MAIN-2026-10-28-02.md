# DEC-UC030-INTEGRACIO-MAIN-2026-10-28-02

**Decisió de desenvolupament** — 28 d'octubre de 2026. L'encàrrec de la responsable «SI JA ESTA COMPLET INTEGRA'L AMB EL MAIN» autoritza expressament la integració del codi UC-030 quan la composició i els controls són complets. Supera únicament el veto anterior de merge del dossier UC-030; no equival a ratificar operativament la política de continuació de capçals rebutjats.

La font revisada és [PR #1391](https://github.com/orgmeriemprismacat-del/verifactu/pull/1391), `bdbb27e78d16b417d6f0f998af8822a282ed0d97`, amb [587 PASS PHP, 43 PASS JS i 18 lint PASS](../../documentacio/05-proves-i-evidencies/UC-030/2026-10-28/composicio-canonica/README.md). El contracte de prova es limita a SQLite en memòria, transports sintètics, UI de prova, i comprovació de codi. No acredita MySQL real, concurrència, AEAT o hosting.

La reconciliació de la candidata s'ha fet des de `main@8117e9524b660a9761363c1414963e0fcd8b23f4`, conservant UC031/035/053/007/128. El manifest PAY compartit incorpora **només** les sis fonts runtime UC030, preserva les 18 UC035 i conserva la resta. El registre de decisions de main incorpora la compleció UC030 sense substituir les noves decisions d'UC035.

**Seguretat i límits:** cap configuració/flag UC030 s'activa per aquesta integració; l'acció humana de revisió resta separada d'execució UC075 i de l'acceptació AEAT. Es mantenen FIFO, HOLD, idempotència, evidència i recuperació; no es reetiqueten rebutjos terminals com a SENT ni s'envien duplicats. No s'autoritza cap desplegament, FTP, migració/DDL, SECRET, nova aprovació fiscal/operativa o prova real. Les verificacions ambientals expressament ajornades mantenen el seu seguiment independent.

**Estat:** integració de codi autoritzada i candidata reconciliada; els SHA finals de merge s'acreditaran només després de verificar GitHub, sense atribuir ara un merge que encara no ha passat.
