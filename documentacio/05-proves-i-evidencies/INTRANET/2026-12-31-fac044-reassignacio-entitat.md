# Gestió de diners · Reassignació d’entitat USOC

Proposta de PR. Sense fusió, desplegament, migracions ni activació. PENDENT VALIDACIÓ FISCAL i DEV.

Des de la matrícula de destí, obriu «Traspassa la part pagada per USOC». Introduïu la matrícula d’origen i, si escau, l’import. Reviseu el total i confirmeu.

L’origen ha d’estar cobert íntegrament, amb baixa UC013 resolta sense devolució i rectificativa íntegra. Cal el mateix alumne i NIF d’entitat. La F1 de destí pot estar pendent o parcialment coberta per reassignacions. Es comproven les dues traces de cada operació, els documents congelats i els imports de cada cobrament. La suma de les aplicacions i devolucions no pot superar la procedència acreditada. No es creen crèdits ni lots de matrícula.

Si l’import és parcial i hi ha més d’un cobrament possible, indiqueu quant cal aplicar de cadascun. Deixeu en blanc els que no s’utilitzin. La suma ha de quadrar exactament i cada tram ha de respectar el màxim del cobrament.

## Recuperació de justificants

Des de la matrícula d’origen o de destí, obriu «Consulta els meus traspassos USOC i reprèn els pendents». Es mostren els moviments propis amb accés vigent a l’expedient, l’altra matrícula, l’import, la referència i el justificant. No cal introduir cap referència per fer aquesta consulta. Si el servei no pot validar l’historial, no repetiu la confirmació amb una referència nova.

### Reprendre un traspàs conjunt després de tancar la pantalla

A la matrícula de destí, obriu «Traspassa la part pagada per USOC» i consulteu l’historial. El servei localitza el tram que va completar la quota de l’alumne, encara que hi hagi diverses factures parcials. Només presenta la referència pròpia amb accés vigent a l’expedient.

- Si falta l’actualització WEB, premeu «Reprèn l’actualització WEB». Es recupera la projecció del moviment original.
- Si falta emetre la factura USOC, premeu «Reprèn el traspàs» i reviseu la factura abans d’emetre-la.
- Si la factura ja existeix, el formulari consulta el justificant. Quan el SIF acredita que no hi ha cap moviment, reviseu els imports abans de confirmar la part USOC.
- Si el traspàs ja consta a les dues factures, consulteu-ne el justificant. No cal emetre ni aplicar res més.

## Pagament de l’alumne

La part cobrada d’USOC compta com a pagament de l’alumne. No cal una signatura addicional d’USOC. Es mantenen els permisos de Gestió, el control de l’expedient i els dos justificants fiscals. El total pagat no és un saldo lliure.

### Traspàs conjunt des de la matrícula de destí

1. Obriu «Utilitza diners d’una altra inscripció». Seleccioneu l’origen i introduïu el tram directe, per exemple 30 €. Completeu la preparació fiscal habitual.
2. Quan el tram directe completi la quota de l’alumne i hi hagi diners USOC acreditats, podeu afegir la part USOC. Si hi ha més d’un cobrament i només se’n necessita una part, indiqueu quant voleu utilitzar de cadascun. Per exemple, si hi ha 50 € i 40 € cobrats i el màxim és de 70 €, podeu aplicar 40 € i 30 €. També es pot aplicar menys del màxim. Deixeu en blanc els cobraments que no utilitzeu. Premeu «Revisa el repartiment USOC», comproveu els imports i els romanents i confirmeu els dos trams junts. Una modificació exigeix tornar a revisar la proposta.
3. Espereu la confirmació de WEB. Si es perd la resposta, recupereu la referència original. El primer tram ja confirmat es conserva encara que el segon quedi pendent.
4. Premeu «Continua amb la factura i el traspàs USOC». Reviseu les dades fiscals, l’import i el destinatari. L’emissió fiscal té una confirmació pròpia. Després de l’emissió es torna a verificar la proposta contra el justificant del tram directe, els cobraments, la factura i l’expedient abans d’aplicar USOC.
5. Si es talla la comunicació, recupereu la factura i consulteu el justificant amb la mateixa referència. La recuperació no torna a moure diners. Si el SIF acredita que no s’ha registrat la segona part, reviseu-la explícitament. Davant una discrepància, comproveu l’expedient abans de fer cap altre moviment. La referència recupera el repartiment desat. No es pot substituir per un altre del mateix total.

## Validació pendent

1. Comproveu el resultat del workflow «FAC044 USOC entity» al commit de la PR. Comprova la sintaxi PHP, els contractes sense base de dades, el repartiment i el formulari a Chrome amb amplades de 320, 480 i 900 píxels. MySQL comprova en una base aïllada el bloqueig del registre d’auditoria, els duplicats, la reversió i la conciliació d’un traspàs parcial ja registrat. A DEV cal revisar també el modal complet amb el shell real i els camps de repartiment.
2. Verifiqueu 30 € de l’alumne més 70 € cobrats d’USOC. El total ha de ser 100 €. Si només es traspassen 20 € d’USOC a una destinació amb 30 € pagats, s’hi han de veure 50 €. Comproveu el rebuig si canvien els permisos o els imports.
3. Verificar que es rebutgen imports excessius, mateixa matrícula, baixa del destí, NIF diferent, reserva, crèdit, rectificativa insuficient, cicles i doble consum.
4. Validar trams successius, diferents imports de factura, diversos cobraments per factura, diversos orígens cap a una F1 i una segona baixa amb reassignació. Cada operació ha de deixar una compensació, dues traces i els romanents previstos. Revisar concurrència, reversió i recuperació després de perdre la resposta. WEB i els moviments de l’alumne han de quedar intactes.
5. Validar amb UC013 una devolució externa ja acreditada sobre una quota reassignada sense sortides. Cada justificant ha d’identificar un sol cobrament físic i respectar el seu import restant. Comprovar que es rebutgen devolucions genèriques, lots mixtos i cobraments aliens. El circuit no ordena operacions bancàries.

6. Verificar a DEV l’historial des dels dos extrems, la pèrdua de resposta, el canvi d’alumne mentre arriba la consulta i la revocació d’accés. No s’han de mostrar operacions d’altres actors.

7. Interrompre la resposta de confirmació. Recuperar amb la mateixa referència i comprovar que el justificant coincideix fins i tot si la projecció per a una operació nova està indisponible. Amb transacció revertida i cap traça ni compensació, exigir nova revisió. Amb registres parcials o accés revocat, mantenir el bloqueig. La prova MySQL aïllada cobreix la recuperació sobre una compensació ja registrada i la contenció de la referència. Queda pendent el recorregut complet de DEV amb WEB i SIF.
