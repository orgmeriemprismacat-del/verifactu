# UC-076 — entrada comuna amb factura autoritzada

## Abast i fonts

Continuació expressa de l'encàrrec després del lliurament de #1332. La variant
continua sent **registre incorrecte / factura immutable correcta**. Es completa
l'entrada des de la pantalla comuna existent; proposta, confirmació i execució
fan servir els serveis canònics ja implementats. No es classifiquen per pantalla
altres causes ni s'aproven causes/rols de producció.

- Font UC-076 revisada: #1316 `95cbe982273449fad9feeb3d1899cfe43be3547d` abans del delta d'entrada.
- Front comú revisat: #1333 `c98f7388d4f7d4d823066f674ad9b86e7502d0c6`; s'estén **la mateixa PR**, sense un fitxer competidor.
- Política/proposta de destinatari: #1296 `b5043da18d8606cb1fcf8df1dedcc3c78a2fcdff`, encara en branca al tall.
- Main reconsultat: `cf062bcf0260d551f0c0f2d6dfd4471adfbc718c`, incorpora UC-008 #1336 sobre el main AEAT `33f16191f`. El seu codi i la seva governança s'han de preservar en la candidata.
- Candidata de partida #1332: `3f625546769caf5e87f1ee2fbb9f56db82f64f42`.

Els SHA del nou codi provat i la composició final consten a l'evidència de la
candidata; les proves anteriors no s'hi traslladen per inferència.

## Recorregut real

| Pas | Ruta/servei i control |
| --- | --- |
| Consulta comuna | GET `/factura-tractament.php`, canal de lectura existent. Amb `SIF_UC076_INTRANET_ENABLED=1` i dependències presents, genera CSRF `uc076_entry`; no aprova cap acció fiscal. OFF conserva la consulta i UC-005 independents. |
| Selecció | `uc076-invoice-selection.js` envia POST JSON a `/ajax/alumnes/uc076-invoice-selection.php`, només UUID de la factura mostrada. Origen/XHR, sessió, lectura/edició i rol d'aprovació UC-076 revalidats. `SifInternalApiClient::viewInvoice` rep actor/rols del servidor i comprova novament l'accés a la factura. |
| Context de navegació | `Uc076InvoiceSelection` desa token opac de 128 bits, actor, UUID, número visible i data. Caduca en 30 minuts; màxim vuit contextos per sessió. No desa fets fiscals, aprovació o payload AEAT. |
| Navegació | Formulari POST a `/uc076-registre-subsanacio.php`, només `selection_id` i `entry_csrf`; cap UUID/fets a la URL. La pàgina exigeix el CSRF de propòsit, el context de la mateixa sessió/actor i permisos actuals. |
| Preparació | Mostra número verificat i UUID readonly. L'adaptador UC-076 admet `selection_id` a `prepare`; el servidor resol el context i rebutja qualsevol UUID diferent abans de contactar el productor fiscal. El token de navegació no s'envia com a evidència fiscal al SIF. |
| Proposta → aprovació → execució | Workflow UC-076 existent → `preview_record` → `approve_record` amb fingerprint i evidència humana → `execute_record` només per factura/decisió → registre/control/cadena/cua/audit. Mateixes verificacions d'estat/font/roles/causa i idempotència. |
| Recuperació | `status`/`get_record`/replay exactes ja existents. Canviar d'entrada no substitueix operacions `APPROVAL_UNKNOWN`, `EXECUTION_UNKNOWN` o aprovades pendents. |

La modalitat declarada al formulari és una petició que valida el backend contra
l'estat real; no és una decisió inferida del signe o estat de la consulta. Si
la factura o el snapshot són incorrectes, continua el conflicte/revisió UC-074.
No s'han restaurat writers retirats o recorreguts fiscals antics.

```mermaid
sequenceDiagram
    actor U as Usuari autoritzat
    participant C as Pantalla comuna
    participant N as Selecció i sessió Intranet
    participant Q as Consulta SIF
    participant W as Consumidor UC076
    participant F as UC074 i executor fiscal
    U->>C: Revisar registre de la factura consultada
    C->>N: POST UUID i CSRF de propòsit
    N->>Q: viewInvoice amb actor i rols del servidor
    Q-->>N: Factura autoritzada
    N-->>C: Token opac de context
    C->>W: POST token i CSRF, URL sense dades
    W->>N: Resoldre context de la mateixa sessió i actor
    W-->>U: Factura verificada i formulari de justificació
    U->>W: Preparar proposta
    W->>F: preview_record amb fets de negoci
    F-->>W: Proposta i fingerprint
    U->>W: Confirmar aprovació i després execució
    W->>F: Mateixa aprovació, únic writer i recuperació
```

Mermaid revisat textualment; cap renderització gràfica s'atribueix a aquest lot.

## Errors i preservació de feina

- Lectura denegada, identitat de resposta inconsistent, token forjat/caducat o
  sessió/actor diferents impedeixen el traspàs. Cap error de selecció executa
  el contracte fiscal. El camí de selecció manté el lock de sessió durant una
  sola lectura SIF; l'aprovació/execució conserven el transport existent que
  desa UNKNOWN i allibera el lock abans d'HTTP.
- Doble clic només produeix una petició client. Diversos contextos de navegació
  poden coexistir; encara no són decisions o registres fiscals.
- En canviar/netejar la consulta, el controlador destrueix i avorta la petició
  de selecció; una resposta antiga no pot navegar a la factura anterior.
- Els fets locals es confirmen abans de descartar. Després d'un traspàs correcte
  es neteja l'avís d'unload perquè no hi hagi dues confirmacions de pèrdua.
- UC-005 ocupada/incerta bloqueja la sortida de circuit. Un error de context
  UC-005 de només lectura no bloqueja l'entrada UC-076 independent. No s'habilita
  aquella via ni es declara completa sense el productor general #1296.
- Una operació UC-076 anterior d'una altra factura es mostra com a pendent i
  no es reemplaça silenciosament; el servidor bloqueja la preparació nova mentre
  hi ha incertesa/aprovació pendent. Un token caducat no elimina fets ni proves.

## Fitxers i procedència

| Fitxer/família | Classificació i dependències |
| --- | --- |
| `Uc076InvoiceSelection.php`, adaptador `ajax/alumnes/uc076-invoice-selection.php`, JS homònim | Implementació nova adaptada al canal canònic, sense homòleg a original/codi-drive. Reutilitzen consulta SIF, identitat, permisos, origen i CSRF existents. |
| Pàgina/JS/workflow/adaptador UC-076 | Adaptats per POST de context i preparació vinculada a la factura; writer i contracte fiscal intactes. |
| `factura-tractament.php`, `invoice-treatment-review.js`, `invoice-treatment-workflow.js` | Delta al mateix front #1333: asset sota flag, CSRF, hook i lifecycle de selecció, guard de sortida. Es conserven proposta/recuperació UC-005 del seu propietari. |
| CSP comuna | `form-action 'self'` permet la navegació POST local. Scripts/connect/default i frame protections es preserven; el servidor valida tokens/permisos. |
| Proves noves | Selecció/SQL, DOM/fetch, HTTP PHP amb sessió real i doble d'autenticació/SIF, i Chromium amb HTTP sintètic. Cap fixture de producció o migració d'aplicació. |

Original/codi-drive immutables. No hi ha canvi de causes/rols efectius, secrets,
flags, worker, incidències o DDL en el delta d'entrada. Les dependències noves
es consoliden a #1332 juntament amb el main revisat; els fronts font i el seu
històric es preserven. No es tracta d'una aplicació autònoma desplegable.

## Estat i límits

La selecció s'ha provat fins al productor/executor real amb SQLite en memòria.
També s'han executat POST de navegació, sessió/CSRF/origen/rols sobre PHP real
loopback amb autenticació/SIF doblats i la navegació real Chromium amb rutes
sintètiques. Els comptadors, ordres i SHA definitius són a l'evidència de la
candidata; no són login, RBAC o HTTP HMAC de l'entorn real.

**SUPERADA PARCIALMENT** la manca de derivació comuna UC-076 d'aquesta variant
quan tots dos deltes són compostos. No tanca totes les sortides UC-074 ni la
política de destinatari d'UC-005. El bootstrap compartit PRE/PROD, causes/rols
efectius, política/versionat i validació fiscal continuen pendents als seus fronts.
Hosting, MySQL/concurrència, HMAC entre servidors, AEAT TEST, PDF/SMTP i gate
global #1309 continuen NO EXECUTATS / AJORNATS segons l'encàrrec. Cap merge,
desplegament, FTP, BD, activació o enviament.
