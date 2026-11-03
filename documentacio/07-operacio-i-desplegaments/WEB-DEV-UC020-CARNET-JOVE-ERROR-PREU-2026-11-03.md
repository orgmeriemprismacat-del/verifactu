# WEB-DEV · UC-020a · Error en marcar Carnet Jove (03/11/2026)

## Incidència reproduïble a la UI

A `/inscripcions/acompanyar-infants-adolescents-perdues-dol/11/2026`, en marcar el descompte Carnet Jove, el preview `ajax/calcularPreu.php` pot respondre HTTP 503 perquè no es pot verificar el dret. La UI anterior obria el modal genèric d'«error en el càlcul del preu» però deixava `#modalLoading` visible, amb el spinner superposat al modal d'error. També mantenia visible una tarifa anterior, p. ex. Alumne PrisMa, malgrat haver invalidat internament el càlcul.

La causa exacta del **503 al hosting** no s'ha verificat: pot ser el gate `WEB_CARNET_JOVE_ENABLED=0` (valor per defecte), configuració SOAP incompleta, transport/timeout o resposta desconeguda. No inferir de la captura quin d'aquests motius s'ha produït.

## Correcció limitada i segurament recuperable

- `web/public/js1619773569/mostrarInscripcions.min.js`: el tractament d'errors del preview tanca primer `#modalLoading` i obre `#modalErrors` després de l'esdeveniment Bootstrap 4 `hidden.bs.modal`. Els errors 503 reconeguts mostren un missatge concret sense injectar el `responseText` de la xarxa com a HTML. En absència de document vàlid avisa abans de verificar CJ.
- Una fallada invalida el preu anterior també visualment (`pendent de verificació`) i el valor numèric del preview; no autoritza confirmar la inscripció. La petició posterior recalcula des de la tarifa base i conserva el control de versió perquè una resposta antiga no sobreescrigui el càlcul nou.
- `web/public/pagina_inscripcions.php`: nova versió de la URL del JavaScript per evitar que el navegador continuï carregant el bundle anterior.
- `web/tests/uc020_carnet_jove_price_error_modal_test.cjs`: prova de regressió sintètica del modal i del 503, sense xarxa.

**No es modifica:** `web/public/ajax/calcularPreu.php`, adaptador SOAP, criteris d'elegibilitat, jerarquia CJ → Alumne PrisMa → tarifa ordinària, POST fiscal o SIF. Una fallada de verificació no es tracta com una denegació; no aplicar un descompte suposat ni iniciar Redsys.

## Configuració pendent de comprovació real

Al procés PHP de WEB-DEV comprovar (sense copiar-ne els valors al repositori):

1. `WEB_CARNET_JOVE_ENABLED` en l'entorn efectiu de PHP. Amb `0` o absent, la verificació CJ falla deliberadament amb 503.
2. Si es vol connexió real autoritzada, verificar la presència de `SoapClient`, `WEB_CARNET_JOVE_WSDL` HTTPS, `WEB_CARNET_JOVE_USER` i `WEB_CARNET_JOVE_PASSWORD`, amb certificat i sortida HTTPS operatius.
3. Les credencials i l'activació són una decisió d'entorn independent; **no** canviar el flag a `1` sense tenir servei validat, ni fingir el dret en el checkout. En DEV no existeix aquí cap mock autoritatiu de CJ.

## Verificació i desplegament

- Executat sobre la funció JavaScript real extreta de la branca GitHub: **6/6 escenaris funcionals sintètics PASS amb V8** (503 CJ, 503 genèric, error de connexió, document absent, carregador no visible i resposta superada). No equival a prova de navegador Bootstrap real.
- Prova Node versionada: `node web/tests/uc020_carnet_jove_price_error_modal_test.cjs`. Executar-la en un checkout local complet abans d'integrar; no atribuir-li PASS Node fins executar-la.
- Pendent: `node --check web/public/js1619773569/mostrarInscripcions.min.js`, regressions UC-020, PHP/MySQL real, SOAP i comprovació navegador WEB-DEV.
- Desplegament FTP selectiu **després de revisar/fusionar**: `web/public/js1619773569/mostrarInscripcions.min.js` → `htdocs/public/js1619773569/` i `web/public/pagina_inscripcions.php` → `htdocs/public/`.
- Comprovar amb i sense CJ: un 503 deixa de mostrar spinner i indica «No s'ha pogut verificar el Carnet Jove»; desmarcar CJ i recalcular pot recuperar una tarifa AP només si el servidor la verifica. Amb SOAP real, un `false` explícit pot permetre el fallback AP, mentre un timeout/error/valor desconegut ha de continuar bloquejant el preview.

## Comprovació de disponibilitat del proveïdor (03/11/2026)

- El client de `original/web/inc/buscarAlumneCarnetJove.php` utilitzava una URL de WSDL **HTTP** amb NuSOAP. El client actual d'UC-020a només accepta `WEB_CARNET_JOVE_WSDL` amb esquema **HTTPS**, tant al preview com a la validació POST. Per això no és correcte reutilitzar l'antic WSDL HTTP: cal una URL HTTPS oficial i compatible, confirmada per l'Agència Catalana de la Joventut. No rebaixar la validació per compatibilitat.
- La pàgina principal oficial `https://www.carnetjove.cat/` redirigeix el 03/11/2026 a `/manteniment/manteniment.html`, que indica manteniment extraordinari del web. Això **no prova** que el servei SOAP sigui inaccessible, però impedeix inferir disponibilitat del servei només perquè existeix el portal.
- La consulta externa de la URL històrica transformada a HTTPS no ha pogut confirmar el WSDL real: cap credencial i cap document personal han estat enviats. WEB-DEV tampoc no ha estat accessible des de l'entorn de comprovació, tot i que existeix una captura d'usuari del formulari en funcionament; no confondre limitacions d'accés amb caiguda del servidor.
- La plantilla versionada `web/app/inc/development-php-process.environment.example.txt` no configura `WEB_CARNET_JOVE_*`. Això no és evidència de l'estat de les variables efectives de Comvive: cal verificar-les dins el procés PHP real, sense publicar secrets.
- El POST d'inscripció revalida l'elegibilitat CJ amb `CourseRegistrationPriceGuard`, de manera que un preview aparentment correcte no substitueix la prova de POST sota el mateix entorn.
- La suite JavaScript versionada s'ha executat també com a font exacta dins V8 amb adaptadors de les API Node: **29 assercions PASS**. No constitueix execució Node nativa ni navegador.

**Estat:** codi implementat en branca; comprovacions V8 sintètiques; no integrat, no desplegat, no verificat en PHP/hosting/SOAP. **NO-GO per declarar operativa la validació CJ** fins a completar verificació d'entorn i prova amb identitat autoritzada.

## Diagnòstic configuracional per navegador amb l'eina DEV existent

Aquesta PR amplia `web/app/scripts/preflight-course-dev.php` (script privat); **no crea cap endpoint públic nou**. La pàgina `web/public/ajax/dev-course-preflight.php` ja exigeix el host exacte `web-dev.prisma.cat`, `SIF_ENV=development`, token privat de mínim 32 caràcters i POST. El diagnòstic de CJ s'afegeix a l'objecte `checks`, sense revelar valors de configuració ni consultar el proveïdor.

Passos després del merge autoritzat i de copiar els fitxers canònics a WEB-DEV:

1. Confirmar que `SIF_ENV=development`, `WEB_DB_NAME=web_dev` i `WEB_DEV_PREFLIGHT_TOKEN` és un token aleatori robust del procés PHP (no publicat, no enviat per URL).
2. Obrir `https://web-dev.prisma.cat/ajax/dev-course-preflight.php` i introduir el token al formulari POST; cal haver desplegat el PHP de l'endpoint i el script privat corresponent. El resultat retorna exclusivament booleans i estats generals.
3. Revisar `carnet_jove_enabled`, `carnet_jove_soap_extension_available`, `carnet_jove_wsdl_https_configured`, `carnet_jove_user_configured`, `carnet_jove_password_configured`, `carnet_jove_preview_adapter_exists`, `carnet_jove_post_guard_exists`, `carnet_jove_active_tariff_any_course`. El booleà `carnet_jove_configuration_present_not_verified` només implica prerequisits locals; no és una prova de connexió.
4. `GO_CARNET_JOVE_LIVE_VALIDATION` és **sempre fals** en aquest preflight: cal prova autoritzada posterior de disponibilitat SOAP, resposta `true` i `false`, i revalidació POST sense cobrament. En acabar, retirar l'endpoint temporal segons el protocol existent.
5. No activar `WEB_CARNET_JOVE_ENABLED=1` només perquè les altres variables tinguin valor. El WSDL històric de 2018 era HTTP; comprovar amb l'ACJ l'endpoint **HTTPS** actual, les IP autoritzades si s'escau, els usuaris de prova vigents i la rotació de credencials. No compartir contrasenyes per correu o GitHub.

**Comprovació SQL només lectura, per inspeccionar tarifes actives de qualsevol curs** (no acredita la del curs concret ni la titularitat de ningú):

```sql
SELECT ID_PREU, CURS, MES, TIPUS, PREU, DATAI, DATAF
FROM descomptes
WHERE TIPUS = 2
  AND DATAI <= CURRENT_TIMESTAMP
  AND (DATAF IS NULL OR CURRENT_TIMESTAMP <= DATAF)
ORDER BY ID_PREU, CURS, MES;
```

Per al curs de la incidència cal contrastar els valors amb `curs.ID_PREU`, el codi i l'edició 11/2026 abans de declarar la tarifa disponible.

**Evidència nova:** `web/tests/uc020a_dev_preflight_safe_config_test.cjs`, 26 comprovacions de font **PASS a V8 amb adaptadors de Node**, sense PHP/DB/HTTP. Les proves reals del preflight al hosting, l'extensió SOAP i el servei segueixen pendents. Esborrany de consulta tècnica a l'ACJ preparat a Gmail, **no enviat**.

## Continuació 03/11/2026: validacions i consulta oficial

- Consulta tècnica **ENVIADA** el 03/11/2026 a `alta.carnetjove@gencat.cat` amb còpia a `carnetjove@gencat.cat`, sol·licitant WSDL HTTPS vigent, mètode `usuariExistent`, credencials rotades, IP autoritzada i identitats sintètiques de prova. Sense contrasenyes ni DNI. No donar per rebuda una resposta fins que consti.
- El contacte de col·laboradors `alta.carnetjove@gencat.cat` apareix al web oficial, però l'accés directe al portal `carnetjove.cat` redirigeix avui a una pàgina de manteniment extraordinari. **No s'ha comprovat que l'API SOAP funcioni**.
- El WSDL HTTPS de compatibilitat derivat de l'URL històrica no ha pogut confirmar-se per GET extern; no s'ha fet cap petició amb identificació personal, credencials ni POST al servei.
- Proves executades amb el codi exactament versionat sobre `main` vigent: **29 assercions V8** dels modals i **26 assercions V8** del preflight. La sintaxi del nou bloc PHP també s'ha provat aïlladament amb PHP CLI 8.4.24, amb quatre combinacions de configuració sintètica (OFF, URL HTTP rebutjada, URL HTTPS acceptada com a format, URL HTTPS amb credencials incorporades rebutjada). El bloc testat per separat no constitueix ni lint de l'arxiu PHP íntegre ni prova de SOAP/DB/HTTP.
- Sense accés autenticat FTP/Comvive ni al token de preflight de WEB-DEV, no s'ha pujat cap fitxer al hosting ni es pot demostrar el resultat del diagnòstic PHP real. Una integració de codi a GitHub és independent del desplegament.

**Nota d'entorn:** els valors del preflight són evidència de configuració *quan s'executa realment a WEB-DEV*. El booleà `GO_CARNET_JOVE_LIVE_VALIDATION` roman `false` per disseny; no s'ha concedit cap descompte.
