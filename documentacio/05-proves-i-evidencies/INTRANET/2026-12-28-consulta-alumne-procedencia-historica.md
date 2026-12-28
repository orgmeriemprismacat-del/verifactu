# Consulta alumne · procedència monetària històrica (28/12/2026)

Àmbits AL-001, AL-008, AL-025 i FAC-044. Mode transitori. Cap flag, ACL, permís, credencial, migració o mutació d'entorn nou.

## Correccions

- El propietari de reserva de compensacions inclou també tots els lots de cobrament directe verificats: una partició incompleta queda en revisió, no es presenta com a autorització.
- El lector de la cartera seleccionada reutilitza la vinculació històrica nativa dels moviments UC071 i CANCEL sense àmbit fiscal original, amb terminal acadèmic completat, identitat exacta, graf monetari tancat, parts originals i aprovació vigent del titular físic. No modifica els moviments ni adopta la factura original com a factura de destinació. Els traspassos nous continuen exigint els seus propietaris i ACK natius.
- Els orígens actius s'agrupen per família comercial i es protegeixen tots els membres PACK/GRUP/USOC mitjançant una sola representació per IDPAG, els mateixos bloqueigs FLOW/WEB/CURS i el fence de tots els canals. Es torna a descobrir l'àmbit a dins de les transaccions. REGAL no és efectiu; no es dedueix titularitat del DNI, del pagador fiscal o del parentiu comercial.
- Les compensacions amb atribució fiscal persistent i titularitat UC029 actual, les arribades històriques contextuals i els orígens històrics PACK/GRUP poden acreditar un import econòmic sense convertir-lo en saldo transferible. La resposta de lectura manté les sis mètriques; la restricció opcional informa disponibilitat de traspàs zero i la interfície separa l'import acreditat del recompte d'altres orígens transferibles.

## Casos que no es poden donar per acreditats

- Sense evidència independent de titularitat, assignació o pagament, sense vinculació fiscal exacta, sense partició inequívoca de romanents entre arrels o amb WEB/SIF discrepants: REVIEW. No es reparteix a prorrata/FIFO ni es crea cap rebut ni titularitat simulada.
- No s'amplia l'escriptor de traspassos per a compensacions i arribades històriques no natives, ni per a originals PACK/GRUP històrics. No s'infereix consentiment d'un canvi d'alumne: la ruta actual no acredita aquestes arribades si la identitat històrica és diferent. Els casos pendents de conciliació real requereixen les proves originals i el propietari que les signa.
- El lector no acredita les dades concretes del DEV en aquest canvi. Prova física de MySQL, bloqueigs concurrents, PHP/HTTP de DEV i contrast visual de la fitxa pendents. No executar ni habilitar escriptors per comprovar la lectura.

## Evidència local

- Suite de cartera sense BD: 69 assercions, incloent-hi la partició mixta, el binding històric i restricció de traspàs.
- Compensació històrica: 32 assercions acumulades. Multiorigen: 20 assercions.
- Node: contracte de files V12 i HTML, incloent quantitat acreditada no traspassable, errors de resposta, deduplicació i cerca canviada. Sintaxi de PHP/JS: comprovada. No equivalen a acceptació física.
