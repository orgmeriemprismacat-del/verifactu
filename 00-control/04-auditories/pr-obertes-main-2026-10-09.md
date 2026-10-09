# PR obertes contra main — fotografia de triatge 2026-10-09

**Tipus:** inventari de contrast GitHub, no auditoria semàntica completa ni autorització de merge. **Repositori:** `orgmeriemprismacat-del/verifactu`. **Base observada:** `main@4ec5e5e35cbf0f6fd116aac228ed56cdadd49861` (09/10/2026).

**Abast efectivament executat:** consulta de les 32 PR obertes dirigides a `main`, metadades i comparació per SHA (`compare_commits`) de cada capçal respecte d'aquesta base. Auditoria del patch i dels riscos concrets aprofundida només a #200, #174, #267 i #271. No s'han executat proves PHP/MySQL, E2E, navegador ni s'ha inspeccionat producció com a part d'aquest inventari.

**Llegenda:** `D`=draft; `O`=oberta no draft. `Ahead` i `Behind` són commits reportats per GitHub respecte del main indicat, **no són comptadors de fitxers ni certificació de conflictes**. Una branca divergent pot ser `mergeable`, però això no demostra correcció semàntica. Les xifres canvien quan es mou `main` o el HEAD d'una PR.

| PR | Estat | Ahead | Behind | Triatge, dependències o gate principal |
|---|:---:|---:|---:|---|
| [#140](https://github.com/orgmeriemprismacat-del/verifactu/pull/140) | D | 110 | 2353 | UC-012 històrica; revisar amb #224 |
| [#143](https://github.com/orgmeriemprismacat-del/verifactu/pull/143) | O | 92 | 2353 | UC-019: revalidació selectiva |
| [#144](https://github.com/orgmeriemprismacat-del/verifactu/pull/144) | O | 81 | 2261 | UC-021: revisar flux empresa/ledger |
| [#147](https://github.com/orgmeriemprismacat-del/verifactu/pull/147) | O | 98 | 2261 | UC-016: solapament #210/#240 |
| [#152](https://github.com/orgmeriemprismacat-del/verifactu/pull/152) | O | 46 | 2261 | UC-013: revisar contra #223 |
| [#156](https://github.com/orgmeriemprismacat-del/verifactu/pull/156) | O | 57 | 2283 | UC-003: solapament #209/#211/#267 |
| [#160](https://github.com/orgmeriemprismacat-del/verifactu/pull/160) | D | 3 | 290 | UC-018: CI/E2E pendents |
| [#166](https://github.com/orgmeriemprismacat-del/verifactu/pull/166) | O | 111 | 219 | UC-004: diff històric gran; comparar amb #221 |
| [#170](https://github.com/orgmeriemprismacat-del/verifactu/pull/170) | D | 1 | 219 | UC-022: revisar contra main i #259 |
| [#174](https://github.com/orgmeriemprismacat-del/verifactu/pull/174) | O | 2 | 219 | UC-024: recovery/ledger, observacions a PR |
| [#180](https://github.com/orgmeriemprismacat-del/verifactu/pull/180) | D | 93 | 219 | AEAT: no duplicar mapper ja integrat |
| [#200](https://github.com/orgmeriemprismacat-del/verifactu/pull/200) | O | 16 | 4 | UC-020: recuperació SIF/concurrència, observacions a PR |
| [#209](https://github.com/orgmeriemprismacat-del/verifactu/pull/209) | D | 20 | 179 | UC-003: solapament worker Redsys |
| [#210](https://github.com/orgmeriemprismacat-del/verifactu/pull/210) | D | 65 | 179 | UC-016: solapament #147/#240 |
| [#211](https://github.com/orgmeriemprismacat-del/verifactu/pull/211) | D | 125 | 179 | UC-003: solapament #156/#209/#267 |
| [#212](https://github.com/orgmeriemprismacat-del/verifactu/pull/212) | D | 192 | 179 | UC-010: auditoria per UC abans d'integrar |
| [#213](https://github.com/orgmeriemprismacat-del/verifactu/pull/213) | D | 214 | 179 | UC-009: auditoria per UC abans d'integrar |
| [#215](https://github.com/orgmeriemprismacat-del/verifactu/pull/215) | D | 202 | 179 | UC-002: contrastar integracions #275/#277/#278 |
| [#216](https://github.com/orgmeriemprismacat-del/verifactu/pull/216) | D | 218 | 179 | UC-015: solapament #267/#271 |
| [#217](https://github.com/orgmeriemprismacat-del/verifactu/pull/217) | D | 215 | 179 | UC-006: auditar serveis compartits |
| [#218](https://github.com/orgmeriemprismacat-del/verifactu/pull/218) | O | 323 | 179 | UC-005: regressions/contracte documental |
| [#219](https://github.com/orgmeriemprismacat-del/verifactu/pull/219) | D | 253 | 179 | UC-007: revisar documentació i CI |
| [#221](https://github.com/orgmeriemprismacat-del/verifactu/pull/221) | D | 201 | 179 | UC-004: revisar contra #166 i main |
| [#222](https://github.com/orgmeriemprismacat-del/verifactu/pull/222) | D | 229 | 179 | UC-011: revisar identitat legacy |
| [#223](https://github.com/orgmeriemprismacat-del/verifactu/pull/223) | O | 157 | 179 | UC-013: revisar contra #152 i main |
| [#224](https://github.com/orgmeriemprismacat-del/verifactu/pull/224) | D | 142 | 179 | UC-012: revisar contra #140 i main |
| [#227](https://github.com/orgmeriemprismacat-del/verifactu/pull/227) | D | 197 | 179 | UC-014: compatibilitat fronteres de checkout |
| [#229](https://github.com/orgmeriemprismacat-del/verifactu/pull/229) | D | 334 | 179 | UC-001: NO MERGE; substituït parcialment per integracions recents |
| [#236](https://github.com/orgmeriemprismacat-del/verifactu/pull/236) | D | 221 | 179 | UC-008: frontera d'entorns/E2E pendents |
| [#240](https://github.com/orgmeriemprismacat-del/verifactu/pull/240) | D | 23 | 179 | UC-016: contractes grup compartits amb #210 |
| [#267](https://github.com/orgmeriemprismacat-del/verifactu/pull/267) | D | 10 | 35 | Redsys worker: fencing/lock; MySQL de concurrència pendent |
| [#271](https://github.com/orgmeriemprismacat-del/verifactu/pull/271) | D | 2 | 33 | PACK/GRUP gp2: cutover/links/UX i E2E pendents |

## Decisions de no fusió justificades amb revisió del diff

- **#200 (UC-020):** l'endpoint P05 retorna `ALREADY_APPLIED` quan el `VALID_DESC` legacy coincideix abans de passar per la conciliació de decisió USOC al SIF. Pot ocultar una conciliació pendent. El lock/CAS simultani multioperador encara no està acreditat. Els workflows consultats del SHA `d26520ec...` van fallar sense steps en almenys dos jobs (`37870813644`, `37870813520`); això no és PASS ni prova de fallada funcional. Comentari de revisió a la PR.
- **#174 (UC-024):** branca amb 2 commits ahead i 219 behind, toca `PaymentRepository`, sincronització de cobrament i bridge legacy; també conserva rutes documentals antigues. Recuperar selectivament amb auditoria UC-024. Comentari de revisió a la PR.
- **#267 (Redsys):** el fencing `LOCKED_BY/ATTEMPTS` redueix corrupció de cua però no garanteix absència d'efectes econòmics concurrents. Falten proves MySQL amb dues connexions, reclamació de lease >15 minuts, reintents i callbacks duplicats. Comparar amb les PR #156/#209/#211/#216 i els scripts afectats per #210/#240. Comentari a la PR.
- **#271 (PACK/GRUP):** migració browser `gp2`/cookies/303 i allowlist legacy amb tall de compatibilitat. Per disseny pot interrompre links antics en determinades configuracions, i la cookie pot durar més que un token de TTL curt. Requereix contracte de reemissió, prova Chrome/Firefox/mòbil i E2E SIF/Redsys/MySQL. Comentari a la PR.

## Regles per al següent lot

1. Per cada PR: refrescar HEAD i SHA de `main`, comparar `main...head` i revisar patch efectiu; mai integrar automàticament per absència de conflictes.
2. Identificar el propietari del cas d'ús i dependències que ja hagin entrat a `main`; separar canvis nous de codi preexistent. Per UC-001, el PR #229 és una candidata massa àmplia: no recuperar-lo íntegrament.
3. Preservar `original/` immutable, `sif/` sense duplicació, `codi-drive/` com a contrast; publicar només fitxes/UML revisats a `documentacio/04-casos-us/UC-XXX/`.
4. Executar lint, proves dirigides, MySQL i E2E segons risc; si Actions no assigna runner, registrar-ho com a `NO EXECUTAT`, no com a `PASS` ni com a regressió funcional provada.
5. Fer merge únicament després de revisar interaccions transversals, regressions i permisos. Fer-lo amb HEAD esperat i tornar a comparar la PR següent contra el `main` resultant. No assumir desplegament en producció.

**Relació amb el protocol vigent:** [protocol d'auditoria i reorganització per UC](protocol-auditoria-i-reorganitzacio-per-uc-2026-10-09.md).

**Estat d'aquest inventari:** triatge de metadades/compare real complet sobre 32 PR; revisió semàntica de la resta **pendent**. Aquest fitxer és una fotografia datada i no substitueix les revisions de les PR.