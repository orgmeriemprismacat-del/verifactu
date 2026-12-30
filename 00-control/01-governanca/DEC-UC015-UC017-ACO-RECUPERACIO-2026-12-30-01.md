# DEC-UC015-UC017-ACO-RECUPERACIO-2026-12-30-01 · Recuperació de prova ACO i diagnòstic PACK/REGAL

**Data:** 30/12/2026. **Aprovació expressa de Meriem:** recuperar l'edició ACO perquè l'anul·lació era una prova, desbloquejar les inscripcions del PACK, resoldre REGAL i integrar amb main sense activar cap flag. No repetir ni eliminar intents de matrícula o pagament.

## Evidència DEV

- PACK: ref. `868988a956bc51ff`, UC015_PACK_FAILURE, HTTP 409, `Uc107MysqliEnrollmentMutexStore.php:99`, attempted=1 committed=0, build 03. Aquest punt verifica la marca d'admissió CUR010 abans de START_RECEIPTS i IDPAG. El valor anterior de l'etapa PAYMENT_LINK_PREFLIGHT no indicava l'origen real.
- ACO `2027:01:ACO`: edició activa al panell d'Intranet DEV amb una matrícula pagada. WEB: marca d'admissió correlacionada amb `3b2898c2164644e26c493d541f3bb411`; PAY: arrel CUR010_CANCEL_PREPARE/PREPARED `a6eca1b9-daa0-42b6-a349-ff3db8303eb2`. No hi ha ACK visible en la consulta facilitada. L'absència d'ACK no acredita l'absència d'efectes de les baixes, fiscalitat, reserva, Moodle o correu.
- REGAL: ref. `51c05acbca822af4`, HTTP 503 a PAYMENT_ROUTE_PREFLIGHT, SIF_GIFT_LEGACY_DRAIN_INCOMPLETE, build 04. L'entrada rebutja abans de RESERVATION. No acredita que els intents antics estiguin conciliats.

## Correctiva integrada (diagnòstic i contracte de resposta)

PACK classifica només les dues negatives acadèmiques CUR010 conegudes, etiqueta ACADEMIC_LOCKS en el punt real d'adquisició i emet una resposta explícita només abans de qualsevol receipt/IDPAG i sense resultats de COMMIT incerts. La UI conserva RID i no reintenta. La resposta genèrica de revisió segueix per a resultats incerts. REGAL registra bits efectius del WEB (no secrets) només en la negativa de la ruta; el gate, la reserva i el circuit de cobrament no es modifiquen.

Còpies privades PAY i SHA-256 actualitzats. Es preserven les diferències preexistents dels dos fitxers PACK (validació de conegut) d'altres correctives; no es promociona una dependència no revisada en aquesta PR.

## Recuperació pendent i límits

No canviar ESTAT, no eliminar la marca d'admissió, no eliminar/prepoblar ACK i no executar baixes a cegues. Cal acreditar absència de tots els efectes sota el lock d'edició i registrar el tancament explícit de la prova sense confondre'l amb un ACK d'anul·lació completada, i verificar l'alliberament en WEB i PAY. Si existeix qualsevol efecte, conciliar-lo amb el propietari original abans de desbloquejar.

No activar SIF_REDSYS_GIFT_CUTOVER_ENABLED ni SIF_REDSYS_GIFT_LEGACY_DRAIN_CONFIRMED, ni retirar el fence, ni reobrir un callback llegat retirat. Cal diagnosticar els bits efectius WEB/PAY i la conciliació d'intents antics; un bit no és una prova del drenatge. El circuit Regals no queda desbloquejat per aquesta correctiva.

## Validació

IMPLEMENTAT: classificació PACK i diagnòstic REGAL. PROVAT: comprovacions estàtiques Node focals, regressions de referència i 11 comprovacions de diagnòstic PACK, sintaxi JS. PHP/MySQL i HTTP DEV: pendents. Recuperació real ACO i REGAL: pendents; cap modificació de dades ni flag, cap nou intent. No hi ha canvi funcional d'INTRANET en aquesta PR ni canvi de criteri fiscal. No es declara desplegat ni GO.
