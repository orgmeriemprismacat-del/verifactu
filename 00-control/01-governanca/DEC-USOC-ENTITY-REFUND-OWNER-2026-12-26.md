# DEC-USOC-ENTITY-REFUND-OWNER-2026-12-26

UC-013 / UC-004 / FAC-044 — propietari monetari de la quota d'entitat USOC.

En DEV transitori qualificat, la devolució de la quota de l'entitat usa el seu
compte de factura SIF independent. No és un moviment del lot del participant.
El propietari bloqueja el flux de matrícula, el cas de finançament i la factura;
verifica la relació USOC_ENTITY i el snapshot emès, la reserva TPV i les
assignacions úniques confirmades. Rebutja els diners històrics atribuïts a lots
de matrícula, els pagaments compartits o impropis i els excessos. El circuit
central de pagaments no permet evitar el propietari amb una devolució genèrica.

UC-013 reutilitza el mateix propietari al preflight i a l'execució monetària,
amb la clau i l'auditoria existents. No es dispara una transferència ni s'acredita
un reintegrament bancari: cal una referència de devolució registrada per l'operador.
Les rectificatives continuen al propietari fiscal existent. Si hi ha una caiguda
després del commit monetari però abans del checkpoint UC-013, es requereix
conciliació; no es registra una segona devolució.

No es modifica cap flag, cap runtime secret, cap esquema ni el mode existent.
El camí legacy queda intacte fora del DEV qualificat. Proves de sintaxi PHP i
contracte pur de saldo; validació MySQL, recuperació i UI pendents de migració.
La creació dels expedients FAC-044 des de l'executor individual PACK/GRUP/USOC
continua pendent; aquest canvi no acredita aquest circuit.
