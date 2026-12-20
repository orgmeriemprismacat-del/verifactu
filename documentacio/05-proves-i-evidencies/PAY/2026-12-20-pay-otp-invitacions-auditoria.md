# Auditoria PAY i OTP · 20/12/2026

Base inspeccionada: main `5947e1eefaf71a53376e10cd320c5315a4c1feaf` (#2212). Branca `fix/pay-otp-transitori-20261220`. Mode transitori. [Decisió](../../../00-control/01-governanca/DEC-PAY-INVITACIONS-TRANSITORI-2026-12-20-01.md).

## Resultat de lectura de codi i correccions candidates

| Punt | Defecte/risc i canvi |
|---|---|
| Nova emissió, inscripcions antigues i noves | CURS ordinari/afiliat, continuació i reintents emetien CBC o depenien de clau legacy. ci2 i gp3 independents de l'any; DEV TALLER ti2 amb el gate TALLER existent. REGAL v2 separat. |
| Recuperació antiga i redirecció | CBC només amb gate i clau activa única; resoldre l'IDPAG i tots els membres; comprovar estat, producte i deute exacte; cookie curta opaca; OTP abans de v1/gp3 nou. Sense noves altes. |
| Revocació i substitució | Mirall privat no reproduïa la barrera de recuperació WEB. Igualar rebuig; aplicar guard de bloqueig CURS/USOC i takeover GRUP; qualsevol journal LINK CURS impedeix promocionar el localitzador antic. cp2 vigent conserva el seu lector i propietari. |
| OTP, caducitats, reús | Relectura actual sota lock abans de reutilitzar grant; persistir sessió després de commit, no invalidar sessió prèvia per rate limit; grup comparteix lock entre request/verify; regeneració de sessió comprovada; revalidació abans de SMTP i de redirecció. |
| Canvi de pagador | Prova PAY interna amb l'enrollment ID/IDPAG, UUID de contacte, seqüència d'invitació, hash del destinatari i caducitat; la confirmació fiscal i l'endpoint Redsys la revaliden. No mutar el gestor. |
| Import pendent | Decimal exacte en localitzador i OTP; rebuig si no hi ha pendent o les dades són ambigües. No crear/canviar imports des d'URL ni OTP; servei econòmic autoritatiu intacte. |
| Validació servidor, Redsys | HMAC i rol PAYMENT_CHANNEL existents; prova d'accés actual dins del lock abans d'invocar el propietari de l'intent CURS, sense alterar l'algorisme de l'import, reserva, cobrament o callback. |
| Duplicats, concurrència, idempotència | No generar cap DS_ORDER des de l'enllaç, OTP o mail; conservar idempotència existent de Redsys i UC107. Nova exclusió mútua per OTP i prova CURS. No inferir absència de duplicats en MySQL/Redsys només amb contractes de codi. |
| Miralls | Actualitzar còpies privades concretes i SHA-256 manifest, no sobreescriure altres diferències WEB/PAY. |

## Proves i matriu d'acceptació

Executat: `node --test sif/tests/pay-otp-invitation-corrective-no-db.cjs` — **6 PASS**, comprovacions estàtiques i integritat de mirall. 
Preparat però no executat: `php sif/tests/Unit/PayOtpInvitationCorrectiveTest.php` i regressió `php sif/tests/Unit/HistoricalPaymentAccessTest.php`. L'entorn de treball no té PHP ni les bases de dades del projecte.

| Escenari amb dades sintètiques, sense diners reals | Resultat esperat | Evidència real |
|---|---|---|
| Antiga matrícula CURS pagable amb CBC actual, nova amb ci2 | Mateix IDPAG, OTP i URL neta; no alta nova | PHP/HTTP/MySQL pendent |
| CBC amb clau incorrecta, IDPAG ambigu, membre anul·lat, deute 0 | Denegació genèrica, cap intent | Prova PHP preparada, pendent |
| ci2 o ti2 manipulat, gp3 intercanviat PACK/GRUP o DEV/PRE | Denegat, sense fallback | PHP preparada, pendent |
| Pack/grup amb tots membres i pendent, amb i sense bloqueig | Valida producte i contacte, només un grant | PHP/HTTP/MySQL pendent |
| Reobrir ci2 antic després de ROTATE/REVOKE; obrir cp2 vigent | Antic denegat fins i tot si hi ha sessió anterior; vigent exigeix OTP | MySQL/HTTP pendent |
| Doble request dins 60 s; doble verify simultània; codi caducat | Un repte vigent; rate limit no perd codi; verify no doble ús | MySQL i navegadors pendents |
| Canvi de contacte/versió entre OTP, factura i intent CURS | Rebutjar intent abans de banc; cap mutació econòmica | MySQL/HTTP pendent |
| Import POST adulterat, peticions simultànies, callback repetit/fora d'ordre | Autoritat del motor existent; cap duplicat de cobrament/factura | Redsys sandbox/MySQL pendent |
| Pagament parcial, intent denegat, reobrir invitació | Només pendent revalidat; no nova matrícula | Redsys sandbox/MySQL/SMTP pendent |
| TALLER DEV gate existent i REGAL v2 | Preservar el banc original TALLER i el flux REGAL diferenciat | HTTP/SMTP/Redsys pendent |

## Pendents explícits / NO-GO

- Sense PHP CLI, MySQL del projecte, navegador autenticat, SMTP de proves o sandbox Redsys. No es declara verificat/desplegat ni GO per a fusió.
- El TALLER de PRE no tenia OTP autoritzat; es preserva el camí existent fora del gate DEV. No s'ha convertit TALLER PRE/PROD al circuit nou ni el seu motor bancari. L'antiga recuperació TALLER no s'amplia automàticament.
- REGAL no té IDPAG acadèmic: es conserva el format propi v2 vigent. No migrar les seves claus ni habilitar funcions PROD.
- PACK/GRUP no tenen un journal de versions cp2 equivalent; les revocacions durables i contactes es revaliden i el grant queda vinculat a l'abast. Una invitació sense versió individual encara pot iniciar OTP al contacte vigent quan no consta bloqueig explícit; no s'acredita retirada individual/reemissió versionada sense disseny i prova addicionals.
- No s'introdueix mecanisme per recuperar URL CBC signades amb claus ja retirades. Cap saldo accessible, moneder, canvi de gestor, canvi de motor compartit, migració o activació de flags.
- Revisar paritat de configuració WEB/PAY (secrets i gates ja definits), desplegament selectiu i compatibilitat amb proves existents. No es publiquen secrets ni dades reals. Actions ignorades.
