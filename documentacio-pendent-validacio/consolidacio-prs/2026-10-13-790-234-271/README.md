# Consolidació de PR #790 + #234 + #271 — 13/10/2026

## Estat
**Candidata única DRAFT / NO-GO de runtime.** Aquesta PR concentra la traçabilitat i el codi font històric de les tres PR anteriors, sense enganxar versions antigues de codi-drive a WEB ni substituir serveis fiscals/pagaments actuals. No equival a fusió funcional ni prova de desplegament.

Les fonts són snapshots **complets i exactes** en arxius `.source.txt` no executables sota `sources/pr-NNN/`. El fitxer `manifest.json` enumera cada path original i SHA de blob Git. Es recomana executar `node scripts/audit/verify-pr-consolidation-790-234-271.cjs` per comprovar integritat dels 129 blobs. Els heads originals i les seves branques s'han de conservar fins a la verificació funcional i la resolució dels deltes.

| Font | Head exacte | Paths preservats | Bloqueig |
|---|---|---:|---|
| [#790](https://github.com/orgmeriemprismacat-del/verifactu/pull/790) | `b7dd0b2202d0d79875d892d71189006de82da11f` | 44 | Pagador escola: commit atòmic, fiscalitat, guard/wiring, Redsys, revocació i DDL |
| [#234](https://github.com/orgmeriemprismacat-del/verifactu/pull/234) | `a9f2108884263c9696470431a50c94ba3a4e8810` | 70 | Participants GRUP: coordinadors, journal, gateway acadèmic, fons, rectificativa i E2E |
| [#271](https://github.com/orgmeriemprismacat-del/verifactu/pull/271) | `9844c88b40909f9b4ae64872cf2a97f93e8a5461` | 15 | gp2: adaptació WEB→PAY, legacy, cookies, caducitat i navegadors |

## Ja integrat a main (no reimportar)
- **#790 → #828, #831, #833:** decisió i deute pur, guard escolar aïllat, lector de deute read-only adaptat a API canònica.
- **#234 → #829, #830, #832:** fingerprint, interfície de gateway, planificadors purs d'alta/baixa amb imports exactes, sense escriptura.
- **#271 → #763:** helpers gp2 i política de caducitat; tall de navegador encara NO connectat.

## Ordre dels treballs pendents
1. UC-006: reconciliar la part escolar **contra main actual**, proves SIF/MySQL dues connexions, callbacks tardans i estat de deute; no aplicar DDL de producció.
2. UC-016A/B: reconciliar el journal, l'actor dels replays, claims de passos, gateway acadèmic real i la baixa canònica UC-027/072; separar fiscalitat/REFUND.
3. SEC-015/gp2: portar fluxos al **WEB i PAY canònics**, sense restaurar `codi-drive/web-actual`; provar enllaços existents, caducitat, reenviament, host/referrer/analytics i Redsys E2E.

## Controls
- Cap canvi d'API pública, worker, DDL executable, flag, .htaccess actiu ni ingressos a producció en aquesta PR.
- Fonts arxivades per bytes, **no comprovacions de funcionalitat**; no convertir PASS locals històrics en GO.
- **Verificat el 13/10/2026:** 129/129 SHA de blob font = SHA de blob arxivat a #834; 44/70/15 paths, 132 fitxers nous, cap fitxer d'execució substituït, i els tres heads originals de les branques verificats. Les #790, #234 i #271 s'han **tancat administrativament com a substituïdes**, amb comentaris a cada PR i mantenint les branques font. **No** declarar-les fusionades funcionalment.
- Durant el desenvolupament, extreure lots petits a noves PR sobre main, actualitzar aquí l'estat dels deltes i mantenir la candidata única oberta fins a completar el tancament.
