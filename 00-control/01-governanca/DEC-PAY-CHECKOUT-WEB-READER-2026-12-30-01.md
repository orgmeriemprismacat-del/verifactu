# DEC-PAY-CHECKOUT-WEB-READER-2026-12-30-01 · Lector compartit de checkout PAY DEV

**Data:** 2026-12-30. **Estat:** correctiva de codi autoritzada; validació física DEV pendent (NO GO de desplegament/acceptació global).

## Font i abast

Meriem: «adapta el lector compartit dels circuits CURS, PACK i GRUP i comprova que es pot arribar a Redsys a DEV sense efectuar cap pagament. integra-ho amb el main, en mode transitori i sense activar cap flag».

Evidència facilitada: UC014 SIF checkout trace `942814742eb91a33`, request `c14551ca-f128-4b9a-b94c-15d980efaba5`, fase PAY `CONNECT_WEB_DB`, HTTP 503. UC088 PACK IDPAG `3000069`, acció scope, HTTP 503, `OTHER_519b83550dda`: empremta SHA256 truncada del missatge `Transitional database privilege boundary not verified`. Per CURS la fase és compatible amb la mateixa barrera, però no acredita causalitat exacta per si sola; GRUP comparteix el punt de connexió.

## Decisió i controls

- Un únic lector PHP per als POST signats HMAC amb rol PAYMENT_CHANNEL de CURS, PACK i GRUP, exclusivament a PAY DEV quan el fence transitori existent està qualificat, amb credencial WEB lector segregada, esquema efectiu web_dev, sessió efímera i AEAT/QR fiscal pausats. Cap flag creat, canviat ni activat.
- La correctiva UC088 de `DEC-UC088-PAY-DEV-READER-2026-12-30-01` queda parcialment substituïda únicament en la selecció del lector de checkout (scope/intent). Fresh/OTP conserva el lector propi i els seus controls. UC130 actiu, altres perfils, PRE/PROD i fence desactivat conserven la ruta i el control físic originals. El control de grants general no queda acreditat ni modificat.
- Sessió per defecte READ ONLY; quan l'owner existent necessita una transacció de lectures amb locks (UC116/UC091), START TRANSACTION READ WRITE local permet els locks sense habilitar escriptures en la superfície PDO del checkout. SQL limitat a SELECT natiu i controls transaccionals exactes, rollback i no commit. Cap certificació de grants físics ni substitució del perfil escriptor. Cap canvi a les regles d'inscripció, facturació, HMAC, OTP, idempotència, comercial, titularitat ni conciliació.
- Reutilització del lector en PACK ordinari i en les dues accions UC088; diagnòstics privats estables, sense publicar errors BD. Manifest de desplegament actualitzat.

## Evidència i acceptació

PHP WASM 8.3: contracte focal lector 88 comprovacions; UC088 13 i 18; credencials 21; UC014 diagnòstics 111; lector OTP/fresh 13; UC051 10. Lint sintàctic de fitxers modificats i càrrega de classe. No equival a executar MySQL ni HTTP real. Prova UC063 no acreditada quan stdout és buit. Els tests usen fixtures sense connexió ni TPV.

Pendent FTP manual a PAY DEV i comprovació funcional CURS/PACK/GRUP amb els seus casos existents i els controls originals: validar resposta de confirmació, intent idempotent i arribada a Redsys de proves; aturar-se abans del pagament i no completar, repetir cegament, eliminar intents, simular notificacions ni canviar dades/flags. Qualsevol bloqueig de credencials, propietat, conciliació, OTP o MySQL continua tancat. No s'ha modificat DEV, PRE, PROD, BD, flags o cobraments en aquesta correctiva de repositori.
