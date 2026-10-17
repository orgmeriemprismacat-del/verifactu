# UC-004 — Emetre factura abans de cobrar

## Revisió del 14/10/2026

**Tall:** `main@78e6878c15b86092f80fc294c69df74a97a77d6c`. **Estat:** consolidació acotada en branca, no acceptació operativa.

[Auditoria, recorregut, procedència, proves i pendents del 14/10](2026-10-14-auditoria-consolidacio-precisio-i-retirada.md).

La #822 ja està fusionada; la UI i l'API documental específiques existeixen a main, però conserven bloquejos 503. Aquest lot corregeix la precisió monetària a l'assembler UC-004 i promociona el tombstone 410 de l'emissor retirat. No restaura cap writer fiscal legacy ni activa la UI. Proves locals: 13/13 mètodes nous, 2/2 del parser existent, 2/2 sondes CLI GET/POST; MySQL/E2E/entorns no executats.

**SUPERADA PER la revisió enllaçada, amb abast limitat:** la presència de peces i els estats d'integració de les fotografies del 09/10 i del [dossier 13/10](2026-10-13-consolidacio-factures-consulta-documents-703-816.md). No se superen globalment la fitxa ni els seus criteris funcionals, no s'esborren les evidències datades i es manté el PDF crash ajornat. Les candidates obertes continuen separades de main. **UC-004 NO ACABADA; cap merge ni desplegament autoritzat per aquest lliurament.**

<details>
<summary>Antecedent íntegre del 09/10/2026 — no és l'estat actual de les PR</summary>

# UC-004 — Emetre factura abans de cobrar

**Tall de contrast:** 2026-10-09 · `main@eda2f15fb6dc3bef8a3d78313e5f86b4d905e660`  
**Estat:** **PARCIALMENT AUDITADA EN EL NOU ARBRE · NO ACCEPTADA OPERATIVAMENT**. No equival a prova, desplegament, homologació AEAT ni GO de preproducció.  
**Branca de represa:** `audit/uc-004-represa-2026-10-09`. No alterar `original/` ni `documentacio-pendent-validacio/`.

## Fonts i treball anterior reutilitzats

1. PR [#70](https://github.com/orgmeriemprismacat-del/verifactu/pull/70), [#111](https://github.com/orgmeriemprismacat-del/verifactu/pull/111) i [#134](https://github.com/orgmeriemprismacat-del/verifactu/pull/134): **fusionades**. La implementació incorporada a `main` és la base; no recuperar els seus HEAD antics.
2. PR [#166](https://github.com/orgmeriemprismacat-del/verifactu/pull/166): oberta, divergència amb `main` (comparació 09/10: 111 ahead, 233 behind); no és una integració segura.
3. PR [#221](https://github.com/orgmeriemprismacat-del/verifactu/pull/221): esborrany obert, 88 fitxers al diff i divergència amb `main` (201 ahead, 193 behind). Conté treball candidat important d'A004-P06, dels controls cross-channel i d'UML. **No fusionar completament**. Alguns fitxers compartits pertanyen també a UC-003/014/016/019/020 i AEAT.
4. La fitxa, matrius i UML històrics es conserven a `documentacio-pendent-validacio/06-fitxes-funcionals/uc-004.md` i `documentacio-pendent-validacio/07-uml-integrat/`. La seva existència no els converteix en vigents.
5. Fonts de codi: `original/intranet/ajax/alumnes/generaFacturaElectronica_Factures.php`, `codi-drive/intranet-actual/`, `sif/public/api/factures/before-payment.php`, `sif/src/Service/InvoiceBeforePayment*.php`, `sif/src/Service/InvoiceService.php`, migració UC-004 i proves existents.

## Quatre estats que cal conservar separats

| Estat | Determinació |
|---|---|
| ORIGINAL | Existeix codi original històric: el POST llegat invoca `Intranet::generarFacturaElectronica_Alumnes()`; no s'ha acreditat que sigui el desplegat. |
| ACTUAL PRODUCCIÓ | **NO VERIFICAT**: no s'han llegit manifestos d'instal·lació, hash de runtime, configuració ni evidències operatives de producció. |
| DESENVOLUPAT | **PARCIALMENT CONSTATAT** a `main`: emissió SIF, autorització interna, preview/fingerprint/confirm, claim específic i cua documental; altres peces només a la PR #221 o a còpies `codi-drive/`. |
| FINAL | Emissió fiscal verificable i segura entre canals, document PDF/QR disponible, cobrament posterior del mateix UUID i evidència E2E/concurrència/preproducció. **PENDENT**. |

## Fitxers d'aquest paquet

- [00 — Fitxa, fluxos i inventari tècnic](00-fitxa-i-inventari.md)
- [01 — Diagrames ACTUAL/FINAL contrastats parcialment](01-uml-actual-final.md)
- [02 — Traçabilitat, proves i criteris de tancament](02-tracabilitat-i-gates.md)

## Decisions d'integració del 09/10

- `sif/`: no moure ni duplicar; els serveis compartits es reutilitzen i qualsevol canvi funcional requerirà prova de regressió.
- `original/`: immutable. `codi-drive/`: evidència/versionat de contrast, **no** presumpció de producció.
- `intranet/`: **no traslladar encara** el bridge de `codi-drive/intranet-actual/` en bloc: falta inventariar includes, configuració, consumidors i el diferencial exacte respecte del que ja s'ha integrat per altres UC.
- La PR #221 aporta endpoints de polling i descàrrega UC-004 que **no figuren** al directori `sif/public/api/factures/` de `main` del tall indicat: recuperació **selectiva pendent**.
- `web/`, `intranet-alumne/` i `intranet-tutor/`: cap fitxer propi UC-004 promogut sense evidència de dependències.
- Aquest paquet incorpora únicament **documentació de contrast**, no declara proves executades ni cap merge funcional.

**Nota de coordinació:** abans de qualsevol merge, comparar de nou amb `main`, amb les PR obertes, i validar especialment `InvoiceService`, cobertura entre canals i el pipeline documental; els HEAD poden canviar per treball simultani de ChatGPT/Codex.

</details>
