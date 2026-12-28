# FAC-044 — consulta documental contextual DEV

## Paquet FTP

Baixar els fitxers de main després de la integració i copiar al mateix path relatiu d'INTRANET DEV:

- `intranet/app/pages/gestio-devolucions.php`
- `intranet/app/PendingRefundCaseInvoice.php` (nou)
- `intranet/app/IntranetEnrollmentEconomicHistory.php`
- `intranet/app/Uc007InvoiceEntryPageTag.php`
- `intranet/public/js/gestio-devolucions.js`

No cal cap migració, cron, canvi de secrets ni flag o pin nou/activat per aquest pedaç. PAY i WEB no canvien. El canal contextual només funciona si la configuració UC042 existent i PAY `student_consultation_documents` estan operatius; no substitueix ni activa UC001/UC007/UC080.

## Comprovar sense canviar diners

1. Recarregar completament `/gestio/devolucions/` i obrir un expedient vinculat a una sola matrícula amb factura. Comprovar Factures relacionades → Veure factura; número, tipus, data, total i línies directes respecte a SIF. Si no disponible, capturar el diagnòstic acotat de canal o estat HTTP (403/409/503). El visor general es manté condicionat al seu propi tall.
2. PDF únicament si el preflight UC080 independent està READY i el PDF autoritzat i únic existeix. No s'ha de regenerar ni forçar la descàrrega.
3. En els quatre QA només lectura, no s'han d'habilitar TPV/transferència, justificants, decisions ni canvis d'estat. El registre original real no converteix la mostra en un cas operatiu.
4. Si correspon una baixa pagada real, tramitar-la des de Consulta alumne; si és anul·lació de curs, des d'Estat de cursos. Per excés, duplicat o reducció de preu real, usar Obrir expedient d'un cobrament → Comprovar cobrament → Obrir expedient. Revalidar reserva, import i motiu, factura rectificativa quan correspongui, i consultar l'expedient resultant. No tornar a confirmar davant resposta ambigua. El cron d'incorporacions antigues no és requisit de l'alta nativa.
5. Els 15 cobraments existents són candidats, no expedients operatius demostrats. No inserir baixes, titularitat, reserves, rectificatives ni retorns ficticis per preparar la demo; cal seleccionar matrícules DEV amb un motiu operatiu real i confirmar les accions amb la sessió autoritzada. No registrar moviments bancaris si no s'han executat.

## Estat

Proves de codi locals: lint PHP/JS i 16 assercions pures de la frontera documental. No s'ha alterat BD DEV ni verificat la nova ruta HTTP en hosting. Els gates i les decisions econòmiques vigents continuen intactes.
