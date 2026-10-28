# UC-053 · Detectar, investigar i resoldre divergències SIF ↔ legacy

**Estat vigent: DESENVOLUPAMENT COMPLET A MAIN**, dins el recorregut i els 17 criteris revalidats.

La [PR #1393](https://github.com/orgmeriemprismacat-del/verifactu/pull/1393) està **MERGED**.
Integració del codi verificada a `main@3fc0d618dd8d553dda7252dadea29c2206c19373`,
arbre `21e09aa9bcea87a773b8043c95326b14406b8ae2`, idèntic al de la candidata revisada.
No queda cap manca de codi propi o d'integració identificada dins d'aquest perímetre.

**Dossier vigent:** [10 · Integració i desenvolupament complet a main](10-integracio-main-2026-10-28.md).
**Evidència:** [verificació del merge, blobs, dependències i límits](../../05-proves-i-evidencies/UC-053/2026-10-28-integracio-main/README.md).

## Abast integrat

UC-053 amplia el comparador i el ledger canònics
`SIF_LEGACY / WEB / LEGACY_ENROLLMENT`: abast explícit d'1–500 inscripcions,
evidència immutable per causa, resum estructurat UC-047, pont `WEB.fact_rels`,
detall econòmic, investigació, recuperació elegible del resum i derivació UC-081.
La causa només es resol després de verificar-ne la correcció.

El contracte `UC082-ENROLLMENT-3` manté lectura, hashes i replays vàlids V2.
No migra el ledger històric `LEGACY_IDENTITY` de #918/#992.
Els casos econòmics complexos o amb prova ambigua mantenen revisió i UC correctiva
identificada. Una derivació o una referència declarada per l'operador no acredita
una correcció material executada.

| Entrada | Funció |
| --- | --- |
| `/sif/reconciliacio/` | Abast, previsualització, confirmació i consulta de lots canònics. |
| `/sif/divergencies/` | Prova congelada i actual, diagnòstic, historial, verificació, recuperació i derivació. |
| `sif/scripts/review-sif-legacy.php` | CLI privada del workflow canònic de comparació i resolució. |
| `sif/scripts/review-legacy-divergence.php` | CLI privada d'investigació; `refer` i `resolve` exigeixen `--apply`. |

## Evidència i estats separats

- **Revisió estàtica d'integració: PASS.** 123 paths del lot, 32 fitxers de codi/proves,
  67 fonts runtime, 26 promocions pendents de candidata i sis blobs propietaris
  confirmats a main. Preservats 108 paths concurrents UC-031 i el prefix íntegre
  del registre compartit.
- **Proves anteriors:** 14 suites/483 PASS i sintaxi 32/32, vinculades al codi
  `8c615767c5bd233db3850072ac8f6c1d7de2e90f`. No reexecutades durant el merge.
  El manifest PAY nou es valida estàticament: 1.294 entrades base, 1.307 compostes.
- **CI automàtica al merge verificat:** 9 checks FAIL en 8 runs, tots sense passos
  ni runner assignat. No es declara CI PASS ni s'ha rellançat cap workflow.
- **Entorn:** MySQL real, HTTP/SSO/navegador, grants, concurrència, fallades entre
  servidors i build global NO EXECUTATS/AJORNATS.
- **Desplegament:** NO. Sense FTP, migracions, activació de flags o operacions reals.

La [DEC-UC053-INTEGRACIO-2026-10-28-01](../../../00-control/01-governanca/DEC-UC053-INTEGRACIO-2026-10-28-01.md)
recull l'autorització expressa de completar i integrar. Continuen vigents les
decisions UC-047/082 i DEC-GOV-UC-DEV-2026-10-16-01; aquesta integració no aprova
cap regla fiscal nova ni l'operació dels casos derivats.

## Històric i procedència

| Document | Lectura correcta |
| --- | --- |
| [08 · Desenvolupament en candidata](08-desenvolupament-complet-candidata-2026-10-28.md) | Detall dels 17 criteris, recorregut, errors, recuperació i proves sobre els blobs publicats. Estat d'integració superat pel dossier 10. |
| [09 · Matriu de consolidació](09-matriu-consolidacio-final-2026-10-28.json) | Fotografia de 119 entrades abans del merge; les 26 promocions pendents a main estan ara verificades com a integrades. |
| [06 · Auditoria inicial](06-auditoria-consolidacio-main-2026-10-28.md) | Tall històric de main i buits detectats abans de completar el desenvolupament. |
| [07 · Matriu d'origen](07-matriu-consolidacio-2026-10-28.json) | Comparació històrica amb codi-drive/original i fronts, conservada sense reclassificar el passat. |
| [Evidència de desenvolupament](../../05-proves-i-evidencies/UC-053/2026-10-28-desenvolupament-complet/README.md) | Comandes, versions, logs i límits de les proves executades abans de la integració. |

**SUPERADA PER [10](10-integracio-main-2026-10-28.md)** la qualificació de
desenvolupament només en candidata i promoció pendent a main, exclusivament per
al perímetre integrat de #1393. Es preserven tots els SHA i resultats històrics.
Configuració, dades, QA ajornada, validació de les UC correctives i desplegament
continuen essent dimensions independents.

