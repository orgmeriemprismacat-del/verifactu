# Gestió de diners · Reassignació d’entitat USOC

Proposta de PR. Sense fusió, desplegament, migracions ni activació. PENDENT VALIDACIÓ FISCAL i DEV.

Des de la matrícula de destí, obriu «Reassigna la quota de l’entitat USOC». Introduïu la matrícula d’origen del mateix alumne i reviseu la proposta. Conserveu la referència. Només s’accepten una F1 original amb un cobrament confirmat íntegre, expedient de baixa UC013 resolt sense devolució, rectificativa íntegra, mateix NIF d’entitat i una altra F1 pendent del mateix import. Cap crèdit o lot de matrícula. No s’ha de confondre l’acord de conservar amb el consentiment per a la reassignació.

## Custòdia independent

L’operador envia la sol·licitud de signatura a la custòdia ja configurada per FAC044. El signant ha de comprovar factures, cobrament, titular, consentiment exprés i expedient. La intranet no signa. El fitxer privat de només lectura és `usoc-entity-transfer-<request_id>.json` al directori d’aprovacions. Conté `payload` i `signature`, tots dos en base64. La signatura SHA-256 cobreix els bytes JSON originals del payload. Camps obligatoris:

- `schema` amb valor `FAC044_USOC_ENTITY_APPROVAL_V1`, `request_id`, `scope_sha256` de la revisió.
- `entity_consent` booleà cert, `approval_ref` amb la referència documental.
- `valid_from` i `valid_until` en UTC amb format `Y-m-d H:i:s.u`. L’extrem superior queda exclòs.

El resum signat incorpora actor, referència, ambdues matrícules i casos, factures i empremtes, rectificativa, cobrament físic, import, titular, versió de l’expedient, contracte i situació WEB. Qualsevol canvi requereix revisió. El justificant consulta els dos esdeveniments d’auditoria i els pagaments originals i de destí. Una operació confirmada es pot consultar per referència encara que caduqui la signatura. No s’executa una segona aplicació.

## Validació pendent

1. Executar `php sif/tests/fac044-usoc-entity-transfer-no-db.php` i les proves PHP FAC044. Revisar la disposició del modal amb Chromium.
2. En DEV qualificat, revisar una parella real autoritzada. Verificar que la revisió no escriu i que una signatura absent, caducada o d’un altre actor impedeix confirmar.
3. Provar imports diferents, mateixa matrícula, baixa del destí, NIF diferent, reserva, crèdit, devolució, rectificativa parcial i segon ús de l’origen. Han de quedar bloquejats.
4. Amb autorització de prova, validar que només hi ha una compensació, dues traces concordants, origen sense disponibilitat, destí conciliat i cap canvi en WEB o moviments de l’alumne. Verificar concurrència, rollback i recuperació després de perdre la resposta.
5. Les devolucions de quotes reassignades requereixen revisió independent. No utilitzar la via de crèdit ni la devolució genèrica. Les quotes fraccionades o encadenades queden fora de l’abast verificat.
