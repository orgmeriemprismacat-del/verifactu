# UC054 · Certificació de la implementació completa del cas d'ús

**Data:** 26/10/2026. **Resultat: IMPLEMENTACIÓ COMPLETA EN CANDIDATA COMPOSTA; INTEGRACIÓ A MAIN AUTORITZADA PER LA RESPONSABLE.** La integració efectiva s'acreditarà pel merge de #1297; aquest document no afirma un merge abans que GitHub el confirmi.

## Fonts i autoritat

Main de composició `c9cea28632b15d041b5e1bd3fd20cf9daa1f6a45`; candidata revisada `3c1da03fa40f8d519568b4fe22fe6a8babb9db58`; continuació UC054 `fbac8dd1130f2c591249d2edcaabbb6d97f848f3` (SHA complet recuperable al graf); font propietària UC077 `417c1d6b629f6e2a31476c9eacef4d209e885023`. Aquest dictamen i el manifest fixen els blobs de la composició final, amb main preservat com a pare de la integració de branca.

Instruccions de la responsable: certificar tota la UC i integrar #1297 si està implementada; recordatori exprés de la regla preexistent de tres intents de cua i incidència; autorització de continuar després de corregir la confusió del diagnòstic. Aplicació de DEC-GOV-UC-DEV-2026-10-16-01: la certificació de desenvolupament és estàtica, separada de proves i activació. [Confirmació de regla i procedència](2026-10-26-regla-vigent-reintents.md).

## Perímetre complet de la UC054 i evidència executable

| Obligació de la UC | Productor, consumidor, persistència i error/recuperació contrastats | Resultat de desenvolupament |
|---|---|---|
| Entrada de tasca fiscal | Emissió SIF/InvoiceRepository → registre immutable i fiscal_queue dins de transacció. UC054 consumeix el payload congelat i no crea nou cobrament, número o factura per un error d'enviament | Coberta |
| Preparació i diagnòstic | CLI preflight + API operations preflight → schema/F3/config i mètriques estrictes, capçal/HOLD, intents. Política comuna; diagnòstic no és autorització SOAP | Coberta |
| Processament ordenat | run-aeat-worker → SerialWorker GET_LOCK per BD → primer no SENT → FiscalQueueRepository claim FOR UPDATE/token; validació de retry també al constructor directe | Coberta |
| Integritat i dependències | FiscalQueueProcessor → assertImmutablePayload/hash i RectificationSourceAeatSendGuard abans d'intent remot. Conflicte demostrat → quarantena; PDOException de lectura → retry limitat, no fals conflicte | Coberta amb correcció propietària portada |
| Enviament i resposta | Ledger previ a xarxa; SoapTransport/XML/certificat/flow-control/evidència privada; resposta correlacionada; complete exigeix token, actualitza registre fiscal i resum. SENT no equival a ACCEPTED | Coberta |
| Reintents i incidència | Error reintentable → RETRY amb termini MySQL/backoff finit; maxAttempts=3 per defecte → DEAD_LETTER i incidència/journal. Configuració efectiva de l'entorn haurà de conservar aquesta política | Coberta |
| Resultat incert i recuperació | REVIEW/UNCERTAIN directe, HOLD durable, recuperació stale amb cutoff únic MySQL i journal. No reenvia una recepció remota incerta; reconcilia resultat/evidència amb guards d'últim intent, registre i hash | Coberta |
| Operador i consumidor | API POST HMAC/anti-replay/READ-RECONCILE → client Intranet, accés/sessió/CSRF, pàgina/bridge/JS preparats; IDs exactes BIGINT en JSON/UI i validació decimal d'entrada. 503 abans de sessió continua com gate autoritzat de cutover | Coberta en codi, activació ajornada |
| Consulta d'incidència i sortida | errors_verifactu + sif_incident_action + operacional; read-model summary/detail inclou incidències d'integritat/preflight, JS mostra estat i incidents; la revisió humana és la sortida després d'esgotament | Coberta |
| Documents/notificacions aplicables | XML i referències/hash d'evidència per intent, incidència/journal per revisió. PDF/QR i SMTP no es generen com a substitut del tractament AEAT; circuits amb propietaris propis | Fronteres preservades |

No queda una manca de codi pròpia identificada dins del recorregut complet anterior. Aquesta conclusió no es basa només en classes presents: s'han llegit les crides, guards, SQL, consumidors i sortides d'error. La reobertura manual d'un DEAD_LETTER o l'execució d'una subsanació/anul·lació/rectificativa **no s'afegeixen** com a funcions tàcites del worker UC054: després de la incidència tenen classificació i casos fiscals específics. #723 segueix obert per aquells requisits; no es declara tota la fiscalitat del SIF acabada. #732 té matriu de fonts 45/45 amb successors i zero absències; es preserva sense restaurar legacy.

## Correcció de les conclusions anteriors

**SUPERADA PER aquest dictamen** la conclusió global negativa de `2026-10-26-dictamen-certificacio-global.md`, per aquests motius verificats:

1. La política de reintents ja estava documentada. La proposta d'alertes DEAD_LETTER posterior al capçal no era un contracte funcional essencial nou que calgués demanar a la responsable; es manté el comportament actual sense canviar llindars.
2. Issues de famílies fiscals oberts no són, per si sols, prova de manca del recorregut d'operació de cua. S'ha traçat la sortida a incidència/revisió i delimitat la responsabilitat fiscal posterior, sense declarar implementada una subsanació per mera existència d'un classificador.
3. S'ha tancat el defecte concret de fallada SQL interpretada com a corrupció: font #922 portada sense implementació competidora.
4. Conflicte PAY resolt additivament i registre de decisions reconciliat conservant tots dos historials; cap ours/theirs global. Totes les fonts de main preservades; cap modificació de desenvolupament sota original/ o codi-drive/.

## Composició, proves i límits

Clausura estàtica de la composició: **1077 SIF / 128 WEB / 678 WEB-runtime** declarats i presents; **859 PHP/SQL crítics declarats**, zero absents/duplicats i zero intersecció WEB/WEB-runtime. Procedència repinada al manifest UC009, amb origen UC054/UC077 i nous complements; el recompte del checker es manté coherent. El manifest de procedència no s'autopina.

La certificació de tota la UC és **estàtica**, no una nova execució global de proves. S'han executat separadament els dos casos de regressió necessaris per a la correcció nova de lectura SQL, en PHP natiu amb PDO doble, sense SQL real/AEAT: abans 2 FAIL, després 2 PASS. Evidència del propietari `2026-10-26-integrity-read-retry.json`. Els PASS dels lots anteriors continuen limitats als seus SHA; no es reetiqueten com a proves del HEAD final.

**NO EXECUTAT / AJORNAT:** gate global UC009/#1309, MySQL/concurrència real, autenticació HTTP/CSRF/HMAC/RBAC, navegador/hosting, certificat/mTLS AEAT TEST, SMTP, PDF/QR, PRE/PROD. El seu ajornament no es converteix en manca de desenvolupament ni en verificació positiva. GitHub Actions sense runner no és PASS funcional.

**Autorització:** es pot integrar #1297 a main segons l'encàrrec condicional de la responsable, complerta la condició de desenvolupament de la UC054. Aquesta certificació no és una revisió funcional completa de cada altra UC del repositori ni tanca els seus issues. Cap desplegament, FTP, SQL/migració, certificat, flag, retirada de 503, SMTP o enviament AEAT autoritzat. El codi d'integració preserva les barreres d'activació.
