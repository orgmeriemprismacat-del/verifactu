# DEC-UC014-FISCAL-UX-CORRECCIONS-2026-11-09-02 — Ajustos del checkout CURS i runtime Redsys

**Data d'aprovació de la IU:** 09/11/2026. **Estat:** ACORDADA, per les onze observacions concretes comunicades per la responsable amb captures de PAY-DEV.  
**Criteri fiscal alumne/escola:** no es modifica, continua PENDENT VALIDACIÓ FISCAL.  
**Abast:** UC-014 CURS i les pantalles de confirmació fiscal, sense modificar REGAL, PACK/GRUP, el document SIF, les credencials, la factura, els callbacks ni les assignacions.

## Decisions de la responsable

1. La plantilla de pagament CURS ha de dir **«Curs:»**, no «Curs regal:». La plantilla `regal.php` manté «Curs regal».
2. El selector de document de l'alumne i el seu input han d'estar ben separats i no encavalcar-se; el nom de l'alumne ha de validar-se mentre s'escriu (mínim dos caràcters, ja exigit pel backend), no només en perdre el focus.
3. El document acadèmic declarat ha de tenir una presentació breu i discreta, sense convertir la comprovació sintàctica en prova d'identitat.
4. Eliminar de la pantalla fiscal la frase «Aquesta confirmació no efectua cap cobrament», sense alterar les regles econòmiques del backend.
5. Eliminar el paràgraf sobre si l'escola pagadora és o no destinatària fiscal; la decisió legal continua pendent de validació, però no cal exhibir-la com a advertència al comprador.
6. El botó de modificació de dades fiscals ha de fer servir la classe i el comportament visual `.boto-blau` de PrisMa.
7. Les dades inicials apareixen com a **resum de consulta** i els inputs de l'editor es renderitzen amb `hidden` fins a demanar modificar-los; amb JavaScript deshabilitat hi ha fallback natiu editable. Camps i etiquetes segueixen la línia flotant de PrisMa.
8. El botó inicial, centrat, diu **«Continuar amb el pagament»** i porta una fletxa. Continua al resum definitiu, **no** crea cap intenció ni cobra.
9. Eliminar el paràgraf tècnic del resum final sobre emissió, callbacks, dates d'operació i factures existents. Les regles d'emissió, data i rectificatives continuen sent obligatòries al SIF sense dependre d'un text de pantalla.
10. La modificació i la confirmació final porten icones SVG incorporades al document (no depenen de fonts externes), i segueixen els botons PrisMa.
11. Un `503` «El TPV de pagament no està configurat» no s'ha d'evitar saltant el guard. Revisant el codi s'ha detectat que `sif/config/load-runtime-secrets.php` **ignora `REDSYS_*` del fitxer INI privat** perquè només importa `SIF_*`. S'autoritza, com a correcció tècnica restringida, carregar només `REDSYS_GATEWAY_URL`, `REDSYS_TERMINAL`, `REDSYS_MERCHANT_CODE` i `REDSYS_MERCHANT_KEY` de la mateixa ubicació privada quan l'entorn del procés no en tingui un valor no buit. No es creen credencials ni s'utilitzen claus V1 històriques com a substitut.

## Preservació i alternatives

- Distingir la identificació acadèmica de l'alumne, el destinatari fiscal i l'origen del pagament. No canviar `declared_payer` encara que el seu ús tingui pendent #1629.
- **No** alterar `CourseCheckoutPostGuard`, el token HMAC, `CourseBillingConfirmation::review/confirmReviewed`, el nonce, l'ordre d'intencions, el cobrament, el registre de factura, la cua AEAT ni les assignacions de fraccions.
- **No** normalitzar artificialment les dades de l'adreça fiscal, la província o el NIF. La pantalla pot avisar abans, però el servidor segueix revalidant les dades.
- Les quatre variables Redsys actives poden estar al procés PHP o al privat `runtime-secrets.ini`; si no hi són, el procés continua retornant **503**. Sense activació de PROD/TEST ni reproducció de secrets a Git.
- El carregador INI **no** accepta cap altre nom d'entorn no `SIF_*` fora de la llista exacta, i conserva la prioritat dels valors no buits del procés. Les dades de les claus no apareixen en errors ni logs.
- Els estats DOCUMENTAT, IMPLEMENTAT, PROVAT, VERIFICAT al hosting i DESPLEGAT són independents.

## Proves i desplegament

- Proves orientatives: `sif/tests/run-redsys-private-runtime-loader-pure.php`; tests UC-014 de contracte i UX.
- Cal validar amb PHP natiu, Node natiu, HTTP PAY-DEV, DOM/teclat/mòbil, retenció de valors en 422, fraccionament, SIF intent i Redsys de proves. No marcar GO de pagament sense aquestes proves.
- Els fitxers canònics WEB i els miralls de `sif/private/checkout-release/` s'han de comparar abans de l'FTP, no sobreescriure indiscriminadament l'entorn.
- En el servidor PAY-DEV, `sif/config/load-runtime-secrets.php` correspon a `htdocs/config/load-runtime-secrets.php`; s'ha de desplegar juntament amb el consumidor de pagament i comprovar les variables privades en el runtime efectiu.

**Relacions:** DEC-UC014-REVIEW-2026-11-09-01, DEC-UC014-FISCAL-UI-QUALITY-2026-11-09-01, DEC-UC014-ACADEMIC-IDENTITY-CHECKOUT-2026-11-09-01, #1629, UC-014.
