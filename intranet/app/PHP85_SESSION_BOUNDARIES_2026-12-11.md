# INTRANET · PHP 8.5 lot 7 — sessions, propietats i connexions

Candidata #2168. Revisió dirigida; sense activació, canvi de dades, sessió real ni connexió a BD.

## Correcció acotada

- Usuari::tePermisVisualitzacio: després de la barrera RBAC normalitzada existent, denegar (enter 0) si rols no són una llista array o ACL de pàgina no és string no buit. Evita count(null), explode(null) i índexs inexistents. Preserva bucles, comparació legacy, sensibilitat a majúscules i retorns per entrades vàlides; no afegeix permisos, no toca reemplaçament de rols ni sessió, no canvia cap propietat ni el format serialitzat. No és una migració RBAC ni una auditoria integral de rols malmesos.
- Prova CLI test-php85-session-boundaries.php: 14 casos ACL (incloses entrades invàlides) i 7 comprovacions de sessió/rols/esquema; sense BD/HTTP. Evidència local PHP 8.4.24: 14/14 sobre fragment aïllat de la guarda i bucles, no classe completa ni RBAC normalitzat. Prova completa i PHP 8.5 pendents.

## Revisió i riscos no modificats

- Usuari, Text, Date, Intranet i IntranetProva: no implementen __sleep/__wakeup. No substituir serialize/unserialize estàndard pel fet de migrar PHP 8.5: els mètodes màgics són els soft-deprecated, no aquestes funcions.
- app/inc/comprovarSessio.php conserva cookie DEV aïllada, strict mode, allowlist Usuari/Text, max_depth, refresc de credencial i rols, fail-closed. SifAuthenticatedActor i SifUc004SessionContext ja limiten classes i mida; UC004 comprova identitat interna amb ReflectionProperty::getValue, sense setAccessible. No tocar el bootstrap ni fitxers vinculats a hashes d'identitat.
- Intranet/IntranetProva: constructors usen unserialize sense allowlist, i setGoogleClient també. Inventariar consumidors i grafs d'objectes abans d'adaptar; no trencar sessions ni recuperar Google (ajornat). IntranetDevAccess té una segona lectura de sessió després de configOk sense max_depth; revisar en actuació específica, sense reescriure avui.
- Intranet/IntranetProva::setDepartament assigna dept dinàmica, mentre depart està declarada. No canviar nom, visibilitat ni propietats serialitzades sense verificar consumidors/compatibilitat antiga. Date/Text::getXXX i setXXX fan servir XXX/xxx no declarades; plantilles preexistents pendents d'inventari, no eliminar cegament.
- ConnexioGestio, ConnexioIntranet, ConnexioWeb, InvoiceReadDatabaseConnection, ConnexioMoodle, ConnexioMoodleAntic i LegacyConnexioWeb revisades de manera dirigida; sense mysqli_execute ni constants PDO de driver detectades. Les connexions modernes de lectura restringeixen destí i SELECT. Les legacy tenen closeStmt/desconectarBD no idempotents i LegacyConnexioWeb usa utf8 en connexió general; no canviar charset, cicle de connexió, reserva IDPAG ni contractes de lectura/escriptura en aquest lot. MySQL real i charset pendents.
- Fonts: https://www.php.net/manual/en/migration85.deprecated.php · https://www.php.net/manual/en/migration82.deprecated.php · https://www.php.net/manual/en/function.unserialize.php.

NO-GO merge/desplegament: executar proves completes 8.4/8.5, login, refresc/expiració i revocació de rols, RBAC, identitat i connexions reals a DEV; verificar sessions existents sense dades personals. No consultar Actions.
