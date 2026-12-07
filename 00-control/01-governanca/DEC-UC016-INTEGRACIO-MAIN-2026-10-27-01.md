# DEC-UC016-INTEGRACIO-MAIN-2026-10-27-01 — Integració de la UC-016 base

**Estat de la decisió:** ACORDADA. **Data:** 27/10/2026. **Autorització expressa:** «integrala a main» de la responsable del projecte, després de confirmar el desenvolupament complet en candidata. **Abast:** UC-016 base, cobrament de GRUP ordinari d'un curs/edició (3–500 participants), fraccions successives i un únic receptor fiscal per CHARGE.

## Regla acordada
Integrar a `main` el codi existent i complet de la UC-016 base, preservant les decisions i els canvis posteriors de les UC-015/049/058/078/080/087/088/091/107/111/118/130. **La validació d'entorn es realitzarà després de publicar el codi**, com ja està registrada a la [issue #1381](https://github.com/orgmeriemprismacat-del/verifactu/issues/1381), i no impedeix classificar el desenvolupament com a complet.

**No autoritza:** desplegament FTP/PAY/WEB, DDL real, canviar flags, TPV/Redsys real, SMTP real, AEAT, producció, multireceptor en un únic CHARGE, noves regles fiscals, UC-016A/B ni validació fictícia. Les regles vigents DEC-FRAC-2026-10-11-01..06 i de receptor fiscal únic continuen intactes.

## Mètode i alternativa descartada
No es fusiona directament l'historial apilat #1350 → #1367 → #1372: el seu HEAD és antic respecte de `main` i importaria/alteraria modificacions d'altres fronts. S'ha triat una **reconciliació selectiva sobre `main` amb SHA i blob Git reals**. Per a rutes sense canvis a main des del punt de tall, es recuperen els blobs exactes de la candidata; on hi ha divergència, es conserva el codi nou de main i s'incorporen únicament les garanties encara absents. Els manifests són una unió additiva, sense suprimir cap dependència de main.

**Referències fixades abans de construir la candidata neta:**
- Punt de tall comú: `85f5205795b3e4051810d6a3d2fc499ae1733cfb`
- `main` observat: `5520b7068aa463cd9082d84aad70c413f9fd37e2`
- UC-016 font: `#1372@f08e1d72ec649066f18cc37935db5a17fc0d6e27`
- Integracions dependents ja a main: PR [#1380](https://github.com/orgmeriemprismacat-del/verifactu/pull/1380) (UC-118) i [#1382](https://github.com/orgmeriemprismacat-del/verifactu/pull/1382) (UC-091).
- Dossier: [UC-016/44](../../documentacio/04-casos-us/UC-016/44-integracio-selectiva-main-2026-10-27.md)

## Traçabilitat d'estats
**DOCUMENTAT i IMPLEMENTAT:** desenvolupament complet del perímetre UC-016 base en la branca font, després portat a una candidata neta per fusionar amb main. **PROVAT en l'arbre final / VALIDAT entorn / DESPLEGAT:** NO acreditats per aquest treball; QA ajornada a #1381. El resultat efectiu del merge es confirma exclusivament amb la resposta de GitHub i el SHA de `main`, no amb aquest document.
