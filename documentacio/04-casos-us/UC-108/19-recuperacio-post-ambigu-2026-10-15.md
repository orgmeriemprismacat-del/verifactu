# UC-108 — recuperació prudent davant fallada del POST del formulari

**Data de revisió:** 15/10/2026  
**Tall canònic auditat:** `main d2ce24affc851bea13b449323e6aaa77aab842ba`  
**Estat funcional:** NO-GO. Correcció puntual del navegador en branca, sense habilitar cap alta.

## Incidència contrastada

El recorregut directe `/inscripcions/tastets/{slug}` presenta el formulari (`web/pagina_inscripcions_tastets.php` → `web/js1619773569/mostrarInscripcionsTastets.min.js` → `web/ajax/mostrar_inscripcio_tastets.php`). En clicar, el JS envia un **POST** amb dades personals a `ajax/enviarInscripcioTastet.php`.

El handler **integrat a main** (blob `d463f9b25d51f3de9c6d2b6c706d74f7edd833ac`) és un bloqueig intencionat: retorna HTTP **503** `UC108_BACKEND_NOT_RELEASED` sense escriure ni enviar res. No existeix avui una nova alta executable. La comprovació de duplicats del mateix canal també resta bloquejada amb 503; l'existència del formulari i d'helpers de lectura/GET_LOCK no prova un writer.

En el JS de `main` (blob `eab84239a87723cec680833b44aa052350fc6b18`), `enviarInscripcio()` reactivava `#form_enviar_dades` després de **qualsevol** error AJAX de l'enviament. Quan el writer futur sigui real, un timeout, tall de connexió o 5xx després d'un POST podria seguir un INSERT reeixit però amb resposta perduda: oferir un segon clic sense reconciliació pot duplicar peticions o efectes. El mateix problema causa reintents inútils mentre el backend de main és el stub 503.

## Canvi aïllat i efectes

1. Deshabilitar `#form_enviar_dades` **abans** de l'AJAX: evita doble clic mentre el POST és pendent.
2. Per qualsevol fallada del POST (HTTP 0/4xx/5xx/timeout), deixar-lo deshabilitat, amagar modal de càrrega i avís de duplicat i mostrar una instrucció **constant**, sense `responseText`, token, URL ni dades personals: no reenviar el formulari i contactar amb secretaria perquè comprovi l'estat.
3. No crear cap reintent automàtic ni afirmar que un POST fallit no ha persistit. Un refresh encara pot tornar a presentar el formulari: aquesta protecció UI **no és idempotència de servidor**.
4. Preservar l'AJAX **POST**, els camps existents, rutes de WEB/PAY de l'entorn, el camí de confirmació i el codi actual dels altres handlers. Sense canviar endpoint, `.htaccess`, `sif/`, `original/`, `codi-drive/`, BD, SMTP, Moodle o flags.

**Fitxers:**
- `web/js1619773569/mostrarInscripcionsTastets.min.js`: **ADAPTAT** des del blob canònic existent (no restaurat des del codi històric).
- `web/tests/uc108_submission_failure_recovery_test.cjs`: **NOU**; extreu i executa la **funció real** de la font amb DOM i AJAX sintètics.
- `web/tests/run_uc108_transport_checks.sh`: **ADAPTAT**; conserva les comprovacions anteriors i afegeix sintaxi i execució del nou test.
- `web/ajax/enviarInscripcioTastet.php`: **SUBSTITUÏT INTENCIONADAMENT** per stub 503; no modificar/promocionar l'antic writer.
- `web/InscripcioTastet.php` i `web/ajax/mostrar_inscripcio_tastets.php`: **JA CONSOLIDATS** com a fonts estàtiques, no com a alta segura.
- Catàleg/detall `web/pagina_tastets.php` i `web/pagina_tastet.php`: **SUBSTITUÏTS PARCIALMENT** per vista read-only DEV; la CTA i el recorregut complet no existeixen.
- Confirmació/token/recovery, README de dossier i fitxes 17/18: **PENDENTS EN PR #869**; aquest canvi no en duplica el diff ni declara el seu contingut integrat.

## Contracte de prova reproduïble

```bash
node --check web/js1619773569/mostrarInscripcionsTastets.min.js
node --check web/tests/uc108_submission_failure_recovery_test.cjs
node web/tests/uc108_submission_failure_recovery_test.cjs
bash web/tests/run_uc108_transport_checks.sh
```

Prova pura: `enviarInscripcio()` executada amb `vm` sobre la font real; 6 escenaris `status=0,400,409,500,503,504(timeout)`: POST únic, botó deshabilitat abans i després, no navegació ni segon AJAX, neteja de modals, missatge fix recuperable i cap reflex de contingut remot. No cal dades d'alumnes, xarxa o credencials.

**Evidència executada en aquesta revisió:** 6/6 escenaris **PASS** amb la funció exacta extreta del blob de branca, sobre simulació de DOM/AJAX en JavaScript V8. Validació de sintaxi JS de font i fitxer test en V8 **PASS**. El nou `.cjs` s'ha versionat i queda preparat per executar amb Node en CI/checkout; **no** s'afirma haver executat aquí el runner complet des d'un clone ni CI verda. Les suites PHP històriques no s'han recomptat. Sense prova HTTP/Apache, MySQL, concurrència, SMTP, Moodle o entorns.

## Regles vigents i dependències

- `DEC-108-03j/k/l` i `03m`, **ACORDADES** al registre canònic: una **renovació de l'accés caducat** es demana per correu, secretaria/suport amplia manualment al campus fins a set dies des del canvi i envia avís manual amb la plantilla inicial. **Sense nova petició web.** Les antigues vies 03a/e/f d'autorització i segon formulari estan **SUPERADES PER DEC-108-03j/k/l** per a renovació. Aquest guard del formulari només afecta una **primera sol·licitud web** i no implementa renovació.
- `DEC-108-06 ACORDADA`: els tastets gratuïts es gestionen a WEB/intranet/campus, **fora del SIF**. No hi ha `NON_BILLABLE`, `FREE_SAMPLE`, factura ni AEAT. Compra posterior és una altra UC.
- `DEC-108-04/07`: mailing compartit i baixa; ni el retry d'una petició pot reactivar la baixa ni es resol aquí tastet A → baixa → tastet B.
- `DEC-108-01`: criteris d'expiració/retirada del token pendents de decisió; aquesta branca no toca cap token.

**Coordinació:** PR [#869](https://github.com/orgmeriemprismacat-del/verifactu/pull/869) és propietària de confirmació, tokens, proves i fitxa 17. Les dues discrepàncies documentals contra `main` (renovació i DEC-108-06) s'hi han documentat en comentari; corregir-les en aquella PR, **no** en una versió competidora. `#843` edita el registre compartit; aquesta branca no el toca.

## NO-GO i posteriors

Pendent: recuperar el catàleg/detall i formulari sense promeses d'alta falses; endpoint d'alta autoritzat amb idempotència durable per persona+tastet i request, transacció, resultat incert, índexs/esquema real i altres writers; productor/consumer de notificacions sense reintentar l'alta; baixes UC-125; operativa manual efectiva de secretaria/Moodle i proves E2E. El dump històric poblat del 13/10 és independent de verificar DDL i nous writers.

La protecció de navegador no substitueix la recuperació d'INSERT en servidor. Després de desplegament autoritzat del writer, cal provar timeout abans/després de commit real amb dues sessions i reobertura/reconciliació; **no** activar ara la flag del catàleg, executar migracions ni declarar UC completada.
