# Migració pilot de control: registre per SHA

Aquest lot fa una **reubicació** de 9 fitxers Markdown i manté un pont Markdown a cada ruta d'origen. No canvia els continguts originals, conservats a la nova ubicació amb el mateix SHA de blob.

| Origen antic | Ubicació canònica | Blob SHA original |
|---|---|---|
| `00-control/pla-de-treball.md` | `00-control/99-historic/pla-de-treball.md` | `3313875e48d8bcd9ea9228e7da02dc1f0de99dca` |
| `00-control/guia-xat-pont.md` | `00-control/99-historic/guia-xat-pont.md` | `ee7756ec484feb0ba55e91f1bad0d4abd0f9102b` |
| `00-control/mapa-xats.md` | `00-control/99-historic/mapa-xats.md` | `d1d79cca8045174cb40cd0e296fa52a1d16cea5a` |
| `00-control/estat-projecte_2026-09-20.md` | `00-control/99-historic/estat-projecte_2026-09-20.md` | `9cecb50cb0728d499592a593ea548be7f7f859da` |
| `00-control/registre-decisions_2026-09-20.md` | `00-control/99-historic/registre-decisions_2026-09-20.md` | `5809ac075d2a4e53ed3b296d66cf483c13c40e2e` |
| `00-control/pla-mvp-2026-12-31.md` | `00-control/99-historic/pla-mvp-2026-12-31.md` | `7f7b67e5ee6bee97908883875a3ee742c777dcde` |
| `00-control/pla-reorganitzacio-repositori-2026-10-08.md` | `00-control/02-planificacio/pla-reorganitzacio-repositori-2026-10-08.md` | `c21269bd171405cc907cf157c141dc22bc1e1791` |
| `00-control/proposta-divisio-control-2026-10-08.md` | `00-control/02-planificacio/proposta-divisio-control-2026-10-08.md` | `103cf972578fe082fb761590b4c91f2ebb6a4ff2` |
| `00-control/inventari-estructura-i-dependencies-documentals-2026-10-08.md` | `00-control/03-inventaris/inventari-estructura-i-dependencies-documentals-2026-10-08.md` | `850b1a176ce48bb9b37aee5ac1f78505d73654a7` |

Els ponts a l'origen són fitxers nous amb contingut diferent. Aquesta operació no modifica `sif/`, `original/`, scripts ni workflows. No autoritza desplegaments.

**Comprovacions exigides abans de fusionar:** les nou noves ubicacions han de tenir el SHA original; els nou ponts han d'enllaçar al destí; `00-control/README.md` ha de referenciar el nou pla canònic. Els documents històrics poden mantenir rutes antigues literals com a evidència de les decisions datades.
