# FAC044 · Revalidació 30/12/2026 · sessió i errors de la pantalla

Base del contrast auditat: `f59241708f74707cc70daeb00ef056d3b6563d55`; base de la PR: `2d466bd51e8fa13c85b679ea87eddd82bbaaa029`. Meriem informa haver desplegat els nou fitxers de les correctives anteriors. No s'infereix un desplegament dels blobs al hosting a partir de l'afirmació. No es requereixen els 15 expedients de proves.

## Observat físicament a DEV (abans del candidat)

- GET /facturacio/gestio-devolucions/: **401**, `FAC044_SESSION_REVALIDATION`, ref `cf3725286ce0a7a2` després de recarregar.
- GET /: formulari d'accés real. POST d'accés: **403**, `DEV_ACCESS_CSRF_REQUIRED`; no s'ha tramitat la credencial ni s'ha obert el portal. El formulari va estar obert un període llarg durant l'autorització segura; això és compatible amb una sessió/csrf caducats, no prova un defecte en la comprovació de CSRF ni en PAY. No hi ha reintents automàtics de login ni ús d'una altra sessió.
- No s'ha pogut verificar la baixa 125458, el PDF o les accions amb casos natius després dels nou fitxers. No s'han creat expedients, reserves, rectificatives ni moviments. Sense phpMyAdmin.

## Correctiva tècnica implementada

- Accés FAC044 GET: conservar HTTP 401 i diagnòstic original; presentar el shell d'accés no autenticat amb enllaç a la portada i advertiment de verificar l'historial abans de repetir una acció. Cap redirecció POST, concessió de permís, substitució de la sessió ni canvi del límit temporal.
- Accés DEV HTML: un POST amb CSRF invàlid continua en 403, abans del login; mostra un enllaç per obrir un nou GET. La configuració de credencial, bootstrap, POST no HTML i preparació mantenen el comportament anterior.
- FAC044 client: de les respostes HTTP fallides de justificants, decisions, consulta factura/PDF i alta ordinària, mostrar només el diagnòstic fix ja emès per la frontera (codi FAC044 i referència hexadecimal). Diferenciar sessió 401. Alta: no intentar llegir JSON obligatori en errors HTTP buits. Es mantenen exactament els bloquejos i missatges conservadors de relectura si una ordre pot haver tingut efecte.
- Actualització de prova estàtica obsoleta `fac044-original-tpv-static.cjs`: exigeix l'abast natiu únic i guard de retenció després de DEC-FAC044-DISPOSICIO-INTRANET-2026-12-28-04 i DEC-FAC044-RECTIFICACIO-SALDO-2026-12-28-05. No canvia cap política de negoci ni prova una operació real.
- Decisions vigents: DEC-INTRA-COMMON-BROWSER-AUTH-2026-12-25-01, DEC-INTRA-SHELL-COMU-2026-12-25-01, DEC-FAC044-ACCIO-INTRANET-2026-12-28-03, DEC-FAC044-INDIVIDUAL-RECTIFICACIO-2026-12-30-01. Sense nova decisió fiscal.

## Provat localment

- 9 suites Node de presentació/contracte INTRA (inclou nova sessió/diagnòstic) i 3 estàtiques PAY.
- 6 suites PHP WASM 8.5 de contracte pur PAY (direct receipt, operator, mass rectification/free retention, native disposition, native reduction, original TPV) i 1 INTRA (16 assercions factura contextual). Sense BD ni crides a serveis.
- Lint PHP WASM de 10 fitxers, incloent els serveis de rectificativa i baixa als nou fitxers, i node --check dels JS.
- No es modifica el bootstrap pinçat `comprovarSessio.php` ni `SifInvoiceReadContext.php`.

## Desplegament i acceptació

Només INTRANET DEV: publicar `app/IntranetDevAccess.php`, `app/pages/gestio-devolucions.php`, `public/js/gestio-devolucions.js` des de la fusió. Les proves i aquest document no es publiquen per FTP. Cap flag, migració, pin, credencial o cron nou. Reobrir la portada amb una sessió nova; verificar cua, cerca, fitxa, factures originals/rectificatives i previsualització PDF. Verificar cada acció econòmica amb el cas natiu corresponent i el seu fet real, sense inventar baixa, motiu, justificants o retorn; no executar el banc des de la pantalla.

**IMPLEMENTAT** al candidat; **PROVAT** localment; **VERIFICAT** només el 401/403 previ; **DESPLEGAT/QA DEV nou NV**. No GO de tot el circuit fins a la verificació HTTP/BD real. El perímetre complex ajornat es manté.

## Segon contrast físic DEV · després de recuperar la sessió

Sessió d'INTRANET DEV restablerta; s'ha contrastat el desplegament dels nou fitxers anteriors, **no** el de la PR #2872 publicada durant aquesta revisió. No s'ha repetit el POST d'accés ni s'ha creat cap acreditació, expedient de proves, rectificativa, baixa, reserva o moviment nou.

| Recorregut | Evidència real | Estat |
| --- | --- | --- |
| Cua FAC044 | 4 fitxes antigues exclusivament de consulta; 380 € pendents de retorn, 72 € per decidir. Cerca pel curs Coaching i codi 2027LOGO01, nom i edició de curs. | PASS lectura; no prova operativa |
| Modal pendent de retornar (125439) | Títol llegible, import total/parcial, data, TPV/transferència, referència, justificant, peu amb Indicar un problema / Cancelar retorn / Revisar el retorn. Controls no executables per fixture de consulta. | PASS presentació; NV execució |
| Modal pendent de decidir (125440) | Sol·licitar devolució / Conservar diners visibles però no executables; canvi de curs només quan l'origen natiu el permet. | PASS presentació; NV decisió i canvi |
| Factura relacionada 125440 | F1 A2026/2948, import net 72 €, vista de factura i accés a Facturació disponibles. | PASS consulta |
| PDF contextual | Missatge precís `READ_GATE_BOOTSTRAP_MISMATCH`, «el pin de sessió no coincideix amb el fitxer desplegat». | BLOQUEJAT configuració/desplegament; no substituir control |
| Baixa ordinària 125458 | Recuperació de preparació nativa, 180 € i F1 A2026/2956 correctes, decisió REVIEW original, referència CANCEL-eb542ebd3394a7ebeb601dff6bbdf356, cap baixa/retorn nou. Enllaç explícit a preparació rectificativa. | PASS recuperació, NV finalització |
| Preparar rectificativa A2026/2956 | Cerca original PASS; «Rectificar imports» → HTTP 503 `FISCAL_ROLES_CONFIG` a l'acció `grouped_members`, ref INTRA `8fee237a782e7b19`, ref PAY `e6859ee4dd4bfb3e`. | BLOQUEJAT precondició fiscal |

### Diagnòstic i remediació precisa, sense flags

- **PDF INTRAnet:** mantenir el control UC001/UC080. A la base `d42d041a6f8910471a9ffb3e6f62507fd38693a9` els fitxers `intranet/app/inc/comprovarSessio.php` i `intranet/app/SifInvoiceReadContext.php` tenen respectivament els Git blobs `5852b3560787d877a6c6a3373c72fe26097bf46d` i `14e20c6ea27cf042eda2a7e7bf955d6a1b54e99d`. Comprovar que aquests fitxers exactes estan desplegats (transferència binària, no alterar bytes), i actualitzar els pins existents `SIF_UC001_APPROVED_SESSION_BOOTSTRAP_BLOB` i `SIF_UC001_APPROVED_SIF_READ_CONTEXT_BLOB` a la configuració privada d'INTRANET DEV només si corresponen al contingut aprovat; no confiar en un blob diferent ni desactivar el canal.
- **Rectificació PAY:** l'acció `grouped_members` usa `fiscal_correction.write_roles` (`SIF_UC074_CLASSIFICATION_WRITE_ROLES`, CSV). `InternalFiscalCorrectionScopeResolver` emet l'error classificat només si no té rols configurats; si no coincideix el rol de l'actor emet un error de permís diferent. `sif/config/load-runtime-secrets.php` admet la clau canònica `SIF_*` del fitxer privat, sense sufix DEV necessari. Revisar la clau efectiva del PAY DEV `private/config/runtime-secrets.ini` (o fitxer seleccionat per `SIF_RUNTIME_SECRETS_FILE`), preservant exclusivament els rols fiscals existents i autoritzats. No inferir identificadors de rols d'un usuari, no copiar automàticament una altra ACL, no afegir privilegis. `SIF_RECTIFICATION_WRITE_ROLES` és un control diferent de la confirmació UC005; no substitueix la classificació. No hi ha prova que el carregador de secrets tingui un defecte.
- La PR #2872 ja fusionada millora recuperació d'accés i errors sense canviar aquests controls. Desplegar els tres fitxers INTRA indicats abans; aquest seguiment només és documental. No cal un cron, DDL, canvi de flags ni un lot QA. Després de verificar les dues configuracions, repetir lectura PDF i `Rectificar imports` sobre la preparació existent. La finalització només es verifica si hi ha decisió econòmica i fet fiscal/rebut reals.

**VERIFICAT DEV:** consulta/presentació i recuperació del cas real; **BLOQUEJAT DEV:** PDF contextual i terminal fiscal; **NV DEV:** emissió rectificativa, baixa definitiva, alta/reserva FAC044, retorns i altres decisions amb casos operatius. Cap GO integral. Els quatre expedients QA no són una mesura de completitud del circuit.
