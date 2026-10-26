# UC-020b · Reconciliació funcional amb el codi original (17/10/2026)

**Origen:** revisió directa del codi `original/` de main, no d'un disseny inferit. **Main:** `eedccad53b4b5a67bbdd7dc786590c71ec746fcd`. **PR de consolidació:** #973, DRAFT, sense desplegament ni merge.

## 1. Catàleg històric contrastat

| TIPUS_DESC / TIPUS | Ús segons origen | On es comprova el dret i el preu | Notes de migració |
| --- | --- | --- | --- |
| **0** | Sense descompte al calculador d'inscripcions; el regal té rutes de compra/bescanvi separades | Base a `preu.IMPORT`; regal per les rutes de regal | No fer servir `TIPUS_DESC=0` com a prova suficient de «regal». Una denegació pot acabar en tarifa ordinària (TIPUS_DESC 0) |
| **1** | Alumne/a PrisMa | `buscarAlumnePrisMa.php`: historial del DNI i cursos pagats, regal o alguns generats; tarifa final de `descomptes.PREU` | Validació de servidor, no mera casella. La denegació d'una altra categoria consulta elegibilitat AP |
| **2** | Carnet Jove | `buscarAlumneCarnetJove.php`: consulta al servei extern de verificació; tarifa activa WEB | No copiar ni reutilitzar secrets/HTTP llegats. Si no es pot verificar, no concedir el dret |
| **3** | Jornada relacionada amb el curs | `buscarAlumneJornada.php`: DNI i inscripció a jornada relacionada pagada o regal | Relació històrica de CURS i `%0%`, no un descompte documental de Secretaria |
| **4** | Afiliació USOC | Casella a WEB; comprovació posterior a INTRANET, `VALID_DESC=0` a l'alta | Es manté en la UC-019, amb pagador/finançament separat |
| **5** | Discapacitat | Marca de WEB i validació documental posterior a INTRANET | Causa interna restringida, import des de tarifa vigent |
| **6** | Família nombrosa | Igual: selecció WEB i comprovació documental INTRANET | Tarifa vigent per ID_PREU/curs/edició |
| **7** | Família monoparental | Igual: selecció WEB i comprovació documental INTRANET | Tarifa vigent per ID_PREU/curs/edició |
| **8** | Violència de gènere | Igual: selecció WEB i comprovació documental INTRANET | No mostrar la causa al PDF, factura, logs, enllaços de pagament ni correus genèrics |
| **11–99** | Tipus alts de `descomptes`, utilitzats també per campanyes/descomptes puntuals | Cerca per vigència, ID_PREU, CURS/hores, MES i prioritat de `calcularPreu.php` | **15** té una condició explícita diferent en el codi antic i no es pot generalitzar com qualsevol altre número. Els codis de `promocions` són un mecanisme diferent |

**Punt essencial:** el calculador no té un permís de descompte «per curs» manual: consulta registres **actius** de `descomptes` per `ID_PREU`, `CURS = codi / hores / TOTS` i `MES = edició / TOTS`. El criteri funcional comunicat és que els tipus documentals 5–8 són aplicables al conjunt de cursos sempre que hi hagi tarifa vigent d'aquell curs. La mera existència d'una categoria no és una tarifa ni una aprovació documental.

L'esquema WEB original, confirmat també al bootstrap `web/database/bootstrap/web_dev_2026-10-10.sql`, defineix **tots dos camps**: `descomptes.PERCENTATGE` (percentatge sobre el preu original, segons la definició funcional facilitada) i `descomptes.PREU` (preu final). El `calcularPreu.php` original **consumeix `PREU`**, no torna a computar sempre el percentatge. Cal conservar `PERCENTATGE` com a dada comercial de la regla i `PREU` com a tarifa final calculada/congelada quan és aquesta la política vigent; en cas de contradicció, la migració ha de detectar-la i no inventar un import. `preu.IMPORT` és la tarifa base.

## 2. Recorrregut de càlcul i validació original

- `original/web/ajax/calcularPreu.php` selecciona primer una regla activa aplicable; per a 1/2/3 fa comprovació d'historial o servei extern. Per a 4–8 l'usuari declara la categoria i es prepara la tarifa, **sense donar per validada la prova**.
- `original/web/ajax/enviarInscripcio.php` assigna `VALID_DESC=0` quan `TIPUS_DESC` és 4, 5, 6, 7 o 8; la resta comença habitualment en 1. El codi original contenia email, URL de pagament i textos personals abans de persistir; **no** és segur reobrir-lo com a camí de descompte sensible.
- `original/intranet/js/alumnes-validar-descomptes.js` crea decisions de Secretaria (SÍ/NO). L'antic handler delegava a `Intranet::sendMsgValidatCurosDescomptes`.
- L'implementació original d'aquest mètode s'ha recuperat del blob de `original/intranet/Intranet.php` (≈1,5 MB; `fetch_file` retorna contingut buit per límit, però `git/blobs` permet inspeccionar el mètode). **Aprovació:** rellegeix tarifa aplicable al TIPUS 4–8 i actualitza `VALID_DESC=1`. **Denegació:** comprova AP amb la consulta històrica; si és elegible, aplica `TIPUS_DESC=1` i la seva tarifa, altrament `TIPUS_DESC=0` i base; conserva `VALID_DESC=2` com a denegació del dret original. Envia correus i crea enllaços de pagament dins la mateixa rutina: **aquesta barreja de responsabilitats es corregeix en el nou SIF**, amb revalidació/reconfirmació i outbox posterior a commit.
- Un `VALID_DESC=2` amb oferta AP alternativa no pot interpretar-se com una aprovació de l'oferta original ni habilitar targeta automàticament sense un segon estat de confirmació.

## 3. Diferenciar `descomptes.TIPUS` de `promocions`

Els tipus 11–99 de la taula `descomptes` tenen tractament propi (prioritat al calculador; **TIPUS=15 especial**). A part, `original/web/ajax/obtenirDadesPromo.php` recupera els **codis** `promocions`: vigència, ús, DNI, CURS, MES, `PERCENTATGE`, `TIPUS_CALC`, `PREU`, `PREU_FIX` i `ACUM`. `promocions.ACUM=1` expressa que la promoció es pot acumular amb altres descomptes, mentre `ACUM=0` és sobre la tarifa base; el mateix esquema històric diu que l'acumulació encara no estava programada. El JS llegat llegeix `ACUM`, però en alguns càlculs continua començant de la tarifa base; això no acredita una implementació completa de la regla. La semàntica comunicada queda identificada; l'execució i la prova compartides són responsabilitat del front de promocions.

**Regla de conciliació:** la compatibilitat real i l'ordre de les promocions es treballen al front UC-020c, que ja tracta `promocions.acum`; no inventar que totes les promocions són acumulables ni prohibir-les comercialment per sempre. L'actual negativa de la via provisional d'UC-020b a aplicar promocions és una **barrera tècnica temporal**, no una nova norma de negoci. No s'ha activat aquesta via ni modificat el front UC-020c.

## 4. Correcció executable a #973

Tres serveis del pont **WEB→SIF→Secretaria** tractaven la llista `product_codes` per categoria com una restricció exacta de cursos; en contradicció amb la regla general. Es permet ara l'abast explícit `TOTS` dins les polítiques server-side de cada tipus 5–8:

1. `web/inc/UC020bPendingEnrollmentWriter.php` admet `['5'=>['TOTS']]` (i de manera equivalent 6–8) **però continua exigint** matrícula acadèmica vàlida, cotització real de `preu/descomptes`, unicitat, import exacte, `VALID_DESC=0` i absència de cobrament.
2. `sif/src/Service/SensitiveDiscountPendingCommercialStager.php` admet `type_products[type]=['TOTS']` només per a una matrícula WEB real, amb rebut íntegre, permisos de servei i estat comercial pendent.
3. `sif/src/Service/SensitiveDiscountCaseIntakeAuthority.php` admet `rules[type].product_codes=['TOTS']` però **continua exigint** concessió revocable per operació+persona, actor i rol, estat pendent i regla configurada.

Totes tres continuen sense categories actives per defecte; `TOTS` s'ha d'indicar expressament a la configuració DEV fins que les polítiques es consolidin. No s'han alterat `main`, el codi `original/`, l'esquema de dades ni els fronts d'altres PR. S'han afegit 4 comprovacions de regressió: `TOTS` accepta un curs amb tarifa; continua fallant quan manca tarifa; staging SIF general i registre documental en un segon curs.

## 5. Referències amb SHA verificats

- `original/web/ajax/calcularPreu.php` — `8f532306a16cbaa97684c0286ba89afbfb0f9ab3`.
- `original/web/ajax/enviarInscripcio.php` — `2c730d9193ff36b698d341e329a8f77273e3f089`.
- `original/web/inc/buscarAlumnePrisMa.php` — `5f2639ba7f60ce243bd48b128cb3875410ee628f`.
- `original/web/inc/buscarAlumneJornada.php` — `2ee29171f4732864d910081f929bdaffd2bb2efc`.
- `original/web/inc/buscarAlumneCarnetJove.php` — `e83205b7a79e0162dcc2b8f37cfd50e23ee622eb`.
- `original/intranet/js/alumnes-validar-descomptes.js` — `4788bb36937e30ac68ec8ac1311d515fc02db9a2`.
- `original/intranet/Intranet.php` — `80ad7ade3df319607e3ce2bcf5a12d9326b4db13`, mètode original verificat per blob.
- `original/web/ajax/obtenirDadesPromo.php` — `be54e211f7f05af64d3de3232140925b7af00d61`.
- `original/web/js1619773569/mostrarInscripcions.min.js` — `73368bf3e290dc273754bffdccb78462ff913f42`.

**Proves de les quatre noves comprovacions:** versionades però **no executades** en aquest tall. No s'atribueix cap PASS d'entorn ni de la suite completa.

**Estat:** diferència funcional de l'abast dels cursos corregida en branca. La UC-020b continua condicionada per la integració efectiva UC-116, la barrera universal de cobrament, les polítiques fiscals i les proves DEV/PRE; el flux pagable no s'ha activat.


### Contrast addicional de l'esquema WEB original

`descomptes.TIPUS` conté el comentari de BD «1–10 reservats; 11–99 promocions». Les seves columnes `CURS`, `MES`, `DATAI/DATAF`, `PERCENTATGE`, `PREU` i `ID_PREU` permeten una regla per tots els cursos o restringida per abast de tarifa; l'àmbit global de la **categoria** no implica que cada curs hagi de tenir una tarifa inventada. `promocions` és una altra taula amb `CODI_DESCOMPTE`, `DNI`, `USED`, `ACUM`, `TIPUS_CALC`, `PREU`, `PREU_FIX` i `PERCENTATGE`. L'ordre de càlcul de `TIPUS=15` és especial al PHP llegat: cal reconciliar-lo amb UC-020c abans d'atribuir-li les mateixes condicions que als altres 11–99.

**Font DDL:** `web/database/bootstrap/web_dev_2026-10-10.sql` SHA Git `3bd79d719f7fea584112a419430c0820b1aed395`. Aquesta estructura és una fotografia de l'esquema original, no prova l'estat físic de cap BD a DEV/PRE/PROD.
