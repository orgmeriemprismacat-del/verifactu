# DEC-WEB-PAY-MAILCONFIG-2026-12-30-01 — Transport corporatiu de confirmacions WEB/PAY

**ACORDADA expressament per Meriem, 30/12/2026:** corregir autenticació SMTP de totes les inscripcions i confirmacions de pagament, fer servir MailConfig, integrar a main en mode transitori sense activar flags.

## Diagnòstic i decisió

El log DEV de 30/12, 18:22, ref `5f7668ea03b20587`, indica PRECOMMIT_SMTP_SECRETARIA / SMTP_AUTH_REFUSED / committed=0. Connexions WEB, diari i allocator disponibles; no acredita l'acceptació de la notificació de Secretaria. La còpia inicial i els intents amb resultat incert no s'han de retransmetre automàticament.

Segons [DEC-INTRA-CORREU-WORKSPACE-AUDITORIA-2026-12-28-01](DEC-INTRA-CORREU-WORKSPACE-AUDITORIA-2026-12-28-01.md), comptes `@prisma.cat`: Google Workspace, smtp-relay.gmail.com:587 STARTTLS, relay per IP, sense AUTH ni contrasenya; comptes `@formacio.prisma.cat`: formacio.prisma.cat:587 STARTTLS, SMTP autenticat, contrasenya vàlida obligatòria. No SMTP personal, no app passwords, no fallback Comvive per Workspace, no relaxació TLS. La IP efectiva de sortida i l'autorització del relay Google són requisits d'infraestructura, no demostrats pel codi.

**SUPERADA PARCIALMENT PER aquesta decisió** [DEC-WEB-INSCRIPCIONS-SMTP-UNIFICAT-2026-11-13-01](DEC-WEB-INSCRIPCIONS-SMTP-UNIFICAT-2026-11-13-01.md) quant a transport Comvive fix. Es mantenen les claus de WEB.params originals vigents, separació dels perfils, remitents, còpies Formació, plantilles, signatures, links, diari, IDPAG, COMMIT, controls fiscals i ambientals. La contrasenya històrica Workspace no s'envia; la de Formació continua necessària. Les configuracions explícites PAY es resolen pel mateix criteri corporatiu sense canviar la font, ni activar cap autorització de worker. SMTP extern no corporatiu explícit no es reconfigura.

## Implementació i desplegament

- `web/app/MailConfig.php`, `sif/private/checkout-release/MailConfig.php`, `sif/src/Service/MailConfig.php`: mateixa implementació local de la política corporativa (host independent), manté el contracte del MailConfig INTRANET. No canvis a les constants, gates ni codi d'INTRANET.
- `MailSMTPComvive` manté la interfície històrica, aplica MailConfig abans del send, conserva From i redirecció de tots els destinataris i Reply-To DEV; mock no envia, sink només loopback. Diagnòstic categòric no sensible.
- CURS, PACK, GRUP, USOC/Afiliat, TALLER, REGAL, BESCANVIA, descomptes documental i amic històric: resolució del perfil amb MailConfig; el mirall de GRUP, TALLER i amic històric s'alinea amb les còpies Formació ja aprovades. No es reactiva TASTET ni cap ruta desactivada.
- PAY: perfils privats `autentificacioPagament` i `autentificacioSecretaria`, transport de notificacions i outbox de CURS, callbacks històrics habilitats només per les seves gates originals. Cobreix els workers que reutilitzen aquests serveis (rebuts, denegats, manual, REGAL, PACK/GRUP, descomptes/USOC). No reexecuta workers, altera estats, factures o cobrament.
- Mirall privat i manifest SHA-256 actualitzats; pujar primer MailConfig a cada arrel indicada i després els fitxers runtime modificats. No pujar tests, registre ni secrets al web. 
- Probe privat existent DEV autoritzat: COPY, SECRETARIA i PAYMENT, resultat de connexió/TLS, AUTH quan aplica i MAIL FROM/RCPT a QA, sense DATA ni enviament. No obre BD en escriptura ni crea intents.
- Recuperació de l'intent anterior: conservar la conciliació privada de l'intent, verificar matrícula i journal/SMTP; no eliminació massiva ni reemissió automàtica d'una còpia incerta.

## Evidència i estat

IMPLEMENTAT: PHP WASM 8.3 parse de 59 fitxers, proves de MailConfig, transport simulat i diagnòstics UC107, proves estàtiques GRUP/PACK i auxiliars, perfils PAY PDO sintètic (19 + 21 asserts, adaptació local només del guard CLI per WASM). Test fake mysqli no executable al runtime WASM amb extensió MySQLi; es manté per PHP CLI sense extensions. No s'ha contactat amb servidor SMTP real, ni creat matrícules ni pagaments ni modificat credencials o flags. VERIFICACIÓ HOSTING/FTP/SMTP i recepció real a QA pendents; no GO E2E fins a pujada, probe i alta real conciliada. Cap canvi fiscal.


### Reprova DEV 30/12/2026, 19:04–19:09 CET

Proves HTTP reals amb identitats sintètiques, sense càrrec TPV ni alteració de flags:
- CURS (70 EUR): HTTP 409, ref. `9ec4a4b119fb9d54`. El log confirma `committed=1`, etapa `POSTCOMMIT_POBLACIONS_INSERT`, MySQL 2014 HY000 a `enviarInscripcio.php:1375`. Les tres notificacions prèvies i la còpia posterior van superar el control de transport configurat; això no prova lliurament ni mode efectiu. No repetir ni esborrar matrícula: el rebut i IDPAG ja s'han confirmat, cal recuperar la mateixa alta amb el mecanisme autoritzat. No s'ha obtingut l'enllaç des de la UI.
- PACK (105 EUR): HTTP 503, ref. `f92650761564f670`, `PAYMENT_LINK_PREFLIGHT`, `committed=0`, sense SQL error. La causa interna s'ha perdut a l'embolcall d'excepció; aquesta etapa és anterior a la reserva i el diari.
- GRUP (3 participants, 171 EUR): previsualització correcta, HTTP 503 a la submissió; consulta de recuperació no acredita alta completada. El log aportat no identifica la causa interna. No repetir una sol·licitud de resultat incert.
- Cerca limitada als marcadors QA a la bústia Gmail connectada: cap coincidència; no acredita ni refuta lliurament a la bústia privada configurada. REGAL, descomptes especials, BESCANVIA, TALLER i confirmacions de pagament reals encara no acreditats.

Correctiva tècnica: CURS elimina fetch dels INSERT auxiliars de mailing/poblacions, comprova execute/store_result, evita closeStmt duplicat i resol el destinatari FEUSOC amb SELECT únic i cursor propi abans dels efectes. Conserva la política de confirmació/revisió UC107. PACK/GRUP mantenen signador i política de transició exactes (inclosa compatibilitat de la fence CURS qualificada, ja present a main 24a2d617f372). Afegeixen diagnòstic tancat per causa de la prevalidació (àmbit/clau, gate concret, fence, TTL, DB, configuració nativa o desconeguda), sense valors ni secrets; PACK no marca UC107 intentat abans de començar el batch. No es pot atribuir l'error real PACK/GRUP a una gate concreta ni afirmar resolució a hosting fins a desplegar la classe correcta i revalidar. Cap gate relaxada ni recuperació destructiva.

PROVAT localment: 10 PHP WASM parse, 73 asserts de signadors agrupats (inclòs diagnòstic controlat i gates), contracte/model MySQL CURS en WEB/PAY i 4 SHA-256 del mirall. NO-GO per confirmacions de pagament E2E i enviaments finals fins a alta recuperada i verificació de bústia QA. Desplegar només fitxers runtime modificats: WEB `app/inc/GroupedPaymentAccessToken.php`, `app/DescompteGrup.php`, `public/ajax/enviarInscripcio.php`, `public/ajax/enviarInscripcioPack.php`; equivalents PAY sota `private/checkout-release/` i manifest (signador abans dels consumidors). No activar flags; no enviar de nou notificacions incertes ni crear nous pagaments.

### Verificació addicional DEV després de la correctiva

Consulta de només lectura a INTRANET DEV: la prova CURS de 70 EUR existeix com a matrícula 125471, IDPAG 3000064, 2027MICRO02A, un únic registre QA, 70 EUR pendents i 0 EUR pagats; sense factura. L'error era posterior a l'alta. No reemitir matrícula ni crear un nou IDPAG. L'accés d'autorització de pagador no habilita recuperar-lo des de l'estat «No inscrit»; no s'ha alterat ni intentat pagar.

REGAL: prova real de comanda sintètica de 30 hores (60 EUR), catàleg i previsualització funcionals; missatge de resultat incert ref 2f571860e3562f27. No s'ha obtingut link ni confirmació. Sense línia de log PHP no es pot acreditar l'etapa interna ni l'existència de reserva. No repetir ni pagar. Es completa preflight DEV del mode/correu de proves abans de reserva (mateixa política que CURS/PACK/GRUP) i diagnòstic tancat REGAL amb codi de clau, SMTP, pricing i gates, SQLSTATE i fitxer/línia segurs. No canvia cap gate, document fiscal, clau, flag ni política de reenviament. La causa real REGAL i confirmacions de pagament encara pendents de verificació hosting. Pujar també WEB app/RegalCurs.php i public/ajax/enviarInscripcioRegal.php, i còpies PAY private/checkout-release/ corresponents més manifest.

PROVAT addicionalment: parse PHP WASM de 4 fitxers, 7 casos de configuració SMTP REGAL abans d'efectes, paritat de l'endpoint i verificació de manifest. Proves de codi/sintètiques, no impliquen correu real ni comanda completada.
