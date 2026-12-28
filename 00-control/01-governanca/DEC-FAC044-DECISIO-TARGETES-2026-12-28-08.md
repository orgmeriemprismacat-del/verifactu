# DEC-FAC044-DECISIO-TARGETES-2026-12-28-08 · Paritat de l'HTML i targetes de decisió

**ACORDADA expressament per Meriem, 28/12/2026:** l'opció A és la de l'HTML de Gestió de devolucions; el modal Pendent de decidir ha de combinar les targetes proposades amb els botons originals. La prova que es vol és funcional i física a DEV, no únicament visual.

## Abast i motiu

- Referència de disseny: `Gestio-devolucions-v5.3(5).html` aportat per la responsable. Es confirma l'opció A, no es crea una tercera versió ni un resum lateral. Es manté el formulari de retorn total/parcial en dues columnes (import, data, TPV/transferència, referència, justificant i cobrament original), les pestanyes i les accions del peu. Es recupera l'etiqueta «Import retornat».
- Pendent de decidir: targetes amb icona, explicació breu i els botons originals «Sol·licitar una devolució», «Conservar els diners», «Marcar canvi de curs». Només es mostra el canvi en anul·lació de curs; si ja hi ha canvi pendent, conserva l'editor específic existent. Decisions parcials, observacions i enllaç de traspàs es mantenen. No es duplica cap botó ni cap handler.
- L'elegibilitat, el permís de cas i els controls monetaris/fiscals de la política vigent no es modifiquen. En els expedients QA només consulta els botons es veuen deshabilitats i amb el motiu; no existeix cap handler de mutació. La simplificació del circuit ordinari és la decisió -03, no una reescriptura dels registres QA.
- No s'incorporen el codi simulat, les factures o justificants ficticis, ni l'opció d'omplir amb dades de prova de l'HTML.
- Sense alterar el shell comú, flags, secrets, gates, crons, ACL, migracions, escriptors ni reserves. Alternativa descartada: redissenyar com a resum lateral i/o replicar les accions en dos grups.

Relacionada: [DEC-FAC044-MODALS-OPERATIUS-2026-12-28-07](DEC-FAC044-MODALS-OPERATIUS-2026-12-28-07.md), [DEC-FAC044-ACCIO-INTRANET-2026-12-28-03](DEC-FAC044-ACCIO-INTRANET-2026-12-28-03.md), [DEC-INTRA-SHELL-COMU-2026-12-25-01](DEC-INTRA-SHELL-COMU-2026-12-25-01.md). Complementa -07, no altera decisions econòmiques.

## Estats de lliurament

DOCUMENTAT i IMPLEMENTAT al codi candidat: `intranet/public/js/gestio-devolucions.js` i `intranet/public/css/gestio-devolucions.css`. PROVAT: node --check, sis suites Node FAC044 focals (incloent targetes, botons únics, control de canvi exclusiu, permisos i callbacks) i sintaxi Python del test de navegador, PASS. Chromium local no disponible; no s'afirma inspecció visual nova, DEV HTTP/MySQL, FTP, ni cap prova funcional física executada. La prova real requereix un cobrament DEV existent i una baixa/anul·lació o un altre motiu comercial real, amb la mateixa acció nativa. No convertir els casos QA de consulta a operatius mitjançant SQL, no fabricar retorns efectius. [Runbook operatiu](../../documentacio/07-operacio-i-desplegaments/FAC044-ACCIO-INTRANET-DEV-2026-12-28.md) i [FTP modal](../../documentacio/07-operacio-i-desplegaments/FAC044-MODALS-OPERATIUS-DEV-2026-12-28.md).

**Prova física posterior (28/12, mateixa sessió DEV):** [evidència del preflight individual](../../documentacio/05-proves-i-evidencies/INTRANET/2026-12-28-fac044-preflight-dev.md). S'ha comprovat el cobrament existent i s'ha reproduït el bloqueig abans del journal; no s'ha creat cap expedient operatiu. La versió visual antiga encara és visible a DEV. L'evidència no certifica el desplegament de #2664 ni l'èxit de l'alta.
