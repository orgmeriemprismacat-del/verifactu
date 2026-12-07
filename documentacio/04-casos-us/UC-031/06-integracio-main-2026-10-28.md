# UC-031 — Desenvolupament complet integrat a main

**DESENVOLUPAMENT COMPLET**, per al recorregut de subsanació del registre d'una factura expedida immutable correcta, incloent rebuig conegut, aprovació, execució, recuperació, continuació FIFO i consumidors operatius. No queda cap pendent de codi o integració conegut dins d'aquest perímetre.

## Integració efectiva i autorització

La responsable ha autoritzat expressament: «completa la implementacio fins a donar el cas d'us com a DESENVOLUPAMENT COMPLET. SI JA ESTA COMPLET INTEGRA'L AMB EL MAIN». [DEC-UC031-INTEGRACIO-2026-10-28-01](../../../00-control/01-governanca/DEC-UC031-INTEGRACIO-2026-10-28-01.md), registrada abans de la fusió.

GitHub ha confirmat la fusió ordinària de [#1392](https://github.com/orgmeriemprismacat-del/verifactu/pull/1392). La PR consta closed/merged; s'han rellegit el ref de main, el commit i l'arbre resultant.

| Referència | SHA |
|---|---|
| Main anterior a la fusió | 673c94ab332e6495ce823fa0c101b76b0896b46b |
| Cap autoritzat i fusionat de #1392 | 9820d754085b3ddfdb972fde1d1347d5abcedd18 |
| Commit de fusió a main | ef345ce3bc0a1d329a9bc6b85d808d1dcbf14bcc |
| Arbre integrat, idèntic al de la candidata revisada | 780313b27196c2d6fd48e0582e5ef0edc8efff2f |
| Commit de runtime amb les proves locals acreditades | e968050c02b6359412f54076e95b99b3f57641da |

La reconciliació ha preservat els 28 paths de main incorporats per UC128 i les addendes canòniques del registre de decisions. El delta de #1392 respecte del main previ conté els 105 paths previstos; no fusiona en bloc #1316/#1296/#922/#924. La procedència publicada dels quatre fronts continua registrada a l'[inventari final](05-consolidacio-implementacio-2026-10-28.json).

## Comprovació de l'arbre integrat

[Rebut de verificació a main](../../05-proves-i-evidencies/UC-031/2026-10-28-integracio-main/main-integration-verified.json):

- **123/123 blobs de les fonts executades** coincideixen amb el manifest de proves.
- **185/185 blobs dels fitxers necessaris inventariats** coincideixen amb la candidata revisada.
- Les tres classes noves i el manifest PAY són presents. El manifest conserva el blob `68d8c775dd6a28e6184f06e8ef1115964e958ecd`, amb 1.294 entrades.
- El ref de main incorpora la fusió i el seu arbre és exactament el preparat abans del merge.
- La preservació del registre contra el main previ ha passat el checker canònic: [log](../../05-proves-i-evidencies/UC-031/2026-10-28-integracio-main/decision-register-preservation.log).

Aquestes són comprovacions estàtiques de Git i de bytes. **No s'han repetit les bateries runtime durant la integració.** Els PASS locals s'atribueixen als hashes i entorns de les [evidències d'implementació](../../05-proves-i-evidencies/UC-031/2026-10-28-implementacio/README.md); no es converteixen en proves noves ni en PASS d'entorn.

## Contracte integrat i límits

El [contracte complet](04-desenvolupament-complet-2026-10-28.md) resol F-01/F-02/F-03/O-01: font coherent amb REJECTED/DEAD_LETTER; selecció de marques vinculada a existència remota acreditada; certificat auditat atòmic; FIFO compartit; PENDING/0 mantingut en revisió; recuperació sense duplicació ni pèrdua del terminal conegut. Factura, imports, línies i documents immutables es preserven. El certificat no significa acceptació AEAT ni tanca incidències o allibera HOLD.

**SUPERADA PER aquesta integració efectiva** la qualificació «complet en candidata / pendent d'integració» dels talls anteriors d'UC031. Els informes, logs i SHA inicials es conserven com a història; no esborrem els FAIL previs ni els convertim retroactivament en PASS. La certificació segueix [DEC-GOV-UC-DEV-2026-10-16-01](../../../00-control/01-governanca/DEC-GOV-UC-DEV-2026-10-16-01.md).

| Dimensió | Estat |
|---|---|
| DOCUMENTAT | Regla, recorregut, errors, procedència i integració reconciliats |
| IMPLEMENTAT / INTEGRAT | Complet al SHA de main verificat |
| DESENVOLUPAMENT COMPLET | Sí, exclusivament per al perímetre UC031 declarat |
| PROVES LOCALS HISTÒRIQUES | PASS als seus hashes i entorns; logs preservats |
| PROVES RUNTIME NOVES EN LA INTEGRACIÓ | NO EXECUTAT; fonts sense canvis |
| CI REMOTA | No acreditada; workflows failure amb jobs inspeccionats sense passos |
| VALIDACIÓ FISCAL OPERATIVA / ENTORN | PENDENT / NO EXECUTAT |
| DESPLEGAMENT / FTP / MIGRACIONS / FLAGS | No executats ni autoritzats |

La incidència [#1389](https://github.com/orgmeriemprismacat-del/verifactu/issues/1389) pot tancar-se com a implementada i integrada després d'aquesta comprovació. Els seguiments [#1309](https://github.com/orgmeriemprismacat-del/verifactu/issues/1309), [#712](https://github.com/orgmeriemprismacat-del/verifactu/issues/712) i [#723](https://github.com/orgmeriemprismacat-del/verifactu/issues/723) es mantenen per a configuració, dades/evidència coherents, MySQL/InnoDB, concurrència, identitat/hosting, HMAC/TLS, navegador i AEAT/SMTP/PDF d'entorn. No es declara complet globalment cap altre perímetre UC074/075/076/077/054.
