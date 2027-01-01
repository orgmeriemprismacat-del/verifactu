// Shared presentation of authenticated read-only return results. Never navigates automatically.
(function(root){
    'use strict';
    function link(panel){return panel&&panel.querySelector('#pay-return-continue');}
    function reset(panel){var a=link(panel);if(a){a.hidden=true;a.removeAttribute('href');}}
    function apply(panel,payment){
        if(!panel||!payment)return;
        reset(panel);
        var mode=panel.getAttribute('data-return-mode')||'shared';
        var state=payment.return_state;
        var title=panel.querySelector('h1'),message=panel.querySelector('.prisma-course-return-message')||panel.querySelector('p');
        var advice=panel.querySelector('.prisma-course-return-advice');
        var progress=panel.querySelector('.prisma-course-return-progress');
        var contact=panel.querySelector('.prisma-course-return-contact');
        var pending=payment.status==='PENDING'||payment.status==='PROCESSING';
        var confirmed=payment.status==='CONFIRMED'||payment.status==='PARTIAL_CONFIRMED';
        var terminal=state==='BANK_CANCELLED'||state==='DENIED_VERIFIED'||state==='SUPERSEDED'||state==='EXPIRED_LOCAL'
            ||(payment.status==='CANCELLED'&&payment.retry_verified===true);
        var pendingKo=mode==='ko'&&payment.status==='PENDING'&&state==='PENDING_LOCAL';
        var copy={
            BANK_CANCELLED:['CANCELLED','Has cancel·lat el pagament','L’operació ha finalitzat sense cobrament. Pots tornar a la pàgina de pagament.',''],
            DENIED_VERIFIED:['REJECTED','No s’ha pogut completar aquest pagament','Aquest intent ha estat rebutjat. Pots tornar a la pàgina de pagament.',''],
            SUPERSEDED:['SUPERSEDED','Aquest intent de pagament ja no és vigent','La comanda ha estat substituïda. Consulta l’estat actual del pagament abans de continuar.','Si veus un càrrec al compte, no tornis a pagar.'],
            EXPIRED_LOCAL:['EXPIRED_LOCAL','Aquest intent de pagament ha caducat','No tenim una confirmació definitiva d’aquest intent. Pots tornar a consultar la pàgina de pagament.','Si veus un càrrec al compte, no tornis a pagar.'],
            PENDING_LOCAL:['PENDING','El pagament encara no s’ha confirmat','Has tornat de la passarel·la sense una confirmació definitiva. Pots consultar la pàgina de pagament.','Si veus un càrrec al compte, no tornis a pagar.']
        };
        // Do not change confirmed/processing outcomes; unconfirmed browser KO alone is not proof of cancellation.
        if(!confirmed&&payment.status!=='PROCESSING'&&(terminal||pendingKo)&&copy[state]){
            var c=copy[state];panel.setAttribute('data-state',c[0]);
            if(title)title.textContent=c[1];
            if(message)message.textContent=c[2];
            if(advice){advice.textContent=c[3];advice.hidden=!c[3];}
            if(progress&&!pendingKo)progress.hidden=true;
            if(contact)contact.hidden=true;
        }
        if(contact&&confirmed)contact.hidden=true;
        var a=link(panel),url=payment.return_url;
        // Exact local path, opaque result selector; never accept arbitrary navigation from JSON.
        if(a&&typeof url==='string'&&/^\/respostaRetornPagament\.php\?kind=(course|group|pack|gift|recipient)&view=[a-f0-9]{32}$/.test(url)
            &&(confirmed||(mode!=='ok'&&(terminal||pendingKo)))){
            a.setAttribute('href',url);a.hidden=false;
        }
    }
    root.PrismaPayReturnUI={reset:reset,apply:apply};
}(window));
