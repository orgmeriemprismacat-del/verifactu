# UC-035 · Consulta completa i dependència d'auditor temporal

## Estat, abast i procedència

Aquest increment completa el recorregut UC035 també per a l'auditor temporal autoritzat. Manté cerca, paginació, història, detall, evidències sanejades, verificació interna global i exportació de consulta del [contracte v2](04-desenvolupament-canal-intern-2026-10-28.md), i implementa la dependència UC045/059 necessària per limitar l'auditor.

**SUPERADA PARCIALMENT PER aquest document** l'afirmació del lot v2 que l'accés temporal havia de quedar com a codi absent. DISSENY no era un bloqueig d'autorització: l'encàrrec incloïa les dependències. L'[EXEC-03](../../../00-control/01-governanca/EXEC-UC035-DESENVOLUPAMENT-2026-10-28-03.md) en conserva la justificació i les alternatives.

La implementació és candidata de la PR #1394. La certificació canònica **DESENVOLUPAMENT COMPLET** continua subjecta a integració a main segons DEC-GOV-UC-DEV-2026-10-16-01; el merge no està autoritzat. Les proves locals, CI, qualificació d'entorn i desplegament tenen estats independents.

| Font revisada | Blob / SHA |
| --- | --- |
| Main inicial | `ebc252d5fbe687741405b14262c1feddb821b272` |
| Main amb UC128 integrat | `673c94ab332e6495ce823fa0c101b76b0896b46b` |
| Main amb UC031 integrat | `e1a7f3bd9f0777b942e5a7e2bafba02af0bb6c6b` |
| Main amb UC007/053 | `94a80d08f6ea42491c2eeb2452df22e2c1f03a6f` |
| Main final abans de publicar, tancaments documentals UC007/053 | `d459ac45a1407994ea21a64aa3b97f054659518d` |
| UC045 UML | `b1198073511a7fdbc9477ef3494d223eeac3cb28` |
| UC059 UML | `0e13dab2dc4010c314b4e58f332402d27107d316` |
| UC045 fitxa | `4ce36275725bcbf8ffccf4c4cae33bdfca61b55b` |
| UC059 fitxa | `a8a6c8318efb15718b2f049d9b3f75259ddecbbb` |
| Decisió de certificació | `19f5d06c68f4a5d40f055a6a1767f2c16023f4bc` |

No es promocionen les fitxes històriques en bloc: es revaliden només les regles aplicables a consulta del registre UC035. Les funcions PDF UC080, paquet/custòdia UC037/084 i gestió general de tots els auditors conserven els seus propis límits.

La revalidació d'UC031 confirma que els nous blocs congelats `subsanation_source` i `subsanation_state` entren al càlcul de hash complet i no a la projecció pública. El certificat `FISCAL_QUEUE_TERMINAL_RESOLVED` pertany a la recuperació/scheduling d'UC031/054/077: veure una cua històrica `DEAD_LETTER` a UC035 no acredita que encara bloquegi la remissió, perquè pot existir un successor certificat. Aquest lector no declara l'estat de bloqueig operatiu ni substitueix aquell front.

## Dos actors i un lector fiscal

El recorregut intern segueix exigint la intersecció `aeat.read_roles` + `uc035.internal_read_roles`, resolta amb el `InternalInvoiceScopeResolver` canònic.

L'auditor temporal conserva un compte i sessió Intranet existents. Requereix una llista independent `uc035.auditor_read_roles` i una concessió viva vinculada a aquell actor. No necessita ser afegit a `SIF_AEAT_READ_ROLES` ni a l'allowlist interna global. La política del menú canònic també s'ha de satisfer; cap d'aquestes llistes crea un compte o un rol.

El servidor Intranet comprova el beneficiari mitjançant `SELECT USUARI, ROLS FROM usuaris WHERE USUARI = ?`, sobre la connexió de lectura canònica. Exigeix una sola fila i coincidència literal, evitant equiparar comptes per la col·lació de la BD. No llegeix ni transmet contrasenyes, noms o dades de factures per fer aquesta comprovació. El cos HMAC inclou l'atestació de compte generada pel servidor; el contracte de navegador no admet aquest camp ni els rols del beneficiari.

La concessió exigeix una responsable diferent, amb rol admès simultàniament a `grant_manage_roles`, `internal_read_roles` i `aeat.read_roles`. Totes les llistes són explícites i buides per defecte.

## Rutes i consumidors

| Entrada | Consumidor / servei | Resultat |
| --- | --- | --- |
| `/sif-registre-fiscal.php` | `/ajax/sif/sifFiscalAudit.php`, client fix i API `POST /api/fiscal-records/query.php` | Cerca, història, detall, cadena interna o exportació |
| `/sif-acces-auditor.php` | `/ajax/sif/sifFiscalAuditGrant.php` i `SifFiscalAuditGrantClient` | Crear, llistar, revocar i consultar historial |
| `POST /api/fiscal-audit-grants/command.php` | `FiscalAuditGrantQueryHandler` → `FiscalAuditGrantService` | Contracte `uc035.grant.v1` |
| Connexió d'un accés temporal | Credencial validada per PAY abans de desar-la a la sessió PHP | Les consultes següents porten `access={grant_id,token}` dins el cos signat |
| Desvincular la sessió | Eliminació de la credencial local de sessió | No revoca la concessió; una revocació és una comanda separada de la gestora |

`FiscalAuditSignedRequest` concentra només la composició comuna dels dos adaptadors: reutilitza l'autenticador HMAC i el journal antireplay canònics, amb comprovació d'INSERT i lectura exacta. Les signatures de les dues rutes no són intercanviables.

El secret temporal no és un filtre. El handler l'extreu abans de normalitzar la consulta; no entra al cursor, exportació, metadades ni journal d'accés. Si es presenta `access`, un valor invàlid, caducat o revocat no permet recórrer al rol intern de l'actor.

## Concessió, persistència i recuperació

La migració versionada `sif/database/migrations/2026_10_28_000035_add_fiscal_audit_grants.sql` defineix les taules privades `fiscal_audit_grant` i `fiscal_audit_grant_invoice`. **No s'ha executat en cap BD d'aplicació.** Les proves creen taules sintètiques SQLite en memòria.

Cada concessió conté beneficiari, responsable, interval UTC, permís d'exportació, motiu, versió, revocació i correlació. Els recursos són una llista immutable d'1 a 100 UUID de factures existents. No hi ha wildcard, abast implícit de tot el SIF, ampliació silenciosa de període ni derivació de permisos a partir d'un token PDF.

El secret és aleatori, de 32 bytes, representat en base64url canònic de 43 caràcters. A la BD de concessions només se'n persisteix SHA256; la resposta de creació el lliura una vegada després de verificar persistència, auditoria i commit. Després d'un bind validat, la credencial es conserva a la sessió PHP autenticada per signar les lectures posteriors. Llistat, revocació, historial i lectura no el tornen a revelar.

`CREATE_REQUEST_ID` és únic. `AUTHORIZATION_DIGEST` també impedeix duplicar una autorització equivalent amb una altra petició: beneficiari, responsable, recursos ordenats, dates i permís d'exportació formen la identitat de la concessió; canviar només el motiu no la duplica. El digest es revalida abans d'autoritzar per detectar alteracions persistides d'abast o permisos.

| Situació | Resposta i recuperació |
| --- | --- |
| Identitat no acreditada o no coincident | El bridge pot rebutjar-la abans de PAY; si l'atestació arriba al servei i és rebutjada, la denegació s'audita a PAY. No es crea un grant |
| Beneficiari igual que la gestora | 403, sense autoconcessió |
| Recursos inexistents, duplicats, dates o durada invàlides | Rebuig abans d'escriure el grant |
| Autorització equivalent / REQUEST_ID repetit | 409; no es crea ni es reemet el secret |
| Resposta de creació perduda | Llistar l'estat; revocar la concessió si cal, i tramitar-ne una de diferent. No repetir cegament |
| Versió de revocació obsoleta | 409; rellegir l'estat abans de decidir |
| Ja revocat amb versió actual | Resposta idempotent sense esborrar l'històric |
| INSERT ignorat, trigger que altera una fila, auditoria o commit incert | 503 i cap credencial/dada lliurada com a resultat confirmat |
| Flag OFF, entorn no autoritzat o esquema absent | 503; no s'infereix una llista buida ni un accés concedit |

No es creen enllaços públics permanents ni correus automàtics. La distribució real del secret correspon al canal autoritzat de la responsable; no s'ha enviat cap credencial ni notificació.

## Enforcement de cada lectura

`FiscalAuditScope` resol el grant en la mateixa transacció de lectura/auditoria. `FiscalAuditWorkspaceRepository` limita factures al SQL abans de LIMIT, selecció d'ancoratge i paginació. Història i detall comproven l'abast abans de lliurar dades; la compatibilitat v1 també queda restringida.

L'ancoratge del cursor és només sobre factures autoritzades. La continuació està vinculada a actor, rols, entorn, concessió, versió, abast, operació i criteris. Un cursor no substitueix la reautorització viva.

Per a un grant parcial, el cap de cadena global no es retorna. Les incidències que només concerneixen aquell cap no produeixen un fals FAIL del resum parcial. Sí es comprova internament el predecessor necessari dels registres autoritzats, sense exposar la identitat o payload d'una factura aliena. La comprovació global queda denegada; `full_chain_verified` continua false.

L'exportació requereix `can_export=true`. Continua sent la pàgina/consulta seleccionada, amb camps autoritzats i selecció exacta; `authorized_by` identifica la responsable de la concessió i `authorization_basis=TEMPORARY_AUDITOR_GRANT`. No es converteix en paquet fiscal complet ni custòdia d'UC037/084.

## Caducitat, revocació i concurrència

L'instant es compara al servidor. Un grant futur, vençut, revocat, amb identitat/credencial incorrectes o amb metadades persistides incoherents no autoritza dades. No cal un worker de venciments perquè la caducitat sigui efectiva.

A MySQL, la lectura conserva `LOCK IN SHARE MODE` sobre el grant; la revocació requereix `FOR UPDATE`. La revocació confirmada ordena i bloqueja els accessos posteriors. Les lectures ja admeses retenen el lock fins al commit de l'auditoria.

El temps es comprova en l'admissió i de nou abans d'escriure l'auditoria. El contracte és el d'UC059 AU-04: **cap inici de nova lectura després del tall efectiu**. No s'afirma una comprovació atòmica del rellotge amb el commit, ni es poden retirar els bytes d'una resposta admesa o d'una descàrrega ja feta. La concurrència real de MySQL està separada de les proves SQLite.

El bind de sessió és acotat i es valida amb una revisió aleatòria de selecció sota el lock PHP. Un bind obsolet retorna 409 sense canviar la selecció actual; un bind admès rota la revisió abans de validar la concessió. Desvincular sempre elimina la credencial i rota la revisió, de manera que un bind anterior que arribi tard no la reinstal·la. Un bind admès però fallit conserva un marcador de bloqueig per evitar recuperar involuntàriament la lectura interna d'un actor que tingui tots dos rols. Desvincular explícitament o fer un bind nou vàlid permet recuperar el flux.

Les lectures ordinàries alliberen el lock PHP abans de consultar PAY. Les respostes tardanes del navegador no restauren una selecció, credencial visual o descàrrega invalidada. El lock sol no acredita ordre d'intenció entre peticions que encara no han arribat al servidor; la revisió de selecció cobreix aquest cas.

## Traça i historial

Les consultes, exportacions i denegacions incorporen `fiscal_audit_grant` amb UUID, versió quan s'ha autoritzat i digest d'abast. Les lectures enregistren `read_selection` amb els identificadors tècnics realment seleccionats; no dedueixen una lectura només per l'existència del grant.

La gestora pot paginar l'historial real de la concessió: actor/rol necessaris per atribuir l'accés, petició, acció, resultat, instant i recursos tècnics. Això no inclou noms/NIF/contactes dels receptors, payloads fiscals, XML, credencials, hashes del secret o canvis JSON crus. Les consultes d'historial s'auditen, però no es tornen a inserir al seu propi conjunt de resultats, evitant una paginació infinita.

La persistència no s'esborra en revocar. No s'implementa cap purga ni nova política de retenció.

## Consolidació, comprovació i entorn

El manifest PAY preserva les 1.294 entrades de main `e1a7f3b` i hi afegeix 18 fonts/DDL d'UC035. Les tres dependències recentment integrades per UC031 es mantenen; no es reposa el manifest vell. La descoberta compartida conserva la inserció additiva i tots els bytes operatius UC009.

La revalidació final de main `94a80d0` preserva també les integracions UC007/053. El seu delta no modifica les fonts runtime invocades d'UC035 ni aquest manifest; sí que amplia el registre de decisions i els README de canal/documentació, revisats i conservats. La reconsulta final `d459ac45a1407994ea21a64aa3b97f054659518d` afegeix només els tancaments documentals UC007/053: 26 fitxers, sense delta runtime o de manifest. El registre canònic més recent es conserva íntegrament. La candidata es reconstrueix sobre aquest darrer main, amb l'històric v1/v2 conservat a la referència `archive/uc035-v2-20261028`; això no fusiona la PR ni altera main.

Les [proves de l'increment](08-proves-complecio-2026-10-28.md) separen revisió estàtica, execució local i entorn. [Publicació i CI](09-publicacio-complecio-2026-10-28.md) fixen els commits reals.

Els exemples mantenen flags OFF, rols i secrets buits i límit de durada sense valor implícit. La configuració posterior ha de qualificar comptes/menú/rols, connexió Intranet de lectura, canal HTTPS/HMAC, permisos mínims dels journals/taules de grants, DDL autoritzat, rellotges i MySQL. No s'activen aquests elements ni es tornen a demanar accessos expressament ajornats.
