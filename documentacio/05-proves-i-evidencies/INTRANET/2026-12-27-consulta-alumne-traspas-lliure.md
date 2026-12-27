# Consulta alumne V12 · traspàs de saldo sense expedient (27/12/2026)

Continuació #2408. Mode transitori, cap flag activat, cap nou escriptor de WEB, cap expedient fictici, cap emissió o devolució bancària.

## Interfície i propietari

Gestió de diners / Traspassar o Utilitzar diners d'una altra inscripció: si no hi ha expedient compatible, selectora de les matrícules visibles de l'alumne, import parcial o total i proposta de lectura. L'INTRA comprova CSRF, edició de Consulta alumne, ACL FAC044 i els dos ancoratges WEB; SIF exigeix lectura econòmica completa i els grants FAC044. Les dues matrícules i la titularitat no són inferides de compartir DNI.

La proposta no executable consulta el ledger/WEB reconciliat, obligació i consentiment vigent, reserva FAC044, lots disponibles i factures de destí aptes. Mostra una referència UUID que l'operador pot copiar al propietari fiscal. No es desa ni aprova res. La selecció candidata usa lots en ordre estable i preserva els romanents. La tria fiscal de destí és del signant, no del navegador.

En revisar la mateixa referència, es verifica l'autorització independent i es mostra import, romanent, destí i nombre de lots/factures. Confirmació explícita amb digest fresc, rerelectura de l'evidència i de l'autorització. Manteniment del mutex per UUID de petició, FLOW de les dues matrícules, fence de tots els canals i transacció SIF. Es reutilitza el writer canònic de lots multifactura i el journal PREPARE; cap modificació d'una factura emesa. Després, recuperació amb el mateix UUID i el projector WEB existent, que confirma ACK. No es torna a debitar en recuperar. No s'assigna el dret de REGAL ni els diners d'altres membres al saldo ordinari.

## Contracte del signant independent

Es reutilitza la configuració privada existent `sif/private/config/fac044-withdrawal-transfer-owner.php`: `approval_directory`, `approval_public_key` i proveïdors reals de protecció, titularitat i consentiment. No es crea una clau privada ni una altra configuració de credencials. L'operador obté la proposta `FAC044_FREE_SCOPED_REQUEST_V1` des de la UI; només el propietari fiscal amb la clau privada i autorització de negoci pot verificar-la i aprovar-la.

Després de validar independentment cada lot i la resolució fiscal, el signant crea un document JSON amb **exactament** aquests camps, signa els bytes UTF-8 amb SHA-256 amb la clau privada corresponent (mateix mecanisme que les autoritzacions de traspassos reservats), i publica un sobre JSON de dos camps `payload` (base64 dels bytes) i `signature` (base64 de la signatura) al directori aprovat, fitxer `free-transfer-<request_id>.json`. Directori i fitxer segons la custòdia privada existent, no escrivibles pel runtime, fitxer de lectura privada. No publicar fitxers amb firmes fictícies o dades de proves.

- `schema`: FAC044_FREE_SCOPED_APPROVAL_V1
- `request_id`, `actor_id`, `origin`, `destination`, `scope_sha256`, `parts`: valors exactes de la proposta vigent.
- `destinations`: mapa lot UUID → factura UUID de destí, seleccionat i verificat independentment; mateix conjunt de lots que `parts`.
- `approval_ref`: referència real de la decisió fiscal.
- `fiscal_resolved`: true exclusivament després d'acreditar la resolució fiscal.
- `requires_invoice_scope`: true.
- `valid_from`, `valid_until`: UTC, format YYYY-MM-DD HH:MM:SS.ffffff, interval aprovat.

No es pot suplir la falta de signatura amb un flag ni amb una proposta que l'usuari hagi escrit. En confirmar, SIF revalida el scope amb els bloquejos i comprova les factures d'origen i destí emeses, no migrades, amb línies directes de les matrícules, capacitat i reserva; amb canvi de digest o expiració, no hi ha dèbit. El journal conserva prova immutable del moviment, no DNI ni certificat privat; una autorització ja consumida es recupera per la referència original, inclús si la signatura ha expirat.

## Abast i pendents

Parcial i multifactura entre matrícules individuals amb destí actiu, ledger conciliat, sense reserves de destí ni entrades sense àmbit fiscal. També admet destí prèviament pagat o una segona fracció quan la capacitat del document individual i del contracte ho permet: descompta totes les assignacions i els traspassos entrants previs de la factura, incloses les sortides posteriors, sense inferir una restauració de capacitat per devolucions, reversions o crèdits. Es preserva l'import protegit i cada romanent. Historial de diners no conciliat o que requereix restauració de capacitat fiscal, factures amb múltiples membres, entrades de lots mixtes no acreditades, famílies PACK/GRUP/USOC/REGAL **com a transferència**, necessitat d'emetre o rectificar factures i cobertura fiscal històrica complexa requereixen els propietaris especialistes. No es degraden a una transferència sense àmbit fiscal. L'alumnat de famílies no perd la consulta de disponibilitat #2408. Els traspassos de reserves FAC044 mantenen el circuit existent.

## Proves

PHP WASM lint runtime; 41 assercions de contracte i SQL SQLite (partició parcial, actor/origen/destí, manifest, tamper, PREPARE i ACK), regressions FAC044 scoped/reserved/partial/runtime i wallet anteriors. Node 35/35: proves de ruta/ACL i integració del panell, incloses les noves accions. No s'han executat diners reals ni signat autoritzacions, ni MySQL8 multicanal, ni verificació de l'entorn DEV desplegat ni comparació visual en navegador dels cinc HTML.

Els gates actuals, entre d'altres INTRA_PENDING_REFUNDS_DEV, INTRA_PENDING_REFUNDS_WRITE_DEV, SIF_PENDING_REFUNDS_DEV, SIF_PENDING_REFUNDS_WRITE_DEV, SIF_PENDING_REFUNDS_RECONCILE_DEV, SIF_PENDING_REFUNDS_RUNTIME_OWNER_DEV i els de lectura econòmica/fence compartida, no canvien. No hi ha cap flag nou. 
