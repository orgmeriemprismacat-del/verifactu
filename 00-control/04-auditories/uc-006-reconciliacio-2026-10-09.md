# UC-006 — Punt de control per al Codex general (09-10-2026)

**Branca exclusiva de documentació:** `audit/uc-006-baseline-verificada-2026-10-09`. **Base:** `main@6912af0207c4125d2244aacb022a9bba4e628d25`. **Candidata funcional anterior:** [PR #217](https://github.com/orgmeriemprismacat-del/verifactu/pull/217), branca `audit/uc-006-reconciliada-2026-10-08@92c232a06dbc3f8ca504b4afbc281e79dd043251`, DRAFT i divergent. **Decisió:** NO MERGE de #217 fins a rebase/reconciliació selectiva i proves.

## Paquet actual

- `documentacio/04-casos-us/UC-006/00-auditoria-reconciliada-2026-10-09.md`: quatre estats, troballes P1/P2, evidències i criteris d'arxiu.
- `documentacio/04-casos-us/UC-006/01-fitxa-funcional-i-tracabilitat.md`: fluxos d'operació, actors, permisos i accions per pantalla, codis i proves.
- `documentacio/04-casos-us/UC-006/02-uml-actual-main-i-final-candidat.md`: diagrames classes, seqüència, activitats i estats separant main de #217.
- `documentacio/04-casos-us/UC-006/03-proves-evidencies-i-gates.md`: 18 proves pendents, CI failure sense detalls de passos, gates i no-go.

## Prioritat immediata

1. Reconstruir selectivament sobre el `main` del moment d'integrar el canvi `ECONOMIC_PENDING` i l'executor econòmic de #217 sense perdre diffs de #223 (UC-013) i #234 (UC-016A/B).
2. Verificar DDL, FK, saldo, procedència i idempotència; mantenir `original/` immutable i `codi-drive/` com a còpia de contrast.
3. Coordinar UC-074/UC-005 per evidència fiscal i font autoritativa de devolució Redsys. NO permetre baixa/canvi acadèmic abans del commit econòmic.
4. Fer funcionar runner/CI i obtenir logs reals; tests MySQL/concurrència/E2E/PRE amb SHA i evidències; producció NO VERIFICADA.
5. Només després: migrar selectivament adaptadors modificats a `intranet/`, revisar consumidors/assets, documentar ruta definitiva i preparar PR funcional petita. No traslladar `sif/`.

## Exclusió de feina d'aquest PR documental

No modifica PHP, JS, CSS, SQL, workflows o infraestructura; no arregla cap P1 executable; no afirma que els UML hagin estat verificats en runtime. Un merge documental no allibera cap bloqueig funcional ni autoritza un deploy.
