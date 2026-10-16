# UC-087 · Connexió de la captura i lectura immutable

**16/10/2026. Main revisat:** ac7ca979e6e9019bf425f60054038c9f60a8b6d4. **Pare #942:** 6904acab761c5d378ad7c766a31d7da28de05f94. Continuació explícita de Meriem per acabar la implementació; cap autorització de merge, activació o desplegament.

## Canvi de mètode i propietaris

La dependència no es resol creant fitxers competidors a #942. S'ha treballat directament sobre les candidates propietàries:
- #945, primer 473fe00ffe28d553f3f4c17bdec158aded6d0e27 i després **06b8515994f54e8af0fc84c29173d2bcc098867e**. S'ha incorporat expressament el delta Unicode publicat durant la feina; no s'ha sobreescrit.
- #880, pare bbceb557cb9e16bd15a85731f5d789eb27d10fbc, builder i proxy de rectificació.
- #944/#852 ja han connectat província/consentiment segons els seus dossiers actualitzats. No s'ha reimplementat aquest transport ni es dona per provat aquí.

**SUPERADA PARCIALMENT** la manca de codi de captura/preflight i lectura de classificació que descriuen els dossiers 02/03: els nous deltes són a les mateixes PR propietàries. Encara no estan integrats a main.

## Autoritat única del contracte

FiscalRecipientIdentificationBoundary::normalizeForCheckout normalitza només dades declarades:
- NIF: elimina els separadors ja admesos per PAY i conserva la representació en majúscules.
- IDOtro: conserva cas, puntuació i número; tipus i país emissor explícits.
- País de domicili i país del document són independents; domicili FR sense tipus retorna 422.
- Controls opcionals buits no inventen una classificació per a un domicili estranger.
- IDOtro amb gate OFF retorna 409 abans de crear intenció/emissió.

#945 consumeix còpies exactes d'aquest codi pur, del catàleg i de SifException a WEB/PAY, que es desplega en un servidor separat. No hi ha require cap al filesystem d'una altra aplicació. Una prova de paritat compara els tres fitxers amb el canònic SIF. #880 incorpora els dos mateixos fitxers canònics per revalidar classificació abans de retornar el payload rectificador.

Això és un contracte tècnic de captura condicional. No aprova documents per jurisdicció, un nou requisit universal per a totes les persones ni una elegibilitat fiscal. DEC-UC087-DADES-FACTURACIO continua ACORDADA PARCIALMENT.

## Recorregut connectat a les candidates

1. Quatre formularis PAY CURS/GRUP/PACK/REGAL permeten declarar tipus/país emissor, sense JS inline ni relaxar CSP. La mateixa pantalla permet corregir errors i mostra la classificació confirmada escapada.
2. El confirmador WEB valida i conserva les metadades dins la sessió/nonce. IDOtro OFF no produeix consentiment per pagar.
3. SifRedsysCourseIntentClient envia billing_confirmation complet. CourseBillingConfirmationPolicy revalida després del HMAC; les polítiques GRUP/PACK/REGAL hi deleguen.
4. La prova entra a **RedsysCoursePaymentIntentService::createForPayCheckout real**, sense construir serveis/BD: dades ambigües i IDOtro OFF són rebutjats abans d'arribar a les dependències no inicialitzades o PDO. No és una intenció real completada.
5. confirmed_billing conserva classificació fins al snapshot d'intenció i el builder de factura. assertSameFrozen compara també id_type/id_country: cap reescriptura sota el mateix DS_ORDER.
6. A les rectificatives, ManualRectificationPayloadBuilder recupera el choice NIF/IDOtro del registre original; no reconstrueix el tipus a partir del domicili. Comprova número/data originals amb el guard preexistent, i número de document contra la factura. Identificació absent al llegat no es fabrica.
7. El proxy de rectificació conserva les metadades explícites; la substitució pot declarar una identificació corregida dins el mode existent. Una correcció per diferències no pot canviar el receptor. El mateix gate SIF impedeix IDOtro no habilitat.
8. InvoicePayloadValidator → FiscalSnapshotFactory → RegistrationSnapshot → mapper/XML conserven les barreres de #942. No canvien imports, ledger, AEAT queue, documents o notificacions.

Les fixtures de rectificació són dades sintètiques ja proporcionades com a registre immutable al builder. La recuperació real des de MySQL i el transport HTTP dels registres originals continuen sense prova d'entorn.

## Evidència executada

| Lot | Resultat local PHP 8.3.6 |
|---|---|
| #942 guard/catàleg/barreres/mapper XML | **115 casos focals PASS** + **6 regressions centrals existents PASS** |
| #945 regressions anteriors revalidades + connexió UC087 | **180 casos PHP PASS**; inclou **32 nous** de classificació, sessió, paritat i entrada real d'intenció |
| #945 quatre plantilles exactes, lectors/BD doblats | **104 comprovacions de render PASS**; sense HTTP/navegador |
| #880 builder públic + regressions monetàries/proxy/CLI | **12 casos d'identificació PASS + 111 regressions PASS** |
| Controls negatius amb guard/captura/builder pare | **FAIL esperats**, pèrdua de classificació reproduïda |
| Contracte estàtic CSP | **4/4 PASS** i node --check PASS |

Fonts selectives, no checkout complet. mbstring/DOM reals en CLI, cap shim; flags sintètics només al procés de proves i restaurats. Els logs/manifestos de cada PR són separats per no presentar doblatges o proves de contracte com a E2E.

[Log del nucli](../../05-proves-i-evidencies/UC-087/2026-10-16-connexion-core.json).
Documentació de propietaris: documentacio/04-casos-us/UC-128/07-uc087-captura-identificacio-2026-10-16.md i documentacio/04-casos-us/UC-005/2026-10-16-uc087-identificacio-original.md.

## Estat i límits

**Implementats en candidates:** normalització compartida, captura condicional, bloqueig prepagament, metadades congelades i recuperació de classificació en rectificatives. Això supera els pendents de codi específics anteriors, no demostra tota la UC desplegada o totes les variants fiscals.

**Encara pendents:** integrar coherentment les tres candidates; validació documental/fiscal i del NIF més enllà de la forma; política del tipus 07; receptors estrangers en la captura d'operador UC004; revisió dels claus/agrupacions multireceptor de #856 abans de qualsevol habilitació internacional. No es declara que el contracte internacional complet sigui executable només perquè el mapper ho representi.

**NO EXECUTAT / ajornat:** MySQL/concurrència/rollback, HTTP/TLS/HMAC/sessió reals, Redsys/callback/conciliació, PDF/QR, SMTP, enviament AEAT i hosting. No merge, rebase, desplegament, FTP, DDL, dades reals ni flags d'entorn.

**UC-087 global continua PARCIAL / NO-GO.** El tram WEB/PAY i la lectura rectificativa ja tenen implementació a les PR coordinades.
