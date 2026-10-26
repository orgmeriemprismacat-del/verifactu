# UC-075 — Crear un registre d'anul·lació

**Candidata conjunta sobre main, 26/10/2026:** [fonts #1316 + #1297, unió de
manifests i proves locals](2026-10-26-candidata-integracio-main.md). Preparada
per revisió; no fusionada, no activada i sense executar els gates d'entorn ajornats.

**Continuació d'implementació 26/10/2026:** [recorregut preparat a #1316](2026-10-26-implementacio-recorregut.md),
amb recuperació, executor auditat, UI/bridge Intranet i manifest additiu.
La fotografia inicial següent es conserva com a històric; els pendents de codi
que resol la continuació queden SUPERATS PER aquest nou dossier. Integració a
main, política/configuració real i validació d'entorn continuen pendents.

**26/10/2026 · DESENVOLUPAMENT PENDENT / NO-GO operatiu.** Auditoria independent
de `main@c9cea28632b15d041b5e1bd3fd20cf9daa1f6a45`; no hereta cap PASS anterior.
El motor i el transport existeixen a main; la frontera d'aprovació UC-074
continua en #1316 i la consolidació de recuperació/panell AEAT en #1297.

- [Recorregut, correcció, dependències, errors i proves](2026-10-26-auditoria-consolidacio.md).
- [Inventari per fitxer amb SHA, procedència i propietat](2026-10-26-inventari.json).
- [Execució local i reproduccions de dependències](../../05-proves-i-evidencies/UC-075/2026-10-26-execucio.json).
- [Política canònica R/subsanació/anul·lació/recuperació](../../06-compliment-aeat/decisio-rectificatives-subsanacions-anullacions-recuperacio-2026-10-10.md).

Prova offline del lot: `php sif/tests/run-uc075-cancellation-no-db.php`.
No executa MySQL, migracions, AEAT, SMTP, flags ni desplegaments.
