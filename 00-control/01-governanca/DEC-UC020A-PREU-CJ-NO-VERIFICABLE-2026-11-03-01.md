# DEC-UC020A-PREU-CJ-NO-VERIFICABLE-2026-11-03-01 · Presentació del preu quan el Carnet Jove no es pot verificar

**Data:** 03/11/2026 (Europe/Madrid). **Àmbit:** UC-020/020a, formulari WEB d'inscripció individual. **Estat funcional:** ACORDADA per correcció explícita de la responsable durant la revisió de WEB-DEV. **Estat tècnic:** implementació candidata en branca; no integrat ni desplegat.

## Problema i instrucció

Quan la consulta externa del Carnet Jove no és possible, l'endpoint `web/public/ajax/calcularPreu.php` retorna HTTP 503 i el formulari presenta «Preu: pendent de verificació» i un modal d'error. Això amaga la tarifa independent d'Alumne PrisMa i pot induir a pensar que el Carnet Jove ha estat denegat. La responsable demana recuperar la presentació original del preu amb un text breu entre parèntesis indicant que no s'ha pogut verificar el Carnet Jove, i revisar la condició d'Alumne PrisMa.

## Regla exacta

1. Una fallada tècnica, desactivació de l'adaptador, resposta desconeguda o error SOAP **no equival a una denegació explícita del Carnet Jove**. No atorga dret al descompte tipus 2, ni permet falsejar el resultat del proveïdor.
2. **Només** quan la primera consulta del preview falla amb HTTP 503 i el missatge controlat de verificació de Carnet Jove, el navegador fa **un únic nou POST** de càlcul amb `checkCarnet=0`. El segon càlcul ha de tornar a consultar al servidor els drets independents (inclòs Alumne PrisMa); no s'accepta l'import del navegador com a acreditació.
3. Quan el segon preview retorna una oferta vàlida, es mostra el preu calculat:
   - Si s'acredita Alumne PrisMa, mostrar la tarifa tipus 1 i el text `(Alumne PrisMa; no s'ha pogut verificar el Carnet Jove)`, preservant el missatge original del descompte d'alumne.
   - Si no s'acredita cap descompte, mostrar la tarifa ordinària amb `(no s'ha pogut verificar el Carnet Jove)`.
   - En ambdós casos, desmarcar el checkbox de Carnet Jove perquè el descompte tipus 2 no quedi presentat com a concedit; l'usuari pot tornar-lo a seleccionar per intentar verificar-lo.
4. Un error de preu/SQL, una resposta de preu malformada, un segon preview fallit o una petició obsoleta **no** habiliten la compra ni cap tarifa no verificada. En aquests casos es manté la barrera de validació existent.
5. Si el proveïdor retorna `false` explícit, es conserva el flux autoritzat existent de denegació real → Alumne PrisMa → ordinària, sense etiquetar-lo erròniament de fallada tècnica. Si retorna `true`, s'aplica el descompte tipus 2 només després de validació.
6. El POST definitiu `web/public/ajax/enviarInscripcio.php` i `CourseRegistrationPriceGuard` **no es modifiquen**: preu, tipus i dret elegible es tornen a validar al servidor. No s'automatitza cap cobrament, alta, comprovant, factura o aprovació documental amb aquesta decisió.

## Canvis i dependències

- `web/public/js1619773569/mostrarInscripcions.min.js`: segon preview acotat i nota de preu; sense bucle, sense dades personals al GET.
- `web/public/pagina_inscripcions.php`: resolució dels marcadors de conflicte `<<<<<<< / ======= / >>>>>>>` de dues referències CSS/JS, un únic bundle i cache-busting coherent.
- `web/tests/uc020a_cj_unverified_ap_price_browser_no_db.cjs`: vuit escenaris aïllats del handler real: CJ no verificable → AP/ordinària; CJ verificat; denegació explícita; error SQL; segon error; resposta malformada i resposta obsoleta.
- Decisions prèvies UC-020a sobre **no confondre falla de verificació amb denegació**, verificació AP i prohibició de confiar en imports del navegador es **mantenen**; es canvia només el tractament de presentació mitjançant una nova consulta independent.
- La PR #1495 del modal d'errors descriu el comportament que cal preservar per a fallades *no recuperables* i requereix conciliació abans de qualsevol integració.

## Estat d'evidències i límits

**DOCUMENTAT:** sí. **IMPLEMENTAT:** sí, en branca. **PROVAT:** simulació V8 en aquesta revisió de 8 escenaris, 13 assercions sobre el cos real del handler JS de GitHub, sense HTTP. La prova de Node queda versionada per ser executada sobre checkout real. **VERIFICAT EN HOSTING:** no. **DESPLEGAT:** no. Pendent de prova en navegador de WEB-DEV i d'investigar el servei del Carnet Jove (flag, WSDL HTTPS, SOAP, credencials, autorització remota) mitjançant preflight sense secrets; no s'activen flags ni s'incorporen credencials llegades. Sense autorització implícita de merge, FTP, MySQL real, Redsys o SIF.
