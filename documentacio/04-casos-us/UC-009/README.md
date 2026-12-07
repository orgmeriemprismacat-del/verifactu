> **REVALIDACIÓ 24/10/2026 — CANDIDATA ACTUAL:** [consolidació sobre main sense merge](2026-10-24-reconciliacio-main-candidata.md), branca `integration/uc009-main-sync-20261024`, successor selectiu de #1147. Es preserven els documents del 18–21/10 com a fonts històriques; qualsevol afirmació de «candidata única #1147» queda **SUPERADA PER aquesta revalidació** quant al destí de publicació, no quant a la procedència. Panell 503, PROD OFF, sense execució AEAT ni proves d'entorn.\n\n# UC-009 — Remissió AEAT, operació i recuperació de la cua

**Certificació estàtica del subrecorregut UC-009, 21/10/2026:** [estat del desenvolupament de la branca candidata](2026-10-21-certificacio-desenvolupament-branca.md). Distingeix codi compost del worker, ledger, les dues conciliacions i UI preparada (503) de decisions fiscals externes, proves ajornades, integració a main i desplegament; no equival a GO PRE/PROD.

**Actualització de desenvolupament 21/10/2026, només en PR #1147:** [coherència de les banderes de revisió terminal AEAT](2026-10-21-proteccio-revisio-terminal.md) i [evidència de 25/25 proves PHP pures oficials sobre SHA exactes](../../05-proves-i-evidencies/UC-009/2026-10-21-projeccions-revisio-terminal-local.json). El resum del 18/10 inferior és una fotografia històrica: consultar [el manifest viu de la candidata](2026-10-18-manifest-integracio-selectiva.json) per als SHA i recomptes vigents. La UC global continua NO INTEGRADA a main; 503 i PROD OFF.



> **SUPERADA PER aquesta revalidació del 18/10 només l'expressió «Entrada vigent del lot» del 14/10:** [candidata d'integració única i estat de codi](2026-10-18-consolidacio-integrada-pendent-merge.md) i [manifest dels 73 fitxers font](2026-10-18-manifest-integracio-selectiva.json). Branca integration/uc009-consolidacio-selectiva-20261018 creada sobre main@6d7e5b1195bd6b6c7a79166f973bcdd3b176fec6. Les PR #1026/#995/#979/#975/#877 i les dependències #924/#922 s'han reunit com a **candidata**, no fusionades a main. 65 fitxers font exactes, 8 adaptats i documentació pròpia; dos punts d'entrada encara HTTP 503 incondicional. Manifest PAY compost amb 967 entrades preservant main recent i quatre classes AEAT noves; preflight de capçal/HOLD i vista inactiva preparats, però PROP-UC054 pendent de ratificació. Sense GO de desplegament/AEAT o tancament de #723/#732. El detall del 14/10 i tots els seus SHA/proves es preserven a continuació com a antecedent. Continuació 19/10: [classificació dels 45 paths #213](2026-10-19-reconciliacio-font213.json), runtime PAY actual de 968/124/676 fitxers i nova prova FakePDO del guard fiscal (codi escrit, execució pendent).

**Tall de revisió:** `78e6878c15b86092f80fc294c69df74a97a77d6c`, 14/10/2026. **Base de publicació recontrastada:** `7cb5a00398477989263df7ad8bc51eb1a85dcbe8`.

**Estat:** consolidació selectiva de codi i documentació, amb proves locals acotades. **UC NO TANCADA; panell HTTP 503; cap GO d'activació o desplegament.**

## Entrada vigent del lot

[Auditoria, recorregut, comparació de fonts, diagnòstic de menú i pendents](2026-10-14-auditoria-consolidacio-menu.md). La implementació nova és el diagnòstic de lectura a `intranet/`, no un nou worker ni l'activació de la pantalla. El ledger, el transport i les dues reconciliacions canòniques es preserven.

[Resultats i pins de les fonts executades](../../05-proves-i-evidencies/uc009-consolidacio-2026-10-14/resultats.json) · [reproductor amb verificació prèvia dels blobs](../../05-proves-i-evidencies/uc009-consolidacio-2026-10-14/comprova-lot.php) · [sortida local](../../05-proves-i-evidencies/uc009-consolidacio-2026-10-14/execucio.log).

## Regla vigent i antecedents conservats

La [decisió del ledger AEAT](06-decisio-ledger-aeat-release-main-2026-10-12.md), `DEC-AEAT-UC009-2026-10-12-01`, manté destí TEST/PROD, release, evidència ancorada i reconciliació sense reenviament. Consultar-la conjuntament amb el dossier del lot, no convertir una prova de lectura en autorització fiscal.

**SUPERADA PER la revisió del 14/10/2026, només quant a estat d'integració:** la fotografia de `main` i de les branques del [09/10](00-auditoria-reconciliada-2026-10-09.md) i la qualificació de candidata DRAFT del [13/10](2026-10-13-consolidacio-panell-aeat-notificacions-331-820.md). Les PR #774 i #825 ja estan fusionades al tall nou. La pantalla i el bridge de #825 continuen bloquejats incondicionalment. Es conserven els documents íntegres, les evidències datades i tots els pendents no revalidats; **no se supera globalment la seva fitxa/UML ni es declaren resolts #723/#732**.

Les fonts històriques continuen a `documentacio-pendent-validacio/06-fitxes-funcionals/uc-009.md` i als documents UC-009 d'UML històric. Aquest índex no els promociona en bloc ni acredita que tots els diagrames coincideixin amb el codi actual.
