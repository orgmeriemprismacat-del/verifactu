# #2007 · Consulta alumne · canvi de curs transitori — NO GO

## Abast d'aquest increment

Base: PR #1956 (commit efbf7eab4f03fcc0a5690fc8c7e9725d142995b5). El lector privat IntranetTransitionalCourseChangeReader recupera la matrícula per ID i DNI, la projecció WEB d'import i pagament, descompte, estat, tipus, presència/compartició IDPAG i relació de regal. Permet contrastar una edició de destí única al catàleg CURS; rebutja la mateixa edició i no selecciona grup, preu ni disponibilitat. No és una autorització de canvi. No hi ha ruta pública ni cap canvi de flags, base de dades o fitxers compartits de #1956.

## Inventari de reutilització

| Original / existent | Adaptació pendent |
| --- | --- |
| codi-drive/intranet-actual/js/alumnes-mostrar-alumne.js, mostrarModalCanviCurs, buscarAnys/Mesos/Cursos, buscarPreuAPagar, calcularDespesGestio | Recuperar botó i modal originals amb selectors any/mes/curs, número de canvi, motiu, observacions, opció de correu i confirmació explícita. Substituir GET i HTML concatenat; no activar els listeners antics. |
| ajax/alumnes/mostrarModalCanviCurs.php i buscar* / calcularDespesesGestio_modalCanviCurs.php | Inventariar mètodes Intranet i regles de tarifa, disponibilitat, despeses i grup; reutilitzar els verificats, no replicar el motor de preu. El lector només aporta les dades contrastades. |
| ajax/alumnes/realitzarCanviCurs_CanviCurs.php | No reobrir l'executor antic: acceptava dades d'imports i descompte de la UI; inventariar projecció acadèmica, Moodle, revocació PAY, notificacions i coherència PAGAMENT/A_PAGAR/IDPAG. |
| SifInternalApiClient::previewCourseChange, CourseChangePreviewService, CourseChangeCommandService, #194, #52, #596 | Reutilitzar l'evidència canònica de factures, assignacions i fons. No duplicar el classificador ni l'orquestrador complet. Revisar la regla actual de comparació del servei respecte a #1988, que exigeix més que un codi o nom. |
| #1956 IntranetStudentConsultationAccess | READ+WRITE, POST amb CSRF i mateix origen abans de cridar el lector; mantenir els bloqueigs existents fins acceptació. No crear un altre sistema d'ACL. |

## Matriu de revisió (no és una política d'execució)

Combinar tots els eixos, no deduir una autorització a partir d'una sola cel·la.

| Dimensió | Casos que cal distingir | Evidència o decisió requerida |
| --- | --- | --- |
| Servei | Mateixa edició / mateix codi altra edició / curs diferent | Mateixa edició rebutjada pel flux original; altra edició no implica equivalència fiscal. Confirmar servei, dates, receptor i tractament. |
| Import | Inferior / igual / superior | Tarifa i despeses validades al servidor, sense acceptar imports del navegador. |
| Cobrament | Zero / parcial / total / excés / desconegut | SIF i històric conciliat; PAGAMENT WEB només projecció. |
| Facturació | Sense factura confirmat / prèvia / rectificada / múltiples / incerta | Aplicar criteris #1988 amb procediment manual controlat quan pertoqui; mai modificar factura original. |
| Titularitat | Alumne / tercer / desconeguda | Receptor fiscal i titular econòmic verificats independentment. |
| Compra | Individual / PACK / GRUP / REGAL / USOC / IDPAG ambigu | No traspassar fons compartits ni drets sense relacions verificades. Coordinar #2030/#2031 i fase 2. |
| Destí | Disponible / absent / ambigu / altra edició / jornada | El lector comprova només una fila CURS; no certifica disponibilitat, capacitat ni grup. JORNADA queda pendent de contrast amb l'original. |

Per a tots els casos: NOT_AUTHORIZED fins a validar política transitòria, procediment fiscal manual, revocació d'accessos PAY, conciliació, concurrència, idempotència i traça. La regla de #1988 preserva factures només quan continuen sent correctes; no s'interpreta l'absència d'enviament AEAT com a absència d'obligació fiscal.

## Procediment manual proposat, pendent d'acord

Aturar el canvi abans de qualsevol escriptura si manca evidència. Revisar origen, destí, titular, factures originals/rectificatives, pagaments i assignacions. Gestió valida la regularització fiscal que pertoqui amb numeració i relacions SIF/legacy acordades; Secretaria valida canvi acadèmic, condicions i notificació. No executar moviments directes a WEB, emetre segona factura, crear CHARGE fictici ni reutilitzar un enllaç de pagament obsolet. Registrar referència del cas i conciliar el resultat abans de reprendre. Això no autoritza operacions ni estableix una nova política.

## Següent increment i validació final

- Verificar implementació real dels mètodes originals d'Intranet (la lectura del fitxer gran no ha retornat contingut); validar catàleg, número de canvi i preu.
- Integrar el lector a l'adaptador POST compartit i recuperar botó/modal quan es coordinin els canvis concurrents sobre #1956.
- Connectar l'evidència SIF de lectura sense duplicar #2003/#1988/#1986/#1990; acordar les operacions mínimes segures i el procediment manual.
- Preparar l'executor acotat i les garanties d'idempotència, concurrència, recuperació i notificacions; els casos insegurs continuen bloquejats.
- Proves al final (no executades en aquest increment): PHP, contracte POST/ACL/CSRF, MySQL real, paritat visual i funcional, totes les combinacions de la matriu, reintents, PAY, Moodle, històric, conciliació i DEV/PRE. Sense desplegament ni GO.
