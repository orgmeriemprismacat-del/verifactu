# Gestió de diners · Reassignació d’entitat USOC

Proposta de PR. Sense fusió, desplegament, migracions ni activació. PENDENT VALIDACIÓ FISCAL i DEV.

Des de la matrícula de destí, obriu «Reassigna la quota de l’entitat USOC». Introduïu la matrícula d’origen i, si escau, l’import amb un màxim de dos decimals. En blanc es proposa el menor entre el romanent de l’origen i el pendent del destí. Comproveu ambdues factures i els imports resultants. Conserveu la referència per recuperar el justificant. Cada tram nou necessita una referència i una autorització noves.

L’origen ha d’estar cobert íntegrament, amb baixa UC013 resolta sense devolució i rectificativa íntegra. Cal el mateix alumne i NIF d’entitat. La F1 de destí pot estar pendent o parcialment coberta per reassignacions. Es comproven les dues traces de cada operació, els documents congelats i els imports de cada cobrament. La suma de les aplicacions i devolucions no pot superar la procedència acreditada. No es creen crèdits ni lots de matrícula.

Si l’import és parcial i hi ha més d’un cobrament possible, indiqueu quant cal aplicar de cadascun. Deixeu en blanc els que no s’utilitzin. La suma ha de quadrar exactament i cada tram ha de respectar el màxim del cobrament. Reviseu de nou per obtenir la proposta signable. Quan hi ha un sol cobrament o s’aplica tot el romanent, el repartiment és inequívoc. La sol·licitud de signatura inclou els UUID i els imports exactes en cèntims. La conservació de la quota no acredita el consentiment per reassignar-la.

## Recuperació de justificants

Des de la matrícula d’origen o de destí, obriu «Consulta les meves reassignacions USOC». Es mostren els moviments propis amb accés vigent a l’expedient, l’altra matrícula, l’import, la referència i el justificant. No cal introduir cap referència per fer aquesta consulta. Si el servei no pot validar l’historial, no repetiu la confirmació amb una referència nova.

## Custòdia independent

L’operador envia la sol·licitud de signatura a la custòdia ja configurada per FAC044. El signant ha de comprovar factures, cobrament, titular, consentiment exprés i expedient. La intranet no signa. El fitxer privat de només lectura és `usoc-entity-transfer-<request_id>.json` al directori d’aprovacions. Conté `payload` i `signature`, tots dos en base64. La signatura SHA-256 cobreix els bytes JSON originals del payload. Camps obligatoris:

- `schema` amb valor `FAC044_USOC_ENTITY_APPROVAL_V1`, `request_id`, `scope_sha256` de la revisió.
- `entity_consent` booleà cert, `approval_ref` amb la referència documental.
- `valid_from` i `valid_until` en UTC amb format `Y-m-d H:i:s.u`. L’extrem superior queda exclòs.

Després de dipositar el fitxer, premeu «Comprova la signatura». La revisió identifica si manca el fitxer, si és invàlid, si el termini encara no ha començat, si ha caducat o si la custòdia no està disponible. La proposta només ofereix confirmar amb una signatura vigent. Si canvien la matrícula, l’import o el repartiment, cal una revisió nova. La confirmació comprova dues vegades la signatura en el servidor i no confia en l’estat mostrat al navegador.

El resum signat incorpora actor, referència, ambdues matrícules i casos, factures i empremtes, rectificativa, cobrament físic, import, titular, versió de l’expedient, contracte i situació WEB. Qualsevol canvi requereix revisió. El justificant consulta els dos esdeveniments d’auditoria i els pagaments originals i de destí. Una operació confirmada es pot consultar per referència encara que caduqui la signatura. No s’executa una segona aplicació.

## Validació pendent

1. Comproveu el resultat del workflow «FAC044 USOC entity» al commit de la PR. Comprova la sintaxi PHP, els contractes sense base de dades, el repartiment i el formulari a Chrome amb amplades de 320, 480 i 900 píxels. MySQL comprova en una base aïllada el bloqueig del registre d’auditoria, els duplicats, la reversió i la conciliació d’un traspàs parcial ja registrat. La prova d’autorització fa servir una clau efímera exclusiva de CI, sense utilitzar cap clau de DEV. A DEV cal revisar també el modal complet amb el shell real i els camps de repartiment.
2. En DEV qualificat, revisar una parella real autoritzada. Verificar que la revisió no escriu i que una signatura absent, caducada o d’un altre actor impedeix confirmar.
3. Verificar que es rebutgen imports excessius, mateixa matrícula, baixa del destí, NIF diferent, reserva, crèdit, rectificativa insuficient, cicles i doble consum.
4. Validar trams successius, diferents imports de factura, diversos cobraments per factura, diversos orígens cap a una F1 i una segona baixa amb reassignació. Cada operació ha de deixar una compensació, dues traces i els romanents previstos. Revisar concurrència, reversió i recuperació després de perdre la resposta. WEB i els moviments de l’alumne han de quedar intactes.
5. Validar amb UC013 una devolució externa ja acreditada sobre una quota reassignada sense sortides. Cada justificant ha d’identificar un sol cobrament físic i respectar el seu import restant. Comprovar que es rebutgen devolucions genèriques, lots mixtos i cobraments aliens. El circuit no ordena operacions bancàries.

6. Verificar a DEV l’historial des dels dos extrems, la pèrdua de resposta, el canvi d’alumne mentre arriba la consulta i la revocació d’accés. No s’han de mostrar operacions d’altres actors.

7. Interrompre la resposta de confirmació. Recuperar amb la mateixa referència i comprovar que el justificant coincideix fins i tot si la projecció per a una operació nova està indisponible. Amb transacció revertida i cap traça ni compensació, exigir nova revisió. Amb registres parcials o accés revocat, mantenir el bloqueig. La prova MySQL aïllada cobreix la recuperació sobre una compensació ja registrada i la contenció de la referència. Queda pendent el recorregut complet de DEV amb WEB i SIF.
