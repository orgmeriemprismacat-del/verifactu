# WEB-DEV · UC-118 — passaport en el modal i 409 del resum

**Data:** 04/11/2026. **Estat:** reparació de codi i diagnòstic; entorn real pendent.

## Evidència de la incidència

La responsable ha aportat una captura del modal «Dades personals»:
seleccionar **Passaport** sense haver escrit encara cap número mostra
**«Número de document incorrecte»** sobre el camp i n'impedeix
visualment l'edició. A continuació, després de triar una edició i els
participants, el GET de resum mostra
**«El curs, l'edició o el preu del grup ha canviat»**.

Són dos defectes diferenciats:
1. **Validació prematura + error superposat (confirmat en codi)**:
   el `change` de `group-student-type` cridava
   `validarDocumentAlumneGrup()` amb `nif` buit; la
   classe `erroni` i `position-absolute` situaven el missatge
   sobre el camp.
2. **Diagnòstic 409 opac + retorn destructiu (confirmat en codi)**:
   `mostrar_resum_dades_descompte_grup.php` feia el mateix
   `catch(DomainException)` per discrepàncies d'edició,
   document de contacte, context UC091, preu o dades acadèmiques
   i mostrava un text que afirmava un canvi de preu encara que no
   s'hagués produït. El JS del 409 saltava automàticament al
   pas **2**, que reinicialitza `$_SESSION['descompteGrup']`
   i podia descartar tots els alumnes afegits.

**No s'ha determinat quina DomainException concreta causa el 409 del
hosting.** No modificar tarifes, reintentar matrícules, suprimir
comprovacions UC087/091 ni fabricar una oferta de grup. La nova
instrumentació permet identificar la frontera que ha fallat.

## Correccions

- `web/public/js1619773569/mostrarDescompteGrup.min.js`:
  seleccionar tipus neteja el número anterior i l'error visible, i
  inicialitza `ES` per DNI/NIE o deixa editable el país estranger.
  Els esdeveniments de canvi del número/país no mostren un «incorrecte»
  amb número encara buit; el botó **Afegir alumne** continua exigint
  validació completa del número i país, coherent amb
  `Uc087StudentDocument` al servidor.
- `web/app/DescompteGrup.php`: el missatge del document al modal passa
  a una etiqueta `small` sota l'input, amb `role=status` i
  `aria-live=polite`, sense cap `position-absolute`.
- CSS `web/public/css1619773569/descompte-grup.min.css`:
  l'estat `erroni` només del `#dni_erroni` del modal és inline,
  sense posició, altura fixa ni fletxa; la resta de validacions
  de la web mantenen el seu comportament.
- `web/public/ajax/mostrar_resum_dades_descompte_grup.php`:
  codi `X-Prisma-Group-Error` de catàleg tancat i referència curta
  `X-Prisma-Group-Trace`; al log PHP privat queda `trace/stage/code/type`,
  **sense nom, document, correu, SQL, valors comercials ni text de
  l'excepció**. El 409 ja no afirma que s'hagi modificat el preu.
  Es conserven tots els guards de resum i el flux GET→POST.
- JS de resum: davant el 409 torna al pas **4 (edició i alumnes)**,
  reconsulta l'estat de sessió i mostra el codi de diagnòstic
  sense passar pel pas 2 que descarta els membres. No executa
  cap POST d'alta ni crea DS_ORDER, factura o IDPAG.
- `web/public/pagina_descompte_grup.php`: versions de CSS i JS
  actualitzades per evitar caché.

## Verificació de preus / curs

`web/database/diagnostics/uc118_dol_summary_409_readonly_2026_11_04.sql`
conté únicament SELECT sobre `web_dev`: duplicats de
`DOL/2026/11`, estat públic/edició, base vigent,
abast comercial i nombre de trams elegibles per a
3, 4, 5, 8, 9, 10 i 11 membres. **És un diagnòstic de
dades, no una autorització per a canviar tarifes.**

## Proves i NO-GO

- Contracte pur `web/tests/uc118_group_passport_summary_409_contract.cjs`:
  passaport buit no mostra error en canviar tipus, el botó d'afegir
  continua invalidant buit, error inline, GET 409 tipat, retorn
  a pas 4 no destructiu i SQL diagnòstic sense escriptures.
- Proves de font i sintaxi JS preparades. El checkout PHP/MySQL8
  i navegador real encara no s'han executat a la sessió.
- NO declarar resolt el **motiu** del 409 sense veure el codi de
  resposta després del desplegament o un resultat de SQL verificat.

## Desplegament FTP selectiu (només WEB-DEV)

| Origen GitHub | Destinació hosting |
|---|---|
| `web/app/DescompteGrup.php` | `htdocs/app/DescompteGrup.php` |
| `web/public/ajax/mostrar_resum_dades_descompte_grup.php` | `htdocs/public/ajax/mostrar_resum_dades_descompte_grup.php` |
| `web/public/css1619773569/descompte-grup.min.css` | `htdocs/public/css1619773569/descompte-grup.min.css` |
| `web/public/js1619773569/mostrarDescompteGrup.min.js` | `htdocs/public/js1619773569/mostrarDescompteGrup.min.js` |
| `web/public/pagina_descompte_grup.php` | `htdocs/public/pagina_descompte_grup.php` |

Els fitxers anteriors del grup —esquema tipat de contacte, sessió,
UC118/091— s'han de mantenir en la versió ja desplegada de main.
No cal SQL de mutació ni actualitzar el CSS global `estructura.min.css`.

Després de FTP, iniciar una sessió nova o pestanya privada. Al modal,
escollir Passaport i comprovar que el camp número es pot editar sense
cap missatge abans de teclejar; després validar DNI/NIE, passaport,
país emissor i l'enviament controlat del participant sense tocar Redsys.

Si el resum torna a respondre HTTP **409**, anar a Chrome DevTools
→ Network → `mostrar_resum_dades_descompte_grup.php` → Headers
i comunicar només `X-Prisma-Group-Error` i
`X-Prisma-Group-Trace`. No enviar Payload/Response ni captures
que continguin DNI, passaports, emails o dades personals. Localitzar
al log PHP privat `UC118_GROUP_SUMMARY_REJECTED trace=...`.
Per a `UC118_GROUP_PRICE_CONFLICT`, executar el diagnòstic
SQL de només lectura i no modificar cap import sense contrastar-lo.

**DOCUMENTAT / IMPLEMENTAT:** versió a GitHub.  
**PROVAT:** font + simulacions JS i contractes, no prova visual real.  
**VERIFICAT EN HOSTING:** NO. **DESPLEGAT:** NO.
