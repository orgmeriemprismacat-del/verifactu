# UC-118 · Frontera funcional WEB / Intranet i propostes de recàlcul (24/10/2026)

**Estat:** DECISIÓ PARCIALMENT ACORDADA, ESPECIFICACIÓ REVALIDADA / IMPLEMENTACIÓ UC-118 PARCIAL / NO-GO D'ENTORN.  
**Tall de main:** `0393b9b277791c08b3c16e25749151492b6e775a`.  
**Decisió:** [DEC-UC118-UC130-PREVISUALITZACIO-GRUP-2026-10-24-01](../../../00-control/01-governanca/DEC-UC118-UC130-PREVISUALITZACIO-GRUP-2026-10-24-01.md), en **branca** i no en main.  
**Origen històric:** `documentacio-pendent-validacio/06-fitxes-funcionals/uc-118.md`, UML i auditoria del 25/09/2026. La documentació històrica no és un certificat de comportament actual.  
**Codi:** el circuit WEB existent és `web/pagina_descompte_grup.php` → `web/js1619773569/mostrarDescompteGrup.min.js` → `web/ajax/afegirAlumne_desompteGrup.php` / `web/ajax/mostrar_resum_dades_descompte_grup.php` / `web/ajax/enviaDades_DescompteGrup.php` → `web/DescompteGrup.php`; UC-015/016/112/088 per PAY/SIF. Consultar els SHA auditats en [PR #1287](https://github.com/orgmeriemprismacat-del/verifactu/pull/1287), que continua separada d'aquest canvi documental.

## Quina és la UC-118, i quina no

**UC-118 WEB:** preparar una inscripció comercial de grup **d'un únic curs/edició**: seleccionar curs, registrar contacte/responsable, captar membres, mostrar import i tram de descompte aplicable de UC-091, confirmar dades, persistir inscripcions i preparar l'enllaç de pagament pel mateix entorn WEB→PAY. El nombre del grup es llegeix de membres reals del servidor i no del GET. Descompte comercial, factura i pagament són nocions diferents.

**UC-130 PROPOSADA — Intranet:** consultar/gestionar grups administratius, incloent-hi una empresa amb participants inscrits a cursos diferents i preus especials; quan es modifica la composició, **mostrar proposta automàtica de nou preu sense aplicar-la** fins a confirmació. No ampliar la pàgina pública WEB per resoldre la gestió negociada de l'empresa. [Fitxa de la UC-130](../UC-130/01-proposta-gestio-administrativa-grups-2026-10-24.md).

**UC-091:** motor/contracte dels trams per curs/edició i import per línia. Una taula de descomptes d'un curs no determina automàticament el preu d'una operació amb cursos diferents.

**UC-112/016/021/088:** snapshot d'operació/pagament, receptor fiscal únic per pagament, règim de cobertura, registre de cobrament i facturació. La UC-118 no emet factures ni reconcilia CHARGE pel seu compte.

## «Tancar el grup»: dues nocions diferents

1. **Grup administratiu:** conjunt de participants que pot continuar evolucionant, sota control d'una versió o proposta pendent. Que pugui continuar obert és una **proposta de política**, pendent de confirmació expressa.
2. **Operació confirmada:** foto immutable d'una oferta acceptada, una intenció `DS_ORDER` o una factura/cobrament ja emès. No es canvien els membres o imports d'una intenció signada. Modificar un grup després d'iniciar PAY obliga a cancel·lació/renovació tipificada quan sigui possible, o revisió del moviment real ja fet. Aquesta frontera de seguretat manté les decisions existents i no decideix automàticament la política d'autorització.

La pregunta antiga UC118-DEC-001 queda **RESOLTA PARCIALMENT**: s'ha aprovat la regla de **previsualització sense aplicació automàtica**; continuen pendents el moment comercial exacte d'acceptació, el pas d'operació a TPV, recàlcul de casos facturats i permisos.

## Flux de WEB que cal preservar

1. Pàgina de descompte → curs/edició i trams informatius; no hi ha reserva de places pel simple fet de mostrar un preu.
2. Contacte + inscripcions del mateix curs; `dadesGrup[]` en sessió WEB. Mutadors amb POST + CSRF; GET només lectura.
3. Previsualització de tram, import i membres. **Confirmació de la compra WEB**, no encara acceptació d'un canvi administratiu d'empresa.
4. Alta transaccional WEB amb `respGrups`, `inscripcions`, `group_enrollment_attempts` i reserva persistent `IDPAG` segons circuit existent. No reutilitzar `MAX+1`; reintents no dupliquen alta o correus.
5. Pantalla de pagament i facturació del circuit PAY, amb les dades fiscals confirmades **per pagament**, segons UC-088; snapshots i workers SIF de front propi. Grups WEB d'un sol curs no esdevenen automàticament grups mixtos d'Intranet.

## Límits econòmics obligatoris en els dos canals

- Preu base/preu pactat, descompte, import net comercial, `A_PAGAR`/saldo pendent i imports ja facturats/cobrats són camps amb semàntiques diferents.
- No copiar `A_PAGAR` com a import brut immutable de factura; no executar `UPDATE A_PAGAR` sense validació d'obligació i cobertura SIF.
- El mateix `IDPAG` pot agrupar N inscripcions, però un pagament té **un receptor fiscal únic**. Receptors diferents ⇒ pagaments separats. No aplicar el model històric 1 CHARGE/N receptors, **SUPERAT PARCIALMENT** per DEC-UC088.
- L'alta d'un participant després d'un `DS_ORDER` no retoca silenciosament el snapshot de l'ordre antiga. Amb factura/cobrament, procediment específic de canvi, suplement, rectificativa o devolució quan pertoqui.

## Proves/acceptació pendents de UC-118

| ID | Cas | Esperat |
|---|---|---|
| U118-01 | Grup WEB d'un únic curs, mínim de 3 persones | Alta segura; no acceptar menys de 3 al servidor; cap pagament implícit |
| U118-02 | Modificar `numAlumnes` del GET/resum | Import calculat des de membres server-side; cap import diferent per manipulació |
| U118-03 | Participant duplicat per persona/curs/edició | Validació UC-107 i no duplicació d'inscripcions |
| U118-04 | Dos reintents de la mateixa alta WEB | Una alta/IDPAG del mateix intent, sense SMTP duplicat |
| U118-05 | WEB grup amb dues edicions/cursos diferents | No habilitat pel formulari; no promocionar un flux mixt fals |
| U118-06 | Canvi de preu abans de crear `DS_ORDER` | Revalidar oferta i demanar acceptació adequada; no automutació de preu negociat d'Intranet |
| U118-07 | Modificació després de `DS_ORDER` | Snapshot signat intacte; renovació o revisió tipificada |
| U118-08 | Inscripció ja cobrada o facturada | Sense mutació silenciosa de factura, cobrament o saldo SIF |

**Evidència pendent:** PHP natiu contra classe real, MySQL 8, concurrència, HTTP sessió/CSRF, alta/SMTP, casos uc091, validació WEB-DEV→PAY-DEV i workers. No s'ha fet cap prova d'entorn en aquesta branca **documental**.

## Dependències / propietaris sense duplicats

- [PR #1287](https://github.com/orgmeriemprismacat-del/verifactu/pull/1287): llindar de tres i resum WEB, **DRAFT**, no a main en aquest tall.
- [PR #1099](https://github.com/orgmeriemprismacat-del/verifactu/pull/1099), [PR #976](https://github.com/orgmeriemprismacat-del/verifactu/pull/976): PAY/SIF/UC-016/088, **DRAFT**; aquesta branca no n'edita cap servei.
- `DEC-UC006-GRUP-ESCOLA-2026-10-12-PENDENT.md`: canvi del deute de particulars a escola; no confondre amb agrupar administrativament persones.
- La UC-130 requereix disseny de dades/pantalla/rols independent; res d'això està implementat per crear aquesta fitxa.

**Estat del lliurament:** decisió i especificació en branca. **Cap merge, FTP, desplegament, DDL, flags, cobrament, factura ni notificació.**
