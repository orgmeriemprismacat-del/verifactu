# WEB-DEV · UC-107 receipts i IDPAG històric — 04/11/2026

## Origen i evidència
Resultats comunicats per la responsable de WEB-DEV:
- `web_dev.inscripcions` = InnoDB.
- `web_dev.idpag_sequence` = InnoDB i `EXISTS(ID=1)=1`.
- `web_dev.uc107_enrollment_receipt` = ABSENT, consulta a la taula retorna MySQL #1146.
- La matrícula PACK ara respon `Error: no s'ha pogut confirmar la inscripció. Consulta secretaria abans de tornar a provar-ho.` (409 del catch `UC107_PACK_REVIEW_REQUIRED`), després d'avançar el preflight UC-087.
- `EXISTS(... WHERE ID=1)=1` és un booleà que indica que existeix la **fila singleton**, no diu el `LAST_IDPAG` ni el proper IDPAG. El codi `ConnexioBBDDSTMT::reserveIdPag()` escriu `LAST_IDPAG+1` sota `GET_LOCK('prisma_inscripcions_idpag_allocator')`.

## Ordre segur
1. NO repetir cap inscripció del PACK; revisar la possible alta/rebut previ sense esborrar registres. Còpia de seguretat i parada d'escriptors WEB + INTRANET abans del canvi de seqüència.
2. Crear **només a web_dev** la taula UC107 amb el DDL existent:
   `web/database/migrations/2026_10_16_uc107_enrollment_receipt.sql`.
   Confirmar taula, 4 índexs/constraints esperats, motor InnoDB i permís SELECT/INSERT/UPDATE del compte WEB. No hi ha migració de dades de rebuts antics ni reset.
3. Auditar valor `LAST_IDPAG`, màxims `web_dev.inscripcions.IDPAG` i `web_dev.respGrups.IDPAG`:
   `web/database/diagnostics/WEB_DEV_IDPAG_GLOBAL_HIGHWATER_READ_ONLY_20261104.sql`. La BD `gestio` i altres fonts històriques poden estar en altre servidor: obtenir-hi només `MAX(IDPAG)` autoritzat; no inventar un màxim a partir de `COUNT(*)`.
4. La responsable ha expressat que vol el comptador per sobre de tot l'històric, amb un marge molt superior. **La xifra de marge exacta encara no s'ha acordat**; es proposa 1.000.000 d'identificadors sobre el màxim històric verificat, subjecte a revisar capacitat de columna (la baseline WEB usa INT signat, límit 2.147.483.647).
5. Un cop verificat el màxim fora de WEB-DEV, executar, després de revisar/editar `@uc015_verified_external_max`, el script **fail-closed** `web/database/migrations/2026_11_04_web_dev_idpag_historical_headroom.sql`. El valor per defecte NULL evita qualsevol UPDATE. L'operació és monòtona, idempotent, no altera `ID=1` i fa `LAST_IDPAG = GREATEST(valor_actual, màxim_global+1.000.000)`. No fer un `UPDATE` a cegues ni pujar a prop del límit INT. Preflight i postflight independents.
6. Validar el nou límit, inspeccionar els rebuts per estat agregat i només aleshores fer una inscripció de prova controlada sense pagament real. Fins que no es faci reconciliació dels IDPAG d'origen, el marge no autoritza importar històrics amb col·lisions.

## Independent de la PR del formulari
La PR #1557 atén el JavaScript (CP, consultes duplicades, bloqueig de reintents) i no resol la falta de taules. Aquesta operació de BD ha d'anar en una PR separada per evitar fusionar silenciosament DDL amb canvis de UI.

## Estat verificable
SQL preparat en branca; cap accés SQL al hosting des de ChatGPT, cap creació de taula, cap UPDATE ni cap desplegament. Pending efectivament executar DDL i verificar valors reals.
