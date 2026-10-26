# UC-088/18 — productor del receptor confirmat al checkout

> **Tall històric del primer increment. SUPERADA PER [dossier 19](19-circuit-pack-receptor-per-pagament-2026-10-26.md)** la manca de caller PAY/API, intent per receptor, settlement i recuperació de fraccions. Es conserva l'evidència de les 27 proves del productor inicial.


**Base:** main `9755203d58a6b87092844288e8d2b1c0d07a75b4` (UC087/#1307 ja integrat).
**Codi provat:** `c0ccab3e6fd38704579e708ac4fe9be38af00cee`. Increment en branca, no a main.

## Decisió, propietat i pantalla

La responsable encarrega solucionar el pendent compartit i aclareix que les
altres UC ja són implementades. **UC023, UC047, UC058 i UC087 no es reobren**:
aquest increment és d'UC088 i reutilitza els seus contractes existents.

[DEC-UC088-RECEPTOR-CHECKOUT-2026-10-26-02](../../../00-control/01-governanca/DEC-UC088-RECEPTOR-CHECKOUT-2026-10-26-02.md)
registra literalment la resposta: receptor introduït al formulari, dades de
l'alumne per defecte, opció de canviar i avís. No hi ha una nova aprovació de
Secretaria o un registre manual de drets fiscals com a requisit de desenvolupament.
Això no elimina validacions UC087, autenticació, consentiment, locks o cobertura.

La pantalla existent `web/pagina_confirmar_facturacio_pack.php` ja inicialitza
els camps des del snapshot d'alumne i permet editar-los. S'hi explicita l'opció
de canviar el destinatari i l'avís de quines dades rebrà la factura, mantenint
el CSP sense scripts, el CSRF, el nonce i el pagador declarat independent.
No hi ha segona pantalla ni una autorització administrativa inventada.

## Productor SIF implementat

`PackRecipientConfirmedPartyService::bindFirstPayment` és un servei intern,
sense endpoint nou. El consumidor futur ha d'autenticar PAY abans de cridar-lo.
DEV/TEST i `SIF_UC088_FISCAL_PARTY_WRITER_ENABLED=1` explícit, OFF per defecte;
verifica també el nom real de la BD. No s'ha activat al hosting.

1. Normalitza la confirmació amb UC087 i verifica identitat, import, família i
   selecció amb les polítiques UC088 existents, sense deduir el receptor de
   l'alumne o del titular de targeta.
2. Llegeix la família SIF sota locks en una transacció pròpia. Primer pagament:
   historial bancari/fiscal present → 409, sense modificar parts emeses.
3. Contrasta preus del snapshot PAY autenticat contra les línies persistides,
   ordre i referències reals de totes les parts, incloses les no seleccionades.
4. Insereix BILLING_RECIPIENT amb confirmació congelada i vincula només les
   línies seleccionades amb compare-and-swap. No canvia PAYER, NET_AMOUNT,
   matrícules no seleccionades o dades d'alumne.
5. Rellegeix i exigeix la postcondició ALREADY_BOUND abans del commit. Replay
   idèntic no duplica parts; fallada SQL o col·lisió fa rollback de tot el lot.

`PackRecipientLockedHistoryRepository::lockHistory` és el lector intern que
faltava: operació, línies/parts, links, fact_rels, factures/línies/rectificacions,
pagaments, assignacions i intents/notificacions. Inclou entrades d'altres IDPAG
assignades a una factura del PACK i sortides del pagament cap a factures alienes:
no les amaga filtrant només la família esperada. Rebutja orfes i overflow amb
fila sentinella; no filtra moviments/pendents per convertir-los en zero deute.
El resultat és historial cru bloquejat, **no** una verificació de signatura
Redsys ni una autorització de nou pagament. El lector no fa commit del caller.

## Proves natives i reparacions necessàries

PHP 8.4.27, MySQL 8.4.13, només esquema local descartable
`sif_test_uc088_locked_history` en xarxa Docker interna sense ports exposats.
L'script rebutja qualsevol altre nom de BD i exigeix reset de fixtures explícit.
Les taules són fixtures acotades del contracte utilitzat; no es certifica amb
elles la migració de tot el SIF ni l'esquema del hosting.

- **27/27 MySQL PASS:** receptor vàlid diferent de l'alumne, només subset,
  preus immutables, replay, canvi de nom congelat, matrícula aliena, consentiment
  caducat, rollback real per trigger a la segona línia, entrada/sortida de
  cobertura aliena, link orfe, F1 legacy sense link, intent pendent, DS_ORDER
  ambigu, referència absent, dues connexions amb lock concurrent i límit 501.
- **12/12 scripts de regressió UC088 PASS**, amb les classes reals (dobles de
  PDO quan ho indica cada runner), incloent 50 controls del lector de primera fracció.
- Gate PACK complet **57/57 PASS**, builder real `--require-complete` i dos
  inspectors PHP PASS: **2.854 fitxers**, zero runtime absent, temporal eliminat.
- Lints dels dos nous PHP, test MySQL i pàgina de confirmació PASS.

Trobat un error de sintaxi ja present a main al runner del lector inicial:
coma absent després del cas existing CHARGE. Corregit sense ometre cap cas.
També reconciliat el test estructural de bindings PACK amb els **25 camps**
actuals d'UC087, mantenint IDPAG integer i import decimal string; no s'ha
modificat el writer UC087 ni s'ha relaxat la seva validació.
Workflow nou per al productor amb servei MySQL descartable; CI remota no
s'ha donat per executada ni PASS només per haver-hi el YAML.

[Evidència i hashes](../../05-proves-i-evidencies/UC-088/2026-10-26-confirmed-party-native.json).

## Què encara impedeix tancar UC088

Aquest increment resol el productor comercial del receptor del **primer**
pagament, no tot el recorregut bancari. Falta connectar-lo al controlador PAY/SIF
autenticat de la selecció, reservar l'intent Redsys independent per receptor,
executar el settlement i assignacions idempotents d'aquella selecció, i recuperar
les fraccions posteriors amb el seu historial verificat. Factures multilínia no
admeten una distribució inventada a partir de payment_allocation: la cobertura
per matrícula ha de ser autoritativa abans d'obrir el cobrament.

No es desbloqueja el writer PACK antic ni el guard del worker únic; no crea
DS_ORDER, UUID_PAYMENT, F1, notificacions o CHARGE. No s'ha fusionat aquest
front nou, fet FTP, DDL de hosting, activat flags, enviat correu, cobrat o
comunicat a AEAT. **UC088 continua no implementada end-to-end**, amb aquest
increment executable i provat per revisió. La dependència és d'UC088, no un
pendent reobert d'UC023/047/058/087 o del PACK íntegre d'UC015.
