# UC-075 — Crear un registre d'anul·lació

**IMPLEMENTACIÓ INTEGRADA A MAIN:** [PR#1332](https://github.com/orgmeriemprismacat-del/verifactu/pull/1332),
merge `c9c055b642502ceab7777dc7256348061e807a30`. Verificat sobre main9755:
14/14 fitxers crítics preservats,6 runners recuperats PASS, flags OFF.
[Rebut, autorització i límits](2026-10-26-integracio-main-verificada.md).
SUPERADA PARCIALMENT la fotografia «candidata/no integrada» de sota, preservada
com a història. Configuració efectiva, validació fiscal i entorn pendents; NO DESPLEGAT.

## Tall d'implementació anterior preservat

**Continuació vigent sobre main `46da43261`, 26/10/2026:**
[finalització del recorregut i reconciliació amb el circuit comú UC-074](2026-10-26-finalitzacio-implementacio.md).
Inclou el preview/consulta i la recuperació autoritativa, la confirmació
servidor, el pont al writer aprovat i la preservació dels consumidors comuns.
**IMPLEMENTACIÓ COMPLETADA EN CANDIDATA I PROVADA LOCALMENT:**96/96 runners,
114 lints i comprovadors de fonts PASS al codi `72969168e`. Els resultats
històrics de sota conserven el seu SHA. Integració autoritzada, configuració
efectiva i proves d'entorn continuen pendents; flags OFF i sense desplegament.

La regla UC-054 de tres intents totals i incidència ja és vigent a main.
La proposta històrica d'alertes no requereix una nova ratificació per completar
aquesta implementació. Es preserven els talls següents com a històric, amb els
seus SHA i límits; els pendents de codi només queden superats amb evidència nova.

## Talls anteriors preservats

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
