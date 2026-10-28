# UC-035 · Publicació de la compleció v3

## Candidat i base revalidada

La implementació completa del [recorregut](07-acces-auditor-i-complecio-2026-10-28.md), inclosa la concessió temporal UC045/059 necessària, es publica a la mateixa [PR #1394](https://github.com/orgmeriemprismacat-del/verifactu/pull/1394). Les [proves finals](08-proves-complecio-2026-10-28.md) identifiquen les fonts per blob/SHA256: **1.593 PASS / 0 FAIL propis** en 21 suites, amb entorn i CI separats.

Base revalidada abans de la publicació: main `d459ac45a1407994ea21a64aa3b97f054659518d`, tree `747acb8a84cf40f0a2ed1c103eaebfc915d57ea4`. El candidat conserva les integracions UC128, UC031 i UC007/053, inclosos manifest, registre de decisions i README aliens al lot.

La branca anterior `audit/uc035-consulta-fiscal-20261028` tenia head `9fd69e3260cf097bd7bc4fd3d909aff67f48db13`. El seu historial v1/v2 es conserva a `archive/uc035-v2-20261028`, verificat al mateix SHA. La candidata es reconstrueix sobre el main revisat i només incorpora els fitxers propis d'UC035: és un rebase de la branca de treball, no un merge a main.

## Registre de publicació

Aquesta primera versió acompanya el codi que s'ha de publicar. El commit de codi, tree, diff, verificació remota i observació CI s'emplenaran amb resultats reals al commit documental immediatament posterior. No s'atribueix publicació ni CI al contingut encara local.

## Estat canònic

Implementació del recorregut completada en candidata; certificació **DESENVOLUPAMENT COMPLET** de main pendent d'integració autoritzada, d'acord amb [DEC-GOV-UC-DEV-2026-10-16-01](../../../00-control/01-governanca/DEC-GOV-UC-DEV-2026-10-16-01.md). La instrucció expressa prohibeix fer merge sense autorització. No s'ha fet merge, desplegament, FTP, migració de BD d'aplicació, concessió real ni activació de flags.
