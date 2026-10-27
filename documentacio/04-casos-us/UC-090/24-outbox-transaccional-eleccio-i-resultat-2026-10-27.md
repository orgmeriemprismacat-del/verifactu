# UC-090 — Outbox transaccional sense efectes econòmics (27/10/2026)

**Estat:** implementació parcial publicada a PR #1295, DRAFT/NO-GO global. No és un canal d'elecció ni un sistema de notificacions activat. Cap SQL aplicada, cap correu enviat, cap moviment econòmic.

## Canvi executable

- sif/src/Service/LateDiscountNotificationOutbox.php implementa l'encolat **d'intencions**, en la mateixa transacció SIF que el journal verificat de la UC-090. Obliga a tenir transacció activa i rellegeix amb bloqueig FOR UPDATE el journal immutable de tria. Els tres esdeveniments permesos són CHOICE_REQUESTED, CHOICE_RECORDED i SETTLEMENT_VERIFIED.
- CHOICE_REQUESTED exigeix expedient amb quantia congelada i rebutja una invitació **nova** quan ja existeix tria; reintents d'una invitació prèviament encolada només poden reutilitzar-ne la petjada intacta.
- CHOICE_RECORDED requereix elecció vàlida, identificador de petició, prova privada i hash de payload del LateDiscountChoiceJournal. No suposa una devolució ni crea crèdit.
- SETTLEMENT_VERIFIED només admet fila preexistent uc090_canonical_outcome coherent amb la tria, import i petjada d'origen, un certificat immutable amb hash verificat i contingut lligat al cas. **No** transforma una resposta bancària desconeguda en confirmada.
- La migració additiva sif/database/migrations/2026_10_27_000100_uc090_notification_outbox.sql guarda un esdeveniment únic per cas i tipus, EVENT_KEY determinista, EVIDENCE_HASH, estat i camps de lease preparats, sense adreça electrònica, telèfon, IBAN ni bytes documentals. Requereix les taules de tria 000090 i certificat 000092.

Les crides a enqueue() han de formar part de **la mateixa transacció** de openCase(), choose() o record() i han de propagar l'error amb rollback del caller. El component no inicia transaccions, no captura errors per continuar, no mou diners, no gestiona el pagador, no envia notificacions i no substitueix cap executor canònic.

## Proves i límits

Fitxer sif/tests/Unit/LateDiscountNotificationOutboxFakePdoTest.php: **27 PASS / 0 FAIL locals**, incloent-hi reintents, duplicació d'origen, deriva de hash, canvi d'import, absència de certificat, certificat alterat, esdeveniment tardà, manca de transacció i fallada d'INSERT. php -l del servei i del runner locals: PASS (PHP 8.4.24). Esquema només llegit, no instal·lat ni validat en MySQL 8.

**Cal validar els blobs finals publicats després de cada edit**; la prova s'ha executat en workspace local equivalent en lògica i no acredita per si sola CI global ni l'entorn DEV. Els tests utilitzen PDO simulat, no dues transaccions MySQL concurrents.

## Per què no tanca P0-E ni UC-090

No existeixen encara els adaptadors de convocatòria i consentiment del pagador/representant, el lector de dret econòmic després de la correcció fiscal, el dispatcher idempotent (amb resolució verificada del destinatari i protecció contra enviaments tardans), el worker/outcome real d'UC028/029/105, ni el coordinador del flux fiscal. L'outbox només facilita fer **durable** la notificació quan existeixin aquests serveis. No activar flags ni enviar esdeveniments sense aquests guards.

P0-B i P0-C/D també continuen pendents al tall 27/10: guards dels enllaços WEB/PAY, conciliació completa N:M, titularitat i acord UC074 per factura amb l'UC005. Una implementació provada en branca no significa desenvolupament complet, ni integració a main ni desplegament.
