# Lot 2 de reorganització de 00-control

Tres documents canònics reubicats amb el mateix SHA de blob original; les ubicacions antigues contenen només un pont Markdown. Els tres documents no contenen enllaços Markdown relatius, i s'han revisat les referències literals dels 13 fitxers de `.github/` sense coincidències amb aquests noms.

| Origen | Destí | SHA conservat |
|---|---|---|
| `00-control/registre-decisions.md` | `00-control/01-governanca/registre-decisions.md` | `fcd2d814db0027437079f205cc9cf644a52b149d` |
| `00-control/pla-execucio-gestio-2026-12-31.md` | `00-control/02-planificacio/pla-execucio-gestio-2026-12-31.md` | `b36709f08062fd7b2553069cbdd1bb56f842d7e5` |
| `00-control/matriu-registres-r2.md` | `00-control/03-inventaris/matriu-registres-r2.md` | `07670b3957a80c3a6263445cc5f7ef393f8002dc` |

No es canvia el codi executable, scripts d'integració, `sif/`, `original/` ni els workflows. No es dona per comprovada l'absència de referències construïdes dinàmicament.
