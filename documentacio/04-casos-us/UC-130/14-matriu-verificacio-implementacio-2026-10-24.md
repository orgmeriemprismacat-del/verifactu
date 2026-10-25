# UC-130 · Matriu de verificació de la implementació en branca

> **Actualització posterior del 25/10:** [reparació PAY i bootstrap complet](21-reparacio-pay-i-bootstrap-complet-2026-10-25.md). SUPERADA PARCIALMENT la manca de fonts, la migració exclosa i la manca de prova HTTP PAY local; es conserven les fotografies anteriors i el paquet WEB complet resta pendent de la decisió UC115.

**24/10/2026.** Continuació de la PR #1315 sobre la base `main@175bb506144a2b13223f310a83e5a79e8eb4536f`.
Contracte: matriu GI de #1301, incloses les decisions -03 de confirmació conjunta i -04 de primer cobrament.
Aquest document afegeix evidència del codi desenvolupat; no transforma les fotografies documentals anteriors en proves d'entorn.

**PASS local** vol dir que el component indicat s'ha executat en l'entorn de prova descrit.
**NO EXECUTAT integrat** vol dir que el recorregut amb sessió/BD/WEB/PAY/SIF reals encara no s'ha verificat.
Una mateixa fila pot tenir totes dues qualificacions. No hi ha cap PASS de hosting, banc, SMTP, AEAT o cursa real entre servidors.

## Suites i límits

| Clau | Fitxer sota `intranet/tests/` | Execució i abast |
|---|---|---|
| P | `uc130_group_proposal_preview_test.php`, `uc130_commercial_policy_test.php`, `uc130_fiscal_coverage_scope_test.php` | PHP 8.4 natiu: helper #1310, preview de composició i política pura; sense BD ni HTTP |
| V | `uc130_request_values_test.php` | PHP 8.4 natiu: imports enters, IDs, dates, motiu, actor servidor i hash canònic |
| H | `uc130_http_test.php` | Bootstrap/controlador reals amb sessió i files de rols sintètiques; CSRF/origen reals; un subprocess executa el rebuig 405 de l'endpoint |
| M | `uc130_commercial_mysql_test.php` | MySQL 8 local descartable: esquema UC130 i repositori/servei reals; fonts tarifàries/SIF i fence sintètics |
| C | `uc130_commercial_concurrency_mysql_test.php` | MySQL 8 local, processos PHP i connexions separats: versions, exclusivitat i recuperació de journal; no és una cursa amb un cobrament SIF |
| S | `uc130_sources_test.php` | Adaptador real amb PDO simulat; tarifes, pactes, cobertura, límits i errors; sense MySQL real |
| Q | `uc130_sources_mysql_test.php` | Adaptador real amb MySQL 8 i CREATE de fonts INTRA/WEB/SIF del repositori, dades sintètiques; no serveis del hosting |
| B | `uc130_workspace_browser_test.cjs` | Chromium executa el JS de producció amb transport API de prova; no connecta el navegador al backend PHP |

Les comandes, versions i recomptes del lot final s'han de llegir a l'evidència agregada del commit de publicació.
Els tests que carreguen CREATE només ho fan en bases locals descartables explícites; no s'ha aplicat la migració a DEV/PRE/PROD.

## Traçabilitat GI

| Cas | Criteri | Evidència local / codi executable | Acceptació integrada pendent |
|---|---|---|---|
| GI-01 | Crear grup amb tres matrícules | M: crear queda en esborrany; B: formulari real de creació; `CommercialService::create` | NO EXECUTAT HTTP+BD+fonts conjuntes amb tres matrícules |
| GI-02 | Afegir i salt de tram | B: POST stage i preview automàtic; Q/S: tram d'una edició amb recompte propi | NO EXECUTAT salt de tram complet des de navegador fins a fonts reals |
| GI-03 | Cursos/edicions diferents | PASS S/Q: imports per edició; Q també dues aules del mateix curs/any/mes amb `ID_PREU` diferents | NO EXECUTAT amb dades d'empresa al hosting |
| GI-03A | Pacte vigent i alternativa suggerida | PASS S: pacte conservat amb `suggested_cents`; M: recàlcul conserva pacte; P: valors efectius intactes | NO EXECUTAT cas exacte de quatre pactes i cinquè membre al circuit integrat |
| GI-03B | Descartar/caducar sense aplicar pacte | PASS M: descartar conserva membres/preus; codi `confirm` rebutja esborrany caducat | NO EXECUTAT caducitat integrada i comprovació de tots els sistemes |
| GI-03C | Confirmar substitució motivada | PASS M: pacte nou i membres es publiquen junts; H/V: autoritat i dades | NO EXECUTAT confirmació amb fonts/fence econòmic reals |
| GI-04 | Descartar sense efectes econòmics | PASS M: esborrany tancat i estat efectiu intacte; adapters S/Q només SELECT | NO EXECUTAT vigilància SMTP/SIF integrada |
| GI-05 | Commit comercial únic | PASS M: versió, membres, preus, auditoria i resultat idempotent dins una transacció MySQL | NO EXECUTAT contra totes les fonts autoritatives reals |
| GI-06 | Dues confirmacions concurrents | PASS C: dos processos/connexions reals, un 200 i un 409, una versió i cap snapshot duplicat | NO EXECUTAT HTTP concurrent del hosting |
| GI-07 | Factura/cobrament/intent anterior | PASS S/Q: factura sola REVIEW, cobrament confirmat LOCKED, callback incert REVIEW | NO EXECUTAT correcció o renovació econòmica pels propietaris |
| GI-08 | Preu comercial, WEB i saldo SIF separats | PASS Q: WEB 20 EUR i tarifa 80 EUR separats; B: columnes comercials/WEB i saldo no inventat | NO EXECUTAT validació de saldo fiscal de grup real |
| GI-09 | Receptors diferents | `paymentContext` només delega als circuits propietaris; UC130 no crea CHARGE | NO EXECUTAT separació efectiva de dos pagaments UC088 |
| GI-10 | Sessió, rol i CSRF | PASS H: 401/403, revocació de rol, Secretaria/Gestió resolts per nom i origen/token manipulats | NO EXECUTAT HTTP amb credencials/sessió reals del hosting |
| GI-11 | Replay igual i payload diferent | PASS M: mateix resultat i conflicte 409; V: hash canònic canvia amb el contingut | NO EXECUTAT pèrdua de resposta a HTTP real |
| GI-12 | IDPAG d'origen diferents | PASS M: referència històrica preservada; Q: cada matrícula conserva el seu IDPAG | NO EXECUTAT contrast abans/després en WEB/PAY reals |
| GI-13 | Errors de tarifa/SIF/BD | PASS M/S: rebuig de font canviada, SIF incert, fence absent i rollback; P: tarifa incompleta sense total fictici | NO EXECUTAT avaria física/host o tall real de comunicació |
| GI-14 | Cercador/paginació/privadesa | PASS M: cerca SQL preparada i comodins literals; H: company scope servidor; B: cerca UI | NO EXECUTAT càrrega, paginació i ACL de totes les empreses reals |
| GI-15 | Matrícula duplicada | PASS V/P: IDs duplicats rebutjats; M: unicitat activa MySQL i rollback complet | NO EXECUTAT duplicat per endpoint real |
| GI-16 | Una o dues matrícules | PASS M: grup d'una matrícula; V/P: no s'imposa el mínim WEB de tres | NO EXECUTAT alta completa d'una i de dues des de hosting |
| GI-17 | Afegir altra edició i elegibilitat | S/Q: lector d'edició exacta i matrícula existent elegible; pont `uc130-enrollment.php` delega alta UC107 | NO EXECUTAT alta UC107, places i adscripció integrada |
| GI-18 | Retirada de matrícula cobrada | PASS M: backend bloqueja qualsevol edició si hi ha primer cobrament; no hi ha baixa acadèmica ni devolució al repositori | NO EXECUTAT cas econòmic real UC016b |
| GI-19 | Recalcular refresca proposta | PASS M: recàlcul conserva efectius; B: petició i preview del JS real | NO EXECUTAT navegador→backend→tarifa real |
| GI-20 | Pacte manual motivat | PASS M/V: import exacte, motiu, actor servidor, dates i versió; B: proposta 75,01 EUR | NO EXECUTAT permisos/confirmació de pacte al hosting |
| GI-21 | Falta tarifa | PASS P: total candidat null; S: font absent/ambigua falla tancada; UI deshabilita confirmar preview incomplet | NO EXECUTAT resposta incompleta en el circuit real |
| GI-22 | Proposta no confirmada i pagament | `HttpController::payment` deriva l'abast de membres efectius, no d'enrollment_ids del navegador; no escriu operacions econòmiques | NO EXECUTAT prova conjunta de no-CHARGE/DS_ORDER a PAY |
| GI-23 | Preparar pagament confirmat | PASS H/B/S/Q: context i navegació a rutes propietàries, sense autorització econòmica implícita | NO EXECUTAT E2E UC112/016 |
| GI-24 | Mateix IDPAG i receptors diferents | IDs històrics intactes; una operació econòmica es torna a autoritzar al propietari | NO EXECUTAT E2E receptor únic per pagament |
| GI-25 | Resposta perduda després de commit | PASS M: journal durable; C: lector espera transacció en curs; B: recuperació sense reenviar confirmació | NO EXECUTAT tall físic exactament després de COMMIT |
| GI-26 | Altres actors i dades privades | PASS H: rols no aprovats i camps autoritatius falsos rebutjats; M/S: scope d'empresa revalidat | NO EXECUTAT revisió de tots els permisos/dades personals reals |
| GI-27 | 80+80+120 = total visual 280 | PASS B/P: 280 EUR comercial, saldo fiscal separat/no disponible | NO EXECUTAT validació visual amb dades reals |
| GI-28 | Proposta obsoleta/caducada | PASS M/C: versió obsoleta 409; `confirm` verifica expires_at i hash | NO EXECUTAT dues sessions HTTP i caducitat real |
| GI-29 | Propietaris/HEAD de PR | PASS revisió: #1301/#1310/#1287/#976/#1099 reconsultades; fitxers dels fronts econòmics intactes | No implica integració de les PR ni GO |
| GI-30 | Desplegament parcial/assets absents | H: runtime absent/desactivat retorna error; pàgina informa indisponibilitat; assets locals amb sintaxi comprovada | NO EXECUTAT desplegament parcial al hosting |
| GI-31 | Secretaria i Gestió autoritzades | PASS H: rols resolts a noms de BD sense IDs fixos; altres rols no hereten dret UC130 | NO EXECUTAT login dels dos rols reals |
| GI-32 | Grup d'una persona | PASS M: esborrany i confirmació d'una matrícula | NO EXECUTAT alta HTTP completa al hosting |
| GI-33 | Un membre en dos grups actius | PASS C: carrera entre dos grups, només un propietari; M: índex únic de MySQL | NO EXECUTAT concurrència a BD d'entorn |
| GI-34 | Trams per curs independent | PASS S/Q: recompte per ID_CURS verificat, també mateixa etiqueta acadèmica amb aula diferent | NO EXECUTAT fonts tarifàries de totes les edicions reals |
| GI-35 | Pacte amb import/motiu/autor/vigència | PASS M/V: persistència i validació d'aquests camps; autor des de sessió | NO EXECUTAT auditoria integrada amb autenticació del hosting |
| GI-36 | Pagat: UI bloquejada i POST rebutjat | PASS B: botons bloquejats; M: mutació directa 409 i latch persistent | NO EXECUTAT POST HTTP amb sessió vàlida i pagament real |
| GI-37 | Parcial/incert: editor tancat | PASS P/S/Q/M: confirmat LOCKED, desconegut REVIEW; devolució no reobre | NO EXECUTAT conciliació econòmica real |
| GI-38 | Preu i pendent de cobrament separats | Repositori només escriu sis taules UC130; UI pacte i navegació econòmica diferents | NO EXECUTAT ajust real del saldo pels serveis propietaris |
| GI-39 | Enllaç/transferència/manual delegats | PASS S/Q/B: context i enllaços als propietaris, sense crear intents per consultar | NO EXECUTAT reutilització/generació real i absència de duplicats PAY |
| GI-40 | Membres i preus junts | PASS M: primera i següent confirmació actualitzen la mateixa versió comercial | NO EXECUTAT amb fonts/UC107/SIF reals |
| GI-41 | Error i rollback complet | PASS M: unicitat fallida no deixa ni el primer membre nou ni snapshots de preu ni nova versió | NO EXECUTAT fallada física de BD d'entorn |
| GI-42 | Dues versions concurrents | PASS C: connexions separades, una confirmació i un conflicte 409 | NO EXECUTAT dues sessions HTTP del hosting |
| GI-43 | Mateix requestId/hash diferent | PASS M: replay i payload conflict; C: journal no anticipa NOT_FOUND durant COMMIT pendent | NO EXECUTAT HTTP perdut/reintent entre servidors |
| GI-44 | UC107 persisteix i adscripció falla | Pont UC107 és només navegació autenticada; el servei comercial no dóna de baixa cap matrícula acadèmica | NO EXECUTAT matrícula real, fallada i represa/conciliació UC107 |
| GI-45 | Confirmació pagat/parcial/incert | PASS M: 409 per primer cobrament i 503 per cobertura incerta/fence absent; B: editor bloquejat | NO EXECUTAT POST amb cobrament SIF real |
| GI-46 | Pacte i tarifes de diferents cursos | PASS S/Q: pacte preservat, alternativa disponible, recompte d'edició propi; M: confirmació conjunta | NO EXECUTAT escenari complet multi-curs amb pacte a hosting |
| GI-47 | Primera fracció de 0,01 EUR | PASS S/Q: CHARGE confirmat d'un cèntim bloqueja i REFUND posterior no reobre | NO EXECUTAT càrrec real d'un cèntim |
| GI-48 | Un membre cobrat del grup mixt | PASS P/S/Q: qualsevol observació confirmada bloqueja el conjunt | NO EXECUTAT grup mixt amb membres/cobraments reals |
| GI-49 | Diversos IDPAG d'origen | PASS Q: cobertura per tots els ID_INSC i rebuts atribuïts; IDPAG no és clau del grup | NO EXECUTAT reconciliació completa de relacions històriques al hosting |
| GI-50 | UI tancada i POST forçat | PASS B: controls tancats; M: servei rebutja mutació sense canvis comercials; H: CSRF no dóna permís extra | NO EXECUTAT POST forçat a HTTP amb cobrament real |
| GI-51 | Següents fraccions disponibles | PASS B/Q: consulta i enllaços econòmics continuen amb editor LOCKED | NO EXECUTAT cobrament legítim de fracció restant a UC propietària |
| GI-52 | PENDING/callback tardà/lector caigut | PASS P: PENDING no és PAGAT; S/Q: callback incert REVIEW; S/M: caiguda/absència falla tancada | NO EXECUTAT callback tardà real ni avaria de xarxa SIF |
| GI-53 | Cursa primer cobrament/confirmació | `withConfirmationFence` exigeix protocol del propietari; PASS S/M: absència bloqueja l'aplicació | **NO EXECUTAT** fence compartit amb escriptors SIF ni cursa real entre sistemes; C només prova concurrència comercial |
| GI-54 | Factura sense pagament/devolució | PASS S/Q: factura sola REVIEW sense afirmar PAGAT; cobrament històric continua LOCKED encara que saldo net sigui zero | NO EXECUTAT tractament fiscal de rectificativa/devolució; PENDENT VALIDACIÓ FISCAL |

## Verificacions que segueixen pendents

No s'han executat les 17 proves UC107 expressament ajornades, ni les regressions globals UC091/118/112/016/021/023/088/006 en entorns reals.
Cal revisar/aplicar el model comercial amb autorització, configurar la sessió/BD/ACL i el pont UC107, i acordar/verificar el fence econòmic compartit abans d'habilitar confirmacions reals.
El fitxer SQL candidat i les proves locals no autoritzen migracions, flags, merge, FTP ni desplegament.


## Continuació connectada de la mateixa PR · evidència posterior

**SUPERADA PARCIALMENT** la manca de prova navegador→PHP→MySQL dels apartats
anteriors: `uc130_fullstack_browser_test.cjs` executa 42 comprovacions PASS amb
page/JS/API PHP/repositoris i fonts MySQL reals, els 27 triggers SIF del protocol i locks WEB
instal·lats només en la fixture. El bootstrap de credencials és sintètic; els rols
es llegeixen de MySQL. Hosting i banc continuen NO EXECUTATS.

| GI afectats | Nova evidència local | Límit conservat |
|---|---|---|
| 01–06,10–15,19–21,25–28,40–43,46 | HTTP complet (42 PASS), comercial MySQL (36 PASS), concurrència (10 PASS), HTTP/auth (53 PASS), fonts (36 PASS); hash canònic del pacte després del roundtrip JSON | Casos exactes i dades d'host no certificats per equivalència |
| 17,44 | UC107 association MySQL (32 PASS): rebut COMMITTED, matrícula/IDPAG intactes, REVIEW, represa/replay després d'un commit o descart | Alta real UC107/places i les 17 proves finals ajornades no executades |
| 08–09,22–24,38–39,51,54 | Snapshot PHP (28 PASS), outbox MySQL (33 PASS), UI continuació (34 PASS): versió/preu/receptor/edició exactes, replay, conflicte 409, no CHARGE/enllaç alternatiu | Consum automàtic per nous creadors econòmics pendent; ACK no és pagament |
| 36–37,45,47–50,52 | HTTP complet (42 PASS): primer cèntim provoca LOCKED i POST forçat 409; PENDING/REVIEW; consultes/circuit econòmic disponibles | Banco/callbacks reals no executats |
| 53 | Protocol SIF MySQL (52 PASS): escriptors I/U/D i DDL en processos separats; locks WEB MySQL (9 PASS): canvi de tarifa i inserció de tram exclosos; tots dos protocols a l'HTTP complet (42 PASS) | Candidat global pendent revisió de càrrega/grants/instal·lació; no prova de banc ni atomicitat global |

Consultar [dossier16](16-coordinacio-handoffs-uc107-i-http-integrat-2026-10-24.md)
i l'evidència JSON de continuació per comandes, hashes i abast. Cap migració
operativa, grants/flags del hosting o desplegament s'han executat.

## Tall final de preparació · 25/10/2026

**SUPERADA PARCIALMENT** la dependència anterior de consumidor sense implementar: el pont és a **#1315, codi e272abba00e736d4cd5b3f91b250a493cedbb702**, i el consumidor canònic és a **[#1318](https://github.com/orgmeriemprismacat-del/verifactu/pull/1318), 703b18a7224c2e8b692e95abf2cfb9021eb31171**, sobre l'owner #976. Tots dos són DRAFT, no main. Es conserven els recomptes històrics anteriors; no són els recomptes del tall actual.

| Bloc | Estat del recorregut preparat i procedència | Evidència local actual / límit |
|---|---|---|
| P0 cerca | Pantalla/API/repositori de #1315; rol actual rellegit d'usuaris.ROLS/rols | HTTP integrat 43 PASS i HTTP/auth 64 PASS, inclosa revocació d'assignació amb sessió antiga; hosting no verificat |
| P1 crear | Empresa i matrícula mínima, esborrany persistent i unicitat activa del mateix repositori | Regressions comercials/HTTP anteriors conservades; no alta operativa |
| P2 fitxa | Versió efectiva, imports comercials i WEB separats, cobertura SIF i editor bloquejat | HTTP integrat 43 PASS, primer cèntim i POST rebutjat; cap banc real |
| P3 membres | Adscripció/reprendre UC107 del lot anterior, sense repetir matrícula acadèmica | UC107 association 32 PASS històrics; les 17 proves ajornades continuen ajornades |
| P4 preus | Tarifes per edició, pactes i COMMIT conjunt del mateix servei comercial | Roundtrip MySQL JSON i confirmació integrats; sense canvis fiscals per mera proposta |
| P5 pagament | Consentiment inicial, bridge, verificació de receipts i pantalla a #1315; creador/launch/guard legacy a #1318 | Bridge MySQL 58 PASS per variant completa/fraccionada; owner15, fraccions5, consentiment41, guard24, formulari20 PASS; UI owner61 PASS. Nova sessió HTTP PAY completa i hosting no executats |
| P6 historial | Journal i auditoria comercial/continuacions del mateix repositori | Receipts actuals comparats amb hash/import/ordre originals; snapshot51 i handoff41 PASS; cap ACK es declara cobrament |

| GI afectats | Evidència nova que amplia el tall anterior | Límit conservat |
|---|---|---|
| 08–09,22–24,38–39,51 | Consum real del contracte, fraccions 40,01+35,00=75,01 amb WEB80 intacte, replay de la mateixa petició ja cobrada, IDPAG compartit/subconjunt; creadors legacy protegits abans de staging | Descomptes/promocions especialitzats i deute/manual mantenen owners específics; no certificació global de tots els circuits |
| 40–46 | Permisos actuals, rebut immutable, recuperació i proof de requestId; dos PDO SIF han de compartir esquema i server_uuid | UC107/places d'entorn i fallades físiques entre servidors no executats |
| 47–54 | Fence/admissió72 PASS; dues connexions/processos, exclusió abans de locks de fonts i release; propietari valida cada fracció i atribució exacta dels fons | Protocol global pendent revisió tècnica/càrrega i permisos; rectificacions postcobrament pendents validació fiscal |

Paquet de revisió de **49 entrades** generat i hashes comprovats; preflight63 i paquet23 PASS locals. **El release PAY complet continua bloquejat** per 100 dependències prèvies declarades absents i la FK/col·lació de l'outbox WEB. Les fixtures owner exclouen expressament aquella migració. Aquesta matriu no declara UC130 tancada globalment ni autoritza activar-la.

[Dossier 19](19-consum-economic-consentiment-i-enllacos-2026-10-25.md) · [evidència actual amb abast i hashes](../../05-proves-i-evidencies/UC-130/2026-10-25-owner-consent-checkout-package.json). Sense merge, DDL/grants operatius, flags, FTP, desplegament, SMTP o AEAT.
