# DEC-UC111-CUTOVER-CONDICIONAL-2026-10-27-04

**Data:** 27/10/2026 (Europe/Madrid). **Estat:** ACORDADA PER A DESENVOLUPAMENT, NO ACTIVACIÓ OPERATIVA.
**Origen de l'encàrrec:** la responsable demana «què és el 503 de Secretaria? completa la implementació fins a tenir DESENVOLUPAMENT COMPLET i poder fusionar-lo amb el main», després de la consolidació dels cinc fronts a PR #1109.

## Problema

`intranet/ajax/alumnes/sendMsgValidatProfessorNovell.php` començava amb un `http_response_code(503)` i `return` incondicionals. El codi de dues fases que hi havia a continuació era inassolible i no es podia verificar amb una prova HTTP habilitada a DEV. A més, dins del camí candidat, es feien crides de permisos a `$_SESSION['usuari']` i `$_SESSION['intranet']` com si fossin objectes, però `LegacyInvoiceReadContext::open()` retorna aquests objectes després de deserialitzar-los amb allowlist. El catch convertia errors de rol i CSRF amb codi zero en 503, amagant el codi HTTP real.

## Contracte de desenvolupament

Es substitueix **només la quarantena incondicional** per una porta independent de runtime, desactivada per defecte. El handler només pot arribar al controlador de Secretaria quan:

- `SIF_ENV` és exactament `development`, `test` o `preproduction`; en `production` cal, a més, el flag explícit de producció.
- `SIF_NOVICE_SECRETARY_DECISION_ENABLED=1` **i** `SIF_NOVICE_SECRETARY_CUTOVER_QUALIFIED=1` estan configurats expressament a la intranet.
- Per a `production`, també `SIF_NOVICE_SECRETARY_PRODUCTION_ENABLED=1`, després d'aprovació operativa separada.
- PAY/SIF manté la seva pròpia bandera `SIF_NOVICE_SECRETARY_DECISION_ENABLED` i autenticació HMAC, rols, sessions, CSRF, origen, journal durable, connexió WEB dedicada i comprovació `OUTBOX_QUEUED`. Cap flag substitueix aquestes comprovacions.

Amb valors absents, desconeguts o falsos, **tots els mètodes continuen rebent HTTP 503 `UC111_SECRETARY_CUTOVER_PENDING`**, abans de bootstrap, BD, SIF, SMTP o fiscalitat. Amb la porta habilitada, els mètodes no POST retornen 405 abans d'obrir cap sessió o dependència de negoci. La validació real del rol usa els objectes `$secretaryUser` i `$secretaryIntranet`, no la sessió serialitzada. Es comprova `utf8mb4` sobre la connexió de WEB abans del writer. Els errors 403, 409 i 422 no poden esdevenir 503 per una excepció sense codi. Després d'una projecció SIF incerta, una repetició amb el mateix `requestId` no pot tornar a escriure WEB ni informar d'èxit abans del checkpoint de SIF.

No s'alteren identitat DNI/NIE, preu original, règim fiscal EXEMPT/E1, càlcul del saldo, descomptes ni límits de concessió. No s'envien correus des del writer i no s'afegeixen retries cecs.

## Alternatives i autorització

**Descartat:** conservar indefinidament el 503 incondicional (impossibilita la qualificació real del handler), retirar tota la porta (podria activar codi no qualificat), confiar només en una bandera, confiar en `$_SESSION` serialitzada, interpretar el 503 com a prova de funció completa.

**Autoritzat:** implementar i provar en branca el camí condicionat per tal de presentar la UC a revisió de merge. **No autoritzat en aquesta conversa:** posar cap flag a `1` en un hosting, retirar els controls de permisos, fer una migració física/FTP, enviar SMTP real, concedir saldos, executar Redsys/AEAT, o declarar GO de producció sense evidència real. La decisió de mantenir els gates OFF continua vigent en termes operatius; l'afirmació anterior «cap flag pot habilitar el handler» queda **SUPERADA PARCIALMENT** pel nou codi condicionat, només quan totes les portes siguin qualificades externament.

## Evidència i situació

`intranet/NoviceSecretaryRuntimeGate.php` és el gate pur, sense DB; el handler propietari continua al path canònic. Proves PHP 8.4.24 offline executades sobre els blobs Git exactes:
- Matriu pura d'estats del gate: **69 PASS / 0 FAIL**.
- Handler real en POST desactivat i GET/PUT habilitats: **16 PASS / 0 FAIL**.
- Handler real amb permisos, WEB i PAY/SIF simulats, guards i memo reals: **18 PASS / 0 FAIL**, incloent retorn incert SIF després de WEB i recuperació sense segona mutació.
- PHP lint del gate, handler i proves: sense errors de sintaxi.

Els serveis externs de les dues fases han estat simulats en un directori temporal; les proves no executen MySQL real, autenticació efectiva, HMAC/TLS sobre xarxa ni SMTP. La suite consolidada sobre tot l'HEAD, les migracions i la qualificació DEV són independents i pendents. Aquest document no constitueix una autorització de merge directe a main ni un certificat de desplegament.

**Traça:** PR #1109, dossier `documentacio/04-casos-us/UC-111/2026-10-27-secretaria-handler-mergeready.md`, runners `intranet/tests/uc111-secretary-*.php`, DEC-UC111-CONTINUACIO-TRANSACCIONS-2026-10-27-03.
