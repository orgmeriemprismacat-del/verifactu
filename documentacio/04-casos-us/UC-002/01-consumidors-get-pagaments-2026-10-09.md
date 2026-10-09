# UC-002 · Consumidors dels dos endpoints legacy de pagaments

**Data d'auditoria:** 2026-10-09
**Tall de referència:** `main@64636cd59e1d6ddbb827097110ff2b69f7fee361`
**Estat:** dependència real identificada en la còpia Git; **no** acreditada la versió de producció ni la cobertura de tots els consumidors possibles.

## 1. Cadena de dependència comprovada per lectura de codi

| Punt del flux | Fitxer i línies del tall | Observació |
| --- | --- | --- |
| Pàgina d'alumne | `codi-drive/intranet-actual/alumnes-mostrar-alumne.php`, línia 53 | Carrega `/js/alumnes-mostrar-alumne.js?ver=2.1` (aquest, i no el .min.js, és el JS referenciat explícitament per la pàgina) |
| Selector d'acció | `codi-drive/intranet-actual/js/alumnes-mostrar-alumne.js`, línies 1452–1458 | `guardarPagamentInfo('save')` selecciona desar; `save-send` selecciona desar i notificar |
| Construcció de la petició | Mateix JS, línies 1461–1510 | Llegeix camps del modal de pagament i fa `$.ajax` amb `method: "GET"` a `alumnes/<nom>.php` |
| Tractament de resposta | Mateix JS, línies 1512–1547 | Espera `dataType: "html"`; revisa la resposta textual per mostrar èxit/error, i disposa de callback `fail` |
| Ruta de desar | `codi-drive/intranet-actual/ajax/alumnes/guardarDadesPagament_ConsultaInformacio.php` | A `main`: mutació legacy `GET`, blob `46d8277e43e58f57bf91a8dd5346089b22c36b5f` |
| Ruta de desar + notificar | `codi-drive/intranet-actual/ajax/alumnes/guardarEnviarDadesPagament_ConsultaInformacio.php` | A `main`: mutació legacy `GET` i notificació, blob `627575a766158d3d26013ffb82c041131c2ad5d2` |

**SHA fonts del consumidor:**
- Pàgina `alumnes-mostrar-alumne.php`: `83d6165b3e0fb243e475cbf5663b0dd6cc316e69`.
- JS carregat `alumnes-mostrar-alumne.js`: `e2c11a4db8b19b3783ac859a46fabe1ea91dec95`.
- JS minificat `alumnes-mostrar-alumne.min.js`: `1111ba059ed48df6440ff9b1cc3153b08648d69d` (conté també les crides literals però **no** es veu carregat en aquesta pàgina).
- Còpia de proves `alumnes-mostrar-alumne-prova.js`: `6403b2c6158ea0af2df8dd671af0f4fb1e26634b`, amb les mateixes crides.
- `js/alumnes-pagaments.js`: `ae4c48f87d5487d4a6085205ac9a11f6e05acf90`, sense coincidència literal amb els dos noms en aquesta lectura.

## 2. Risc de cutover

La PR [#277](https://github.com/orgmeriemprismacat-del/verifactu/pull/277) ha incorporat a `intranet/ajax/alumnes/` dos fitxers `HTTP 410 Gone` **autònoms i validats amb PHP CLI**. Aquests fitxers **no** estan desplegats. Si se substitueixen al servidor els endpoints antics sense canviar els consumidors, el modal de consulta d'informació continuarà fent les peticions `GET`, rebrà errors 410 i no completarà les accions `save` i `save-send`.

La resposta del tombstone és JSON, però el client examinat demana `html` i recorre a tractament textual d'èxit/error. Això no demostra necessàriament un èxit fals amb HTTP 410: `$.ajax` hauria d'entrar en `fail`. Cal provar el resultat real de la interfície.

**Bloqueig:** `NO_GO` a desplegament d'aquests endpoints mentre el modal i les seves accions no estiguin migrats al flux correcte.

## 3. Disseny de substitució que cal validar

1. Separar la **consulta** de dades d'alumne de les mutacions econòmiques.
2. Associar les operacions `save` i `save-send` amb el nou workspace o contracte SIF **segons el seu significat real**, sense traduir cegament els camps legacy a `registerPayment()`: alguns camps poden ser observacions, reclamacions o notificacions sense nou cobrament.
3. Exigir mètode POST, origen/rol, sessió i token CSRF als endpoints mutadors autenticats.
4. Per a qualsevol cobrament real, verificar factura SIF, idempotència/payload, registre econòmic, consistència amb IDPAG i resposta diferenciada `CREATED/REUSED/CONFLICT/ERROR` segons contracte real.
5. Desacoblar l'enviament de notificacions del commit fiscal; garantir que no hi hagi duplicats ni notificacions sense cobrament confirmat quan sigui aplicable.
6. Actualitzar el JS realment carregat per la pàgina i comprovar variants `.min.js` i `-prova.js` abans d'un desplegament. El contingut minificat pot seguir sent un consumidor en altres pàgines no examinades.
7. Prova E2E sobre TEST/PREPROD amb rols, CSRF, duplicats, errors, modal, notificacions i rollback. Identificar commit/hash desplegat en cada entorn.

## 4. Estats de verificació

| Dimensió | Resultat |
| --- | --- |
| DOCUMENTAT | **SÍ**: pàgina, JS, rutes, línies i blobs SHA |
| IMPLEMENTAT | **SÍ EN EL CODI LEGACY**: peticions GET; **SÍ A MAIN COM A CANDIDAT**: endpoints 410 a `intranet/` |
| VERIFICAT | **PARCIAL**: lectura de codi i prova CLI de la PR #277. No hi ha execució E2E del modal |
| PENDENT | Migració del modal, semàntica de save/save-send, CSRF, notificacions, contracte SIF, HTTP real i regressió |
| ACTUAL PRODUCCIÓ | **NO VERIFICAT**: sense versió/hash del servidor |
| FINAL | Cutover sense mutacions GET i sense pèrdua de funcionalitat acreditada |

**Abast explícit:** inspecció dirigida dels fitxers indicats, no escaneig exhaustiu de tot el repositori. L'índex històric `00-control/revisio-codi-drive-2026-09-25/rutes-i-crides.json` (212 rutes, 2.683 enllaços) no contenia els dos literals d'endpoint; això prova que aquell índex és insuficient per certificar absència de consumidors.
