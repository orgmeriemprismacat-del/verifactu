# Lliurament documental UC-074 — 26/10/2026

**Abast:** decisió de criteri de tancament, correspondència d’UC, resum, diagrama i correu preparat a petició expressa de la responsable. No es modifica runtime ni es declara completa la integració fiscal.

## Evidència local

| Comprovació | Resultat |
| --- | --- |
| Enllaços locals nous | **21 PASS**: decisions, resum, fonts del diagrama i referències resoltes. |
| IDs/títols del catàleg | **13 PASS**: emissió, abans de cobrament, rectificativa, economia, baixa, canvi de curs, classificació, anul·lació, subsanació i incidències. |
| Graphviz | **PASS**: fonts DOT renderitzades a SVG, PDF i PNG. SVG/XML validat. |
| Diagrama | **PASS visual**: PNG 1668 × 1126, PDF d’una pàgina; iniciadors, confirmació, sortides, bloqueig i retorn a origen diferenciats. |
| Resum PDF | **PASS**: dues pàgines, font Unicode, inspecció visual de les dues pàgines; cap JavaScript ni formulari segons `pdfinfo`. |
| Correu preparat | **PASS de composició**: UTF-8 text/HTML, diagrama incrustat i dos PDF adjunts; parsing MIME i bytes dels adjunts verificats contra els fitxers. |
| Protecció de dades del repositori | **PASS**: destinatari només als artefactes locals fora de Git; no incorporat als documents o diagrames versionats. |
| `git diff --check` | **PASS**. |

Els artefactes exportats són a `/workspace/artifacts/uc074-20261026/`: `resum-criteri-tancament-uc074.pdf`, `diagrama-processos-uc074.pdf`, `.svg`, `.png`, `correu-uc074.txt`, `.html`, `correu-uc074-preparat.eml` i `manifest.json` amb SHA-256. L’EML porta `X-Unsent: 1`; no s’ha enviat.

**NO EXECUTAT — enviament de correu:** no hi ha eina/connector de correu en el catàleg de la sessió, ni client `sendmail`/`mail`/`msmtp` configurat disponible. `environment_status` amb observacions actuals no exposa secrets ni identitats de sortida preparades. No s’han llegit configuracions SMTP privades de PrisMa ni s’ha fet un enviament amb credencials d’aplicació. La manca de transport no es presenta com un correu enviat o lliurat.

**NO EXECUTAT — suites de runtime:** només canvis documentals/diagrames; els PASS dels lots anteriors continuen vinculats als seus SHA i no s’extrapolen a totes les vies UC-074. **VERIFICACIÓ D’ENTORN AJORNADA:** per quan la responsable pengi el codi, segons l’acord. Cap merge, deploy, FTP, migració ni activació.

## Contrastos i publicació

`main` reconsultat i llegit a `0c7449ca7bbe28617bc52069cd2c8d7279f95809` (increment UC-130). Els serveis fiscals consultats no han canviat; el registre de decisions compartit té noves entrades UC-130 que s’han revisat sense sobreescriure-les ni fer merge. Refs #1296/#1313/#880/#905/#908 sense canvi respecte dels SHA dels lots previs. Inventari global d’OPEN encara no verificat per l’accés API limitat.

**PASS de publicació:** nou push normal completat fins a `e092cab510f22fa4eb506a2b6111fffa9d9a933d`, amb ref remota comprovada. També queden publicats l’ajust d’abast `6f2b04400` i el registre d’autenticació `cca74d622`, la publicació dels quals havia fallat anteriorment. `main` continua `0c7449ca7bbe28617bc52069cd2c8d7279f95809`; cap merge. No s’ha alterat autenticació/política i no es dedueix accés a l’API o al correu del resultat Git. El correu continua preparat i **NO ENVIAT**.
