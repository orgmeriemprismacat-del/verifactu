# UC004 / FAC044 — procedència de lots de factura agrupada (26/12/2026)

En mode transitori, sense activar cap flag. La decisió de cobertura continua essent DEC-INTRA-UC004-LINK-COVERAGE-2026-12-25-01. No s'afegeix cap regla fiscal ni de titularitat.

- El lector transversal `TransitionalEnrollmentFundSnapshot` admet la línia compartida CURS únicament mitjançant el mapa de membres acceptat UC069, les relacions/claims exactes i la conciliació SIF completa dels lots. L'import original per matrícula no és el net fiscal vigent ni el saldo retornable.
- La línia directa INSCRIPCIO manté la verificació anterior. Una matrícula aliena, una línia diferent, una prova absent, una reversió ambigua i una atribució incompleta continuen bloquejades.
- La inspecció per matrícula no suma els lots de tercers, encara que el cobrament sigui sobre la mateixa factura. Sense cobrament propi acreditat però amb càrrecs a la factura, es manté REVIEW.
- La PR #2349, ja integrada, és la font del romanent simple seqüencial; no se'n reimplementa el contracte ni s'estén a casos exclosos.
- No s'autoritzen amb aquest canvi rectificatives, baixes individuals de PACK/GRUP/USOC, retorns, transferències ni nous terminals. Els propietaris especialistes d'anul·lació d'edició no s'han de reutilitzar com a autorització de baixa individual.

## Evidència
PHP WASM lint del lector PASS; `sif/tests/uc004-grouped-receipt-scope-no-db.php`: 11 comprovacions de vinculació + 3 de contracte de romanent #2349 PASS. MySQL, concurrència, HTTP, Redsys i desplegament NV.

## Pendents de codi
1. Romanent agrupat/rectificat/especial: ruta UC014/UC023 i projecció atòmica amb prova de titularitat, imports congelats i exclusió de comandes pendents.
2. Baixa individual PACK/GRUP/USOC: propietari comercial, decisions de rectificació per matrícula i pagador, segregació quota alumne/entitat, aprovació i ACK durable FAC044. No confondre amb l'anul·lació d'edició CUR010.

No GO operatiu; no s'han fet escriptures en bases reals, cobraments, devolucions o canvis de configuració.
