# UC-116 · Reauditoria independent i correcció del cicle de custòdia

**Tall nou de main:** `ac7ca979e6e9019bf425f60054038c9f60a8b6d4`, 16/10/2026.
**PARCIAL / NO-GO funcional.** No s'assumeixen com a proves les auditories anteriors.
Canvi sobre la branca propietària #958, pare `3cd8126dbf8f896569db223456aaedb77f9cf184`; no hi ha una segona implementació del storage.

## Fonts, decisions i estats

Llegits AGENTS (blob `c30d3d58bd74c7b2ffb4e474b734f8ab41eab9c3`), README arrel/documentació/WEB/SIF/INTRANET, registre canònic, protocol DEC-GOV-2026-10-11-01, DEC-FRAC, plantilla PR, fitxa històrica UC-116 v2.2 (`e4eb68a90be247b28f7b685fa12cc44a227b6c1d`) i UML (`8df4b9466649b469514ebeb69b143400edac9d88`).

DEC116-01…05 **figuren com a acordades a la fitxa històrica**, que n'és font versionada: Secretaria revisa manualment; rols Secretaria/Gestió/Facturació amb abast diferenciat; retenció tres mesos des de resolució; no pagar pendent; denegació conserva matrícula i reconsulta AP/ordinari. No s'han localitzat aquests IDs al registre de main: falta reconciliar-hi la procedència; **no es presenta com una decisió comercial nova pendent** el fet de no cobrar pendent o conservar la matrícula. Permisos detallats, catàleg/prova mínima, pendents sense decisió, excepcions i final de mes continuen sense contracte tècnic complet. Aquesta correcció respecta el contracte de custòdia de #958 i no habilita cap rol.

| PR | Estat consultat | HEAD |
| --- | --- | --- |
| #941, revalidació documental | OPEN DRAFT, no integrada | `0ffecf26cc28ab852640c7df5aaae30b38d42104` |
| #950, contenció WEB | OPEN DRAFT, no integrada | `827cce4788b5be0fe0fb11e2f90b145870df6a34` |
| #958, storage i submission | OPEN DRAFT, no integrada; propietària d'aquesta correcció | `3cd8126dbf8f896569db223456aaedb77f9cf184` abans del canvi |
| #972, gates revisió/retenció | OPEN DRAFT, apilada sobre #958, no sobre main | `22126f4a82255abad10d5b35e2daf9e7cb95edda` |
| #906 / #915, JS compartit | OPEN, no integrades | `7dc2e281f34fa69df6eca12eb577f3dc7e3d455c` / `4c9b53b3c2827c694e62927b0bd0a0e93f62f9ef` |
| #963, preu/fallback/JS WEB | OPEN, no integrada | `ca179c0d8b96e835677a244196a9e8fadee17728` |
| #890 | MERGED | `da5c1ed5b6b5bd61debcd96dcb63578b6a6a60f6` |

#900 també consta integrada al tall nou; no conservar com a vigent l'antic bloqueig «#900/#890 obertes». El writer actual és adaptat i exigeix revisió dels fronts presents. #987 porta shell i handler de Secretaria USOC: **no promocionar una segona shell UC-116 sobre la mateixa ruta**.

## Recorregut real i procedència

| Peça | SHA blob al tall / procedència | Classificació i conclusió |
| --- | --- | --- |
| Upload WEB `ajax/enviarImatgeCarnetInscripcio.php` | main/codi-drive `b1c2be26bb29287150cf044099267afdf32cf630`; original `48c6962d2b6a5b1c4b0843288408276af118c838` | **Pendent d'adaptació/intégració #950**. A main encara hi ha `move_uploaded_file` a carpeta pública, nom nominal i HTML de correu amb URL pública. Diferència original d'adreça de correu, no restaurar. |
| JS inscripció | main `62beec20edb7009eecb86b5b1288e2287a032c94`; drive `b425a4bf8b80f14f54c3796cddaea906db20aac2`; original `73368bf3e290dc273754bffdccb78462ff913f42` | **Adaptat**, preservar millores. #950 i #963 s'encavalquen; reconciliació amb un sol propietari abans d'integrar, no nova còpia. |
| POST alta | `bdf5e99a683c0d89a1effe1ff4e4435807e0b052`; PriceGuard `20e5d4f3b33f444e6aeefd56aee836d1944d6025` | **Adaptat**, no promoure llegat. Preu autoritatiu no equival a prova; tipus 5–8 encara es basen en flags i no vinculen evidència SIF abans d'efectes. Guard preu compartit #963. |
| `intranet/ajax/mostrarMain.php` | `ab3dd6a9315474a7f4d6cbe88b013f68c7d7272a` | **Substituït**: dispatcher restringit a la ruta UC-001, no admet pantalla UC-116. **SUPERADA PER aquesta lectura** la descripció històrica de dispatcher general/permisos P03 com si fos actual. |
| Shell de revisió | drive `7921d95529e2bf1cd03368aeb8366b3abfc9e086`; #987 la porta per USOC | **Pendent de promoció reconciliada**, no copiar: sessió, assets d'intranet fixa i meta CSRF no connecten per si sols UC-116. |
| Wrapper decisió | `453bae55207bd2e7ab85b289fb27131342102afc` | **Substituït/bloquejat**: HTTP 503 i return abans d'includes/SQL/SMTP. #987 n'és front actual; no retirar barrera per UC-116. |
| `Intranet.php` | main `5fbd833c4e04922101ceb49d6df71c00b67d8d7d`; drive `1c264f683a9030c3e9954e0dd69dd6b42aeeef17`; original `80ad7ade3df319607e3ce2bcf5a12d9326b4db13` | **Adaptat parcialment**, no és executor canònic UC-116. Cos complet recuperat per blob; no s'ha executat. |
| DDL `discount_validation/evidence` | `00519e69952fad9ed62bcd5116b005b26b76e82c` / `4a7c29a2e92c7869835d567dcbd971a07abfca8b`; lifecycle `8e88764b359c32d81c5c2a210a8255c246a720af` | **Ja definit**, instal·lació física pendent de verificar. No s'ha executat DDL. |
| PrivateStorage/Submission | #958; servei Submission absent de main (404 al SHA fixat) | **Pendent d'integració**, correcció en aquest lot sobre el mateix front. |
| ReviewGate/RetentionGate | #972 | **Pendent d'integració**, només preflight; ni descàrrega, decisió ni esborrat. |
| Storage AEAT | domini diferent | **Ja consolidat per AEAT**, no substitueix la custòdia de justificants. |
| Accés hosting, còpies i documents antics | fora del codi verificat | **Pendent de determinar** amb inventari restringit; cap document personal o nom s'ha obert/publicat. |

Comparació focalitzada del fitxer gran, normalitzant només `LegacyConnexioWeb`→`ConnexioWeb`:
- `__mostrarPage_Alumnes_ValidarDescomptes`: main/drive/original iguals, SHA-256 del bloc `4a7747d8c8bbcf7300dfa2377779d58a06b77bef30e7af8873bbb03f7a1fe170`; conserva quatre URLs públiques nominals.
- `sendMsgValidatCurosDescomptes`: main/drive iguals `68b9149ad14074d8641ca282f0d03ecd172d8100a437c0915de6952e5ee42645`; original diferent `4dd74a3c7eec1ccf03f9e1fbb947003b5edf4560cdbd41de5c6693a9c10d832d`. Main preserva millores AP, però també canvia VALID_DESC/importe abans de correus i inclou causa personal al text. No restaurar aquesta via ni confondre-la amb el 503 del wrapper.

Seqüència desenvolupada #958: context intern autoritzat → lock validació PENDING → metadata PREPARED i commit → publicació privada no sobreescrita → nova transacció → **revalidació del pare i evidència** → READY → verificació d'integritat. No hi ha endpoint WEB→SIF ni consumidor de decisió que completi la seqüència. #972 pot verificar precondicions amb autorització aportada per un futur adaptador; això no crea sessió, decisió, outbox o pagament.

## Defectes reproduïts i corregits a la PR propietària #958

1. Replay d'una fila amb classificació PUBLIC o DELETE_AFTER ja assignat retornava èxit. Ara exigeix RESTRICTED i cap termini/marca/prova de supressió; també rebutja columnes lifecycle absents.
2. Resolució del pare després del primer commit permetia acabar una pujada nova en READY; replay READY també acceptava resolució intercalada.
3. Finalització no revalidava si l'evidència havia canviat durant la publicació física.

La mateixa verificació s'executa en preparar i, després del filesystem, sota locks **pare→evidència** dins la transacció de finalització. No es reescriuen files tombstone, no es recupera un expedient resolt i no es lliuren bytes.

Les proves de DELETED_AT sobre READY injecten **files incoherents**: la constraint 000031, si està aplicada i activa, ja les rebutjaria a MySQL. Són defensa addicional, no una prova que tal estat sigui assolible amb aquell CHECK. El canvi concurrent del pare i la classificació/termini no queden coberts per aquell CHECK. PDO fake simula intercalació determinista, **no demostra concurrència/ACID MySQL**.

Si la publicació física s'ha fet i la nova revalidació falla, s'emet conflicte i queda PREPARED amb bytes privats: **recuperació manual/reconciliació pendent**, sense esborrar proves ni retornar fals èxit. El servei no decideix sobre holds, versions substituïdes ni resolucions.

## Proves d'aquest tall

PHP 8.3.6 CLI, fonts parcials amb autoload real i dades sintètiques. Els fitxers de suport s'han tornat a escriure exactes i verificat hash Git abans de la passada final.

| Prova | Resultat |
| --- | --- |
| Runner ampliat contra Submission antic `d6f597c7624fceca574b3269cb6fe21ff254455d` | **13 PASS / 7 FAIL** reproduïts, sortida 1 |
| Runner ampliat amb correcció | **20 PASS / 0 FAIL**, sortida 0 |
| PrivateStorage, blob `57126e4ce3c329ac90184a049a1c93a7ddd638c3` | **25 PASS / 0 FAIL** |
| Review/Retention de #972 | **34 PASS / 0 FAIL**; combinació local, no s'ha rebasat ni integrat #972 |
| Barrera WEB de #950 | **16/16 PASS CLI**, no main ni HTTP |
| Lint de 10 PHP de SIF utilitzats | **PASS** |
| MySQL, locks reals, HTTP/Apache, sessions/rols, SMTP, Redsys, PDF/AEAT i E2E | **NO EXECUTAT** |
| Hosting/flags/migracions/FTP/desplegament | **NO EXECUTAT**; cap autorització inferida |

Logs [abans](../../05-proves-i-evidencies/UC-116/2026-10-16-replay-before.log) i [després](../../05-proves-i-evidencies/UC-116/2026-10-16-replay-lifecycle.log). Els 95 controls de la passada local combinen fonts de tres PR obertes; **no equivalen a suite main ni a CI verda**.

## Pendents de codi, decisions i entorn

- **WEB/PAY cobrament:** `JasomNovicePaymentGate::authorizeEnrollment` (`dc32241a09fa1151f700bf829ce205d3066af662`) només bloqueja VALID_DESC pendent per TIPUS=1. Executat amb dades sintètiques: **tipus 5/6/7/8 + VALID_DESC=0 permesos**, quatre resultats inesperats. El creador SIF CURS (`feb885e16323a0910437b066a2b7553d997af254`) comprova explícitament 1 i 4, no 5–8. Cal gate servidor en totes dues fronteres, sense creure el flag del navegador. No s'afirma cobrament efectuat.
- **Alta/evidència:** vincle matrícula/operació/subjecte/validació, autenticació WEB→PAY i gate abans d'alta/IDPAG/SMTP; preservar #963 i JS #950, no crear front competidor.
- **P03:** shell/dispatcher, lectura efímera autoritzada sense URL nominal, registre manual atòmic, revalidació de preu i oferta posterior. Coordinar amb #987/#906/#915; #987 és USOC, no prova documental social.
- **Comunicació:** outbox després de decisió persistent, missatge sense causa sensible/adjunt i deduplicació; el llegat no és la solució.
- **Retenció:** calculadora aprovada de venciments, worker de retirada física, backups/còpies i prova de supressió; el gate #972 no elimina res. Recuperació PREPARED/orfes i selecció entre versions pendents.
- **Integració:** #950/#958/#972 no integrades, #972 necessita incorporar aquest nou HEAD de #958 abans de declarar provada la seva branca completa. No merge automàtic ni resolució silenciosa de conflictes.
- **Configuració/dades finals:** root privat fora de tots els DocumentRoot/aliases amb permisos verificats, límits/MIME, esquema efectiu, grants per expedient, política de retenció, inventari restringit de còpies. Proves HTTP 403, replays MySQL, doble sessió, acceptació/denegació, pagament i supressió queden per a la campanya final segons ajornament vigent.

**UC-116 no acabada.** Canvis publicables de codi i proves en el front existent, sense merge, desplegament, FTP, DDL ni flags.

