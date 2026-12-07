# UC-029 — Crear saldo monetari

**Estat vigent, 27/10/2026:** desenvolupament del circuit d’alta completat
localment amb previsualització, aprovació del titular, consentiment, confirmació,
recuperació i revisió de saldo antic. **No desplegat ni activat.**

- [Contracte, components, pantalles, UML i límits](02-implementacio-completa-2026-10-27.md).
- [Proves locals de compleció](../../05-proves-i-evidencies/UC-029/2026-10-27-complecio.md).
- [Auditoria inicial preservada](01-auditoria-inicial-2026-10-27.md): el seu estat
  parcial és anterior al desenvolupament de pantalla/API/CLI.
- [Primera evidència de correccions](../../05-proves-i-evidencies/UC-029/2026-10-27.md).

El nou circuit de gestió resol al servidor el dret monetari d’una rectificativa
per diferències amb fons reals atribuïts. Les baixes, canvis, compres compartides
i substitucions conserven els executors de liquidació existents; conèixer un
UUID o disposar d’una factura no autoritza crear diners. Un origen ambigu o
sense prova es rebutja sense mutació, amb traça correlacionada.

L’aprovació del titular és **comptable**, amb actor/rol servidor, prova privada
referenciada i consentiment; no es dedueix de l’alumne o del receptor fiscal ni
es presenta com una verificació automàtica del banc. Les promocions JASOM
continuen fora de `credit_balance`.

La branca de UC-090/#1295 segueix essent un consumidor pendent del seu propi
expedient postcobrament. Aquest lot no en declara la integració ni el tancament.
