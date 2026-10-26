# UC-020 / 020a / 020b / 020c / 020d — tall parcial de reconciliació (16/10/2026)

> **ESTAT: AUDITORIA ESTÀTICA PARCIAL / NO-GO FUNCIONAL.** Aquest document registra evidència puntual del tall; **no** certifica execució, integració de les PR obertes, CI del nou HEAD ni desplegament. No substitueix la fitxa funcional ni dona per acabada cap UC.

## Baseline i governança
- Repositori: `orgmeriemprismacat-del/verifactu`.
- `main` llegit a `e786a4ce04e3d2664dbea5f1f80b87071cc5fcd7` (15/10/2026 21:38 UTC).
- Instruccions: `AGENTS.md` blob `c30d3d58bd74c7b2ffb4e474b734f8ab41eab9c3`; protocol `00-control/01-governanca/PROTOCOL-DECISIONS-2026-10-11.md` blob `cbaed7b42c4f4134b3d9ecce75b8af2ecc1c63da`. Registre de decisions consultat; la normativa de decisions exigeix distingir estat de branca, main i entorn.
- Dossier `documentacio/04-casos-us/UC-020/README.md` blob `55b99a9cabdbfbedda6cb44044e224c9c1b25f1c`; fitxa `uc-020.md` blob `f0afede2edc0c4f4ae73c90f42f07a42f7a4e535`.
- Fitxes 020a–020d continuen a `documentacio-pendent-validacio/06-fitxes-funcionals/`. Són esborranys estructurats, **no** proves de runtime; no promocionar sense revalidació per variant.

## Què hi ha verificat a main (lectura de fitxers, no prova executada)
- **UC-020 Alumne PrisMa:** `sif/src/Domain/PrismaStudentDiscountPolicy.php` blob `23919c1fef8d3241b7a12611864f878bbc67005c` implementa `ALUMNE_PRISMA_WEB_LEGACY_V2`. La política accepta historial amb pagament positiu, regal o `GENERAT` i no considera una factura només relacionada/no pagada com a dret automàtic. El consumidor ha d'excloure la matrícula actual i congelar la data d'avaluació. La presència del domini **no** prova E2E fins factura.
- **Alta WEB:** `web/inc/CourseRegistrationPriceGuard.php` blob `20e5d4f3b33f444e6aeefd56aee836d1944d6025` recalcula base i descompte des de BD, tracta les quantitats del navegador com a detector de preu caducat, rebutja saldo real i combinacions no permeses i invoca `CourseRegistrationPromotionGuard` per a codis. Cal provar-ne el camí d'entrada real, persistència i els flags per entorn abans d'afirmar que és activat.
- **UC-020a Carnet Jove:** `web/inc/buscarAlumneCarnetJove.php` blob `7287d90f3a7c9d6d585e7b77ad7958ea091021a3` només consulta el SOAP extern si `WEB_CARNET_JOVE_ENABLED` és cert; per defecte `$carnetJove=false`. Amb flag actiu exigeix SOAP, URL HTTPS i credencials; manca evidència de consulta real al proveïdor. El guard de preu demana selecció `checkCarnet`; aquesta selecció no equival per si sola a prova externa de dret.
- **UC-020c/d promocions temporals / codis:** `web/inc/CourseRegistrationPromotionGuard.php` blob `1fde33b90f89461e355f54431c254404bd96ab40` valida dos tipus: `trobades` reutilitzables (àmbit i expiració) i `promocions` úniques (titular, curs, vigència, ús i càlcul). Rebutja acumulacions `ACUM=1` i promoció + descompte ordinari. Cal verificar que el claim únic i les restriccions fiscals queden atòmics al commit i que BD/flags estan disponibles. No identificar 020c/d completades només per aquesta classe.
- **UC-020b i P05 / descomptes sensibles:** `intranet/ajax/alumnes/sendMsgValidatCurosDescomptes.php` blob `453bae55207bd2e7ab85b289fb27131342102afc` retorna **HTTP 503** i `return` al principi del fitxer; per tant el contingut legacy sota el guard (POST, sessió, rol, CSRF, requestId, conciliació SIF) **no és executable per aquesta entrada canònica**. No activar eliminant el guard sense una promoció completa de dependències, proves de navegador/rol i recuperació USOC.
- **Persistència i fiscalitat:** les fitxes preveuen `commercial_operation`, `discount_validation`, intents Redsys i snapshots; no s'ha verificat aquí una transacció MySQL, callback o outbox de punta a punta. Una decisió comercial no emet per si sola factura.

## PR i no-duplicació
- PR #112, #129 i #634: **merged** (confirmat per API). #655: **merged**, però la seva existència no acredita l'E2E del fraccionament.
- PR #637: **closed, unmerged**, incloïa recuperació P05 des de codi-drive; no copiar-la ni reactivar-la directament.
- PR #810: **closed, unmerged**; el fet que consolidés #787/#789 en branca no implica que el mutex / projector de saldo sigui al `main` revisat.
- PR obertes #900 (USOC/saldo), #906 (reintents USOC), #835 (CURS/JORNADA, cèntims i rebut mixt) i #874 (client PAY) comparteixen dependències; **no s'ha introduït cap implementació alternativa** en aquests fitxers.
- Les fonts `codi-drive/` i `original/` són referència històrica. Sense comparació de contingut completa, cada fitxer d'origen no examinat queda **PENDENT DE DETERMINAR**, mai incorrecte per defecte.

## Recorreguts de control i recuperació a verificar
1. Alta: POST WEB -> relectura autoritativa de preu / elegibilitat -> confirmar només si snapshot i opció coincideixen -> persistir alta i oferta -> crear intenció de pagament amb autoritat PAY/SIF -> Redsys -> callback idempotent -> worker/registre de cobrament/factura -> projecció WEB i notificacions post-commit. **Només peces aïllades revisades en aquest tall**.
2. Descompte documental/USOC: cua secretaria -> actor/permís/CSRF -> decisió durable SIF -> aplicació WEB/INTRA -> conciliació -> outbox. L'endpoint P05 examinat és ara 503, no camí executiu.
3. Error/preu canviat: exigir nova confirmació; descompte no acreditat, promociò no vàlida o acumulació no aprovada: denegar sense canviar import; conflicte/replay: mateix resultat per mateixa comanda i 409 davant divergència; fallada PAY/SIF: no escriure factura ni cobrar per ruta legacy alternativa. **Contracte de verificació, no comportament E2E provat.**

## Matriu de lliurament en aquest tall
| UC | Lectura estàtica | Codi integrat comprovat | Proves executades ara | E2E i entorn |
|---|---|---|---|---|
| 020 AP | Policy, preu WEB i dossier revisats | Peces presents; integració completa no demostrada | NO EXECUTAT | NO VERIFICAT |
| 020a Carnet Jove | SOAP guardat per flag | Adaptador present; elegibilitat real no demostrada | NO EXECUTAT | NO VERIFICAT |
| 020b sensible | Endpoint P05 barrat amb 503 | Barrera comprovada; procés executable no confirmat | NO EXECUTAT | NO VERIFICAT |
| 020c temporal | Guard de `trobades` | Validació present; commit/consumidor pendents | NO EXECUTAT | NO VERIFICAT |
| 020d codi | Guard de `promocions` | Validació present; claim/consumidor pendents | NO EXECUTAT | NO VERIFICAT |

## Següents gates, sense autorització implícita
- Verificar POST real i versions web/pay, proves PHP específiques per AP, 020a, sensibles i promocions, i tests de regressió amb BD MySQL 8 (incloent reintents i concurrència).
- Fer inventari fitxer a fitxer de `web/`, `intranet/`, `sif/` contra `codi-drive/` i `original/` abans de promocionar cap peça nova; preservar els guards nous.
- Reconciliar #900/#906/#835/#874 abans de modificar fitxers que aquests fronts ja toquen.
- Validar configuració privada per entorn, taules de promocions, permisos, SOAP sandbox/proveïdor, Redsys sandbox, SMTP redirigit, outbox i E2E controlat.
- Sense merge, FTP, migració BD, activació de flags ni desplegament en aquest canvi documental. **NO-GO** per declarar les cinc UC completades.
