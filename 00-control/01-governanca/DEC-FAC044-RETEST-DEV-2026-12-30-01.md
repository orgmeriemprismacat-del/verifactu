# DEC-FAC044-RETEST-DEV-2026-12-30-01 · Retest DEV, paritat del modal i continuïtat de baixa

**Abast autoritzat per Meriem, 30/12/2026:** verificar errors, acabar les correccions de FAC044, respectar el disseny i funcionalitats acordats i integrar amb main. Mode transitori, cap flag activat, cap simulació operativa. Correcció tècnica dels acords [V5.3](DEC-INTRA-FAC044-PARITAT-V53-2026-12-28.md), [modals operatius](DEC-FAC044-MODALS-OPERATIUS-2026-12-28-07.md), [acció directa INTRA](DEC-FAC044-ACCIO-INTRANET-2026-12-28-03.md), [rectificació massiva i saldo lliure](DEC-FAC044-RECTIFICACIO-SALDO-2026-12-28-05.md) i [transport/PDF](DEC-FAC044-TRANSPORT-PDF-2026-12-29-01.md); no se substitueix ni s'amplia la regla fiscal.

## VERIFICAT físicament a DEV abans del canvi

- Sessió autenticada, cua FAC044: **4 expedients QA només consulta**, 452 EUR oberts (380 pendents de retornar, 72 per decidir). No s'observa incorporat el cas 125458 ni els 15 operatius. Títol real del curs, edició, alumne i import correctament visibles, formulari complet de retorn, botons Indicar un problema / Cancelar retorn al peu, deshabilitats pel permís del cas QA; el peu presenta botons massa petits.
- Factura A2026/2947: el botó Veure factura retorna document F1 i línies contextuals. El canal independent de PDF indica READ_GATE_BOOTSTRAP_MISMATCH (pin de sessió no coincideix amb el fitxer desplegat). No s'ha obtingut el PDF ni s'ha canviat el pin.
- Baixa 125458: s'ha consultat i recuperat la preparació original (sense confirmar una nova decisió). 180 EUR pagats, proposta de 180 EUR pendents de decidir; estat preparació desada, revisió econòmica/fiscal, cap reserva ni baixa tramitada segons resposta visible. L'última comprovació desada mostra només factura A2026/2956 i CLASSIFY/APPROVAL. No és una lectura directa de totes les factures o la BD. El circuit ordinari `EnrollmentCancellationApprovalProducer::operatorPlan` no permet reservar un retorn o una decisió sense la rectificació efectiva i classificació exigides. Aquest requisit és preexistent, no una autorització externa per al cas ordinari. No es pot inferir que el clic anterior hagi aplicat la decisió; el resultat recuperat no ho confirma.

## IMPLEMENTAT

- `gestio-devolucions.js`: repetir una opció ja activa (total/parcial o TPV/transferència) conserva el camp en curs; un canvi real continua invalidant la verificació del justificant. Validar versió del cas abans d'habilitar el formulari. Cerca reinicia pàgina quan canvien termes normalitzats o la pàgina queda fora de rang. En resposta incerta, mantenir bloqueig de totes les mutacions del mateix cas fins a recàrrega, restaurar exclusivament controls de consulta documental prèviament autoritzats, incloses respostes de lectura concurrents; el PDF tardà no s'obre sobre un modal tancat. Cap nou permís ni retorn bancari.
- `gestio-devolucions.css`: alçada mínima i espaiat dels botons del peu, fins i tot deshabilitats, nota amb llegibilitat normal i compacta, ajust amb wrap en pantalles petites. Es mantenen capçalera/tabs/KPI, formulari A i targetes de decisió B, accions a l'estat i ACL corresponents.
- `baixa-curs.js`: distinguir el recorregut individual natiu de proposta fiscal/autoritzacions especialitzades. Quan una preparació nativa amb import a retornar/reservar mostra només F1 arrel exclusiva i cap rectificativa, explicar el requisit i no presentar una acció que PAY rebutjarà. Després de la resolució fiscal real, revalidar la preparació original; el propietari de PAY continua verificant l'import, cobertura, documents, rebut, permisos i exclusió. El canvi no emet rectificativa ni altera el propietari fiscal, no obvia la validació de casos especialitzats ni automatitza la baixa individual. Es preserven les correccions de baixa incorporades al main durant la revisió.

## PROVAT

9 suites Node locals FAC044 (form-readiness, modal-qa, native-review-readonly, pdf-viewer, course-change-link, v5-projection, v53-change-option, v53-transfer-recovery i unallocated-review), syntax check dels dos JS i test de baixa, sintaxi Python de la prova Chromium. **No HTTP/BD/mutacions en aquestes proves.** Prova Chromium local no executada: /usr/bin/chromium és un wrapper però falta /usr/lib/chromium/chromium. Test DOM de baixa actualitzat per exigir la rectificativa prèvia abans de provar l'aplicació, no executat perquè falta PHP/fixture i jsdom. MySQL i PHP runtime DEV del canvi, PRE i PROD no verificats.

## Desplegament i retest DEV

Pujar del mateix main a INTRANET DEV, rutes equivalents a l'arbre FTP:

- `intranet/public/js/gestio-devolucions.js`
- `intranet/public/css/gestio-devolucions.css`
- `intranet/public/js/baixa-curs.js`

No migracions, cron, cap flag ni canvis PAY/WEB en aquesta correcció. Per al PDF existent, si els fitxers de sessió i context són de versions diferents, pujar de la mateixa revisió `intranet/app/inc/comprovarSessio.php` i `intranet/app/SifInvoiceReadContext.php` i només confirmar els pins **Git blob** ja existents del fitxer aprovat exactament desplegat (no SHA256 ni fitxer modificat). Valors a la branca revisada: `SIF_UC001_APPROVED_SESSION_BOOTSTRAP_BLOB=5852b3560787d877a6c6a3373c72fe26097bf46d`; `SIF_UC001_APPROVED_SIF_READ_CONTEXT_BLOB=14e20c6ea27cf042eda2a7e7bf955d6a1b54e99d`. No eliminar la verificació de pins ni activar el canal si no estava habilitat. Recarregar FAC044 i repetir Veure factura/Veure PDF. Recuperar la baixa 125458, validar a Facturació la rectificació que correspongui sota el circuit fiscal autoritzat i revalidar la preparació original, sense crear una baixa nova ni repetir una rectificativa. Només confirmar la decisió un cop sigui elegible; després verificar l'expedient operatiu i l'ACK acadèmic.

**NO GO** per acceptació integral dels 15 expedients fins a motius i decisions reals, resolució fiscal, reserva i estat acreditats per cada cas; la presència de cobraments CHARGE no basta. Manté ajornats grafs històrics complexos, múltiples propietaris, compensacions indirectes i regularitzacions consumides. DESPLEGAT: no; el retest físic és previ a aquesta correcció. No s'ha confirmat cap pagament, devolució, baixa, rectificativa ni enviament.
