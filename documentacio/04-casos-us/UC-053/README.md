# UC-053 · Detectar, investigar i resoldre divergències SIF ↔ legacy

**Integració a main autoritzada expressament:**
[DEC-UC053-INTEGRACIO-2026-10-28-01](../../../00-control/01-governanca/DEC-UC053-INTEGRACIO-2026-10-28-01.md).
La fusió i el SHA efectius s'han de comprovar a la PR #1393; aquest avís supera
només la prohibició anterior de merge. La fotografia de candidata següent es
conserva fins a registrar la verificació d'integració.

**Dossier vigent de la candidata:**
[08 · Desenvolupament complet en candidata · 28/10/2026](08-desenvolupament-complet-candidata-2026-10-28.md).
La qualificació **DESENVOLUPAMENT COMPLET EN CANDIDATA** correspon al perímetre
definit en aquest dossier, amb 483 comprovacions PASS i el codi publicat al commit
`8c615767c5bd233db3850072ac8f6c1d7de2e90f` de la
[PR #1393](https://github.com/orgmeriemprismacat-del/verifactu/pull/1393).
El SHA de publicació i les proves definitives s'identifiquen al dossier i a
l'[evidència de desenvolupament](../../05-proves-i-evidencies/UC-053/2026-10-28-desenvolupament-complet/README.md).

El tall inicial es va revisar a `ebc252d5fbe687741405b14262c1feddb821b272`.
La candidata final es compon sobre `main@673c94ab332e6495ce823fa0c101b76b0896b46b`,
després de preservar la integració concurrent d'UC-128 i el seu registre de decisions.
La candidata no està fusionada ni desplegada. Les proves d'entorn estan
ajornades; no s'han executat migracions ni activat flags.

## Regla vigent i abast

La [DEC-UC053-COMPLECIO-2026-10-28-01](../../../00-control/01-governanca/DEC-UC053-COMPLECIO-2026-10-28-01.md)
recull la instrucció de completar el desenvolupament i conserva les decisions
d'UC-082 i UC-047. UC-053 amplia el comparador i el ledger canònics
`SIF_LEGACY / WEB / LEGACY_ENROLLMENT`: captura les fonts d'un conjunt explícit
d'1–500 inscripcions, conserva una causa per item, exposa la prova congelada i
la situació actual, permet la recuperació elegible del resum mitjançant UC-047
o la derivació traçada a UC-081, i exigeix reverificar la causa abans de resoldre-la.

El contracte nou `UC082-ENROLLMENT-3` incorpora resum estructurat UC-047, pont
`WEB.fact_rels` i detall econòmic amb components canònics. Manté la lectura,
els hashes i els replays vàlids de `UC082-ENROLLMENT-2`; no migra el ledger
històric `LEGACY_IDENTITY` de les PR #918/#992. Els casos complexos o amb prova
ambigua continuen en revisió amb un servei correctiu identificat.

## Entrades i documents del lot

| Entrada o document | Funció |
| --- | --- |
| `/sif/reconciliacio/` | Comparació canònica: abast, previsualització, confirmació i consulta de lots. |
| `/sif/divergencies/` | Investigació per causa, prova congelada i actual, historial, verificació, recuperació elegible del resum i derivació. |
| `sif/scripts/review-sif-legacy.php` | CLI privada del workflow canònic de comparació i resolució. |
| `sif/scripts/review-legacy-divergence.php` | CLI privada d'investigació; `refer` i `resolve` exigeixen `--apply`. |
| [08 · Dossier de desenvolupament](08-desenvolupament-complet-candidata-2026-10-28.md) | Disset criteris revalidats, recorregut, errors i recuperació, contractes, dependències, configuració i límits de prova. |
| [Evidència de desenvolupament](../../05-proves-i-evidencies/UC-053/2026-10-28-desenvolupament-complet/README.md) | Resultats finals PASS / FAIL / NO EXECUTAT, fonts i execucions del lot candidat. |
| [06 · Auditoria inicial](06-auditoria-consolidacio-main-2026-10-28.md) | Tall històric al SHA de `main`, correcció inicial del consumidor i pendents identificats abans de la continuació. |
| [07 · Matriu d'origen](07-matriu-consolidacio-2026-10-28.json) | Comparació històrica de codi canònic, `codi-drive`, `original` i fronts relacionats, amb procedència. |
| [09 · Matriu final de consolidació](09-matriu-consolidacio-final-2026-10-28.json) | 119 entrades, blobs de la candidata i dependències. Distingeix codi compost de promoció pendent a main. |

**SUPERADA PER [08](08-desenvolupament-complet-candidata-2026-10-28.md)**, només
per al delta implementat i publicat en aquesta continuació: la qualificació de
pendent de desenvolupament del resum versionat, detall/pont WEB, investigació,
derivació i declaració del runtime del tall 06. Els documents 06/07 es conserven
íntegres amb els seus SHA i resultats. Aquesta referència no altera l'estat
històric de `main` ni supera els pendents d'integració, dades, configuració,
entorn o validació fiscal de les UC correctives.

