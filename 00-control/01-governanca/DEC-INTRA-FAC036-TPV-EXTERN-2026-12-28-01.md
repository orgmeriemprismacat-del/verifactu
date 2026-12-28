# FAC-036 · TPV extern sense notificació original

**Encàrrec de Meriem (28/12/2026):** completar el registre manual del TPV extern amb font de cobrament autoritzada, integrar a main, mode transitori i sense activar cap flag.

## Decisió i límits

- Reutilitzar l'únic operador privat ja autoritzat del panell PAY de recuperació de pagaments. No delegar l'acreditació bancària al formulari ordinari d'INTRANET. L'operador contrasta el rebut liquidat amb el banc i la prova comercial custodiada, inclosos hash SHA-256, referència única, hora, import, comerç, terminal, IDPAG, ID_INSC i NIF. L'evidència és humana acreditada, **no** notificació signada ni importació automàtica del banc.
- Primera cobertura: CURS ordinari amb un únic membre i titular fiscal de la matrícula, saldo WEB/SIF reconciliat, import no superior al pendent, sense altres intents, titularitats o antecedents no conciliats. PACK/GRUP, USOC, REGAL, multipagador i combinacions no conciliades continuen a REVIEW. Circuit independent: es conserva l'autorització històrica existent.
- Preview i confirmació CSRF amb prova exacta, un CHARGE REDSYS / RECONCILIATION i arrel d'atribució original, sense crear factura ni comandament/intent/notificació. Transacció SIF, claims i projecció absoluta WEB durable, recuperable per la mateixa prova. Reutilitzar el compte dedicat de projecció Redsys existent; mai el lector compartit com a escriptor. Reutilitzar el terminal fiscal històric per assignar el rebut o emetre la F1 corresponent sense registrar-lo de nou. Bloquejar discrepàncies posteriors, ordre/àlies, referència bancària i prova comercial ja consumits.
- La recepció posterior d'una notificació del mateix rebut requereix revisió; no reexecutar la cua ni duplicar el moviment.
- Alternativa descartada: enregistrar l'import com a transferència, generar una notificació sintètica o donar autoritat a l'entrada lliure de Secretaria.
- Migració **additiva** 2026_12_28_000097_manual_external_tpv_receipt.sql a sif_dev prèvia al desplegament; no backfill. Cap flag creat, canviat o activat; les barreres i l'accés privat existents continuen vigents. No GO operatiu: falta validar PHP/MySQL natius i el circuit complet DEV.
- Referències d'INTRANET del 28/12: 422 de draft preview (contrast amb la correcció #2524), 503 de comprovació vinculada amb PAY ref 3b2c1a9b532df0c5, i 503 UC111/UC042. No són prova de causa arrel de PAY. Cal revisar els logs de PAY i repetir en la revisió desplegada.

## Evidència de codi

Lint PHP WASM i sintaxi JS, JSON i vuit suites pures de factura manual/TPV/projecció PASS. La prova FAC044 compartida va requerir actualitzar la dependència local RefundRegistrationProjectionBaseline a la versió exacta de main; amb aquella versió, tant main com el projector modificat passen la mateixa prova. No s'ha executat MySQL ni HTTP DEV.

## Proves a DEV (pendents)
1. Rebut extern verificat de curs ordinari: preview sense CHARGE, confirmació amb un únic CHARGE i arrel, WEB ACK; repetició amb la mateixa prova sense duplicat.
2. Prova parcial i total, dates WEB, factura prèvia i factura posterior; comprovar que el terminal fiscal reutilitza el UUID_PAYMENT, línies, PDF i correu. Comprovar que no es fa cap càrrec automàtic.
3. Prova negativa: àlies de DS_ORDER, mateixa referència bancària, hash comercial duplicat, import excedit, NIF no coincident, matrícula amb altres intents, callback tardà i PACK/GRUP/USOC/REGAL.
4. Simular error WEB després del commit SIF i reintentar amb la prova exacta. La resta de terminals no han de consumir el rebut abans de l'ACK.
