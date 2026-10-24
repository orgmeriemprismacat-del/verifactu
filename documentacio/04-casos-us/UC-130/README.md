# UC-130 — Dossier de Gestió de grups (Intranet)

**Estat a 24/10/2026:** UC numerada provisionalment; funcionalitat aprovada **parcialment**; model/pantalla encara **en disseny**, no implementats. Cap document d'aquest lot no implica un merge o desplegament.

## Fonts i abast

- [01-proposta-gestio-administrativa-grups-2026-10-24.md](01-proposta-gestio-administrativa-grups-2026-10-24.md): document funcional originari a PR #1301.
- [03-fitxa-funcional-pantalla-2026-10-24.md](03-fitxa-funcional-pantalla-2026-10-24.md): especificació de pantalles, funcions i itineraris completa per a Codex.
- [04-contractes-fronteres-dades-2026-10-24.md](04-contractes-fronteres-dades-2026-10-24.md): ports, dades conceptuals, coherència comercial i fiscal, errors i recuperació.
- [05-matriu-proves-acceptacio-2026-10-24.md](05-matriu-proves-acceptacio-2026-10-24.md): cobertura i proves necessàries, encara no executades per aquesta documentació.
- [06-encarrec-implementacio-codex-2026-10-24.md](06-encarrec-implementacio-codex-2026-10-24.md): instrucció reutilitzable per a una nova sessió Codex.
- [07-decisions-pendents-2026-10-24.md](07-decisions-pendents-2026-10-24.md): preguntes amb ID i impacte; **no aprovades**.
- [08-index-uml-2026-10-24.md](08-index-uml-2026-10-24.md): 15 diagrames PlantUML, fonts renderitzables sota [uml/](uml/).

## Traçabilitat

- Decisió **aprovada però encara en branca**, DEC-UC118-UC130-PREVISUALITZACIO-GRUP-2026-10-24-01; PR [#1301](https://github.com/orgmeriemprismacat-del/verifactu/pull/1301).
- Implementació tècnica aïllada de preview, **no integrada a main**: PR [#1310](https://github.com/orgmeriemprismacat-del/verifactu/pull/1310); dossier 02 propi d'aquella PR, no duplicat en aquest lot.
- Seguiment [issue #1299](https://github.com/orgmeriemprismacat-del/verifactu/issues/1299). Repositori main auditat en aquesta sessió: 175bb506144a2b13223f310a83e5a79e8eb4536f.
- Prerequisits: UC-091, UC-107, UC-118 (#1287), UC-112, UC-016/016a/016b (#1099/#976), UC-021, UC-088, UC-006. No duplicar codi PAY/SIF d'aquestes branques.

## Captura proposada

La captura aportada el 24/10/2026 mostra «Gestió de grups», «Grup - Escola Exemple», 3 participants de Curs 1 i Curs 2 amb 80 + 80 + 120 = 280 EUR i quatre accions: «Afegir participant», «Recalcular preus», «Modificar imports», «Preparar pagament». **És un esquema amb imports ficticis; no és una pantalla ja implementada**. La creació d'una agrupació, retirada de participants, historial, confirmació de proposta i separació de saldo fiscal s'han d'especificar encara que no apareguin al mockup.

**Nota d'històric:** l'antecedent UC-118 no autoritza implementar multi-curs a WEB, aplicar preus automàticament ni crear una factura única per grup. Aquestes interpretacions queden SUPERADES PARCIALMENT per la decisió #1301 i els contractes fiscals vigents.
