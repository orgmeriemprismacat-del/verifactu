# DEC-INTRA-CANVI-OWNER-CONTRACTS-20261219 · Contractes propietaris del canvi transitori

**Data:** 19/12/2026. **Estat:** ACORDADA expressament per Meriem.

Diàleg d'autorització: davant la necessitat d'ampliar exclusivament els
contractes propietaris V5 i #1986 per no perdre reserves pròpies ni l'àmbit
fiscal, la responsable demana revisar com es feia anteriorment i, després
de la proposta explícita d'ampliació mínima, respon «fes dons».

## Abast i motiu

- Reutilitzar l'escriptor físic #1986 de lots arrel i les dues referències
  de factura; contracte explícit per al canvi UC071 amb manifest canònic
  i aprovació original independent. No reinterpretar recepcions ni canviar
  el contracte ordinari de l'API genèrica.
- FAC044 conserva la propietat de l'actualització de la seva reserva. El
  consum d'una selecció exacta en una anul·lació directa CUR-010, el
  moviment, el PREPARE i l'historial s'han de persistir al mateix COMMIT SIF.
  Mantenir les reserves alienes i la part pròpia no seleccionada.
- L'ACK de projecció WEB és posterior i separat; cap SUMA, saldo disponible,
  moneder, devolució fictícia ni consentiment addicional del pagador.
- Alternatives descartades: alliberar i tornar a reservar en transaccions
  separades, triar lots FIFO, reatribuir directament factura o IDPAG,
  reconstruir aprovacions a partir del modal, escriure diners fora de #1986,
  modificar la interfície general de Consulta alumne.
- Aquesta autorització tècnica **no** decideix una nova regla de
  rectificació, emissió de factura, tributació de despeses de gestió o
  retenció. Qualsevol nova regla fiscal continua **PENDENT VALIDACIÓ FISCAL**.

## Traçabilitat i estat

PR [#2205](https://github.com/orgmeriemprismacat-del/verifactu/pull/2205).
Codi candidat transitori DEV; aplicació parcial, no verificació MySQL/HTTP,
no desplegament, no activació, no migració executada. La confirmació global
continua NO GO fins que les dependències pendents es provin de punta a punta.

**Aclariment d'implementació:** l'excepció d'import protegit és estrictament
interna al reemplaçament de l'obligació antiga pel canvi original verificat.
No modifica proteccions de baixes o d'altres operacions, ni crea diners
disponibles. L'excedent que es queda a l'origen es reserva amb el mateix
context de destí. La recuperació llegeix l'esdeveniment FAC044 i els
moviments originals abans del projector; no repeteix el dèbit.
