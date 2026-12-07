# UC-049 · 22 — Adjunt fiscal PACK/REGAL i negativa GRUP (27/10/2026)

**Branca:** `audit/uc049-mail-boundary-20261020`, PR #1188. **Desenvolupament global:** encara **PARCIAL**, sense merge, SMTP real ni desplegament.

## Incidències de seguretat tancades en aquest candidat

1. **GRUP i PDF de tercers.** `NotificationMailComposer::prepare()` rebutja un `GROUP_RECEIPT_CONFIRMED` amb `UUID_FACTURA` informat **abans** de la cua compartida d'adjunts. El responsable rep només la confirmació del rebut, mai automàticament la factura individual. És el guard de seguretat acotat conegut per #1017; la relectura de `payment_allocation` d'aquella PR continua amb el seu propietari i no es declara integrada.
2. **PACK/REGAL i contacte fiscal.** El compositor reconstrueix la llista completa d'UUIDs de factura i executa `Uc049FiscalAttachmentRecipientGuard::assertCanAttach()` per **cadascuna** abans d'obrir qualsevol PDF. El guard exigeix factura `ISSUED`, `ALTA` immutable amb hash verificat per `InvoiceDocumentSnapshotRepository::loadFrozen()`, identitat fiscal actual coherent (nom i NIF), adreça fiscal actual igual a l'adreça congelada i **igual al destinatari del missatge comercial**. En cas d'una discrepància, no es produeix l'adjunt ni l'enviament.
3. **DDL i arquitectura intactes.** No hi ha canvi de pagaments, hash fiscal, cues AEAT, nous transportadors SMTP ni reenviaments automàtics. El compositor existent segueix cridat pel worker UC-058, que torna a preparar el missatge després de `claim`. Aquest guard no converteix `VISIBLE_ALUMNE` en autorització fiscal ni substitueix les restriccions de l'origen comercial.
4. **Manifest PAY.** `sif/config/pay-domain-deployment.json` inclou exactament una vegada `src/Service/Uc049FiscalAttachmentRecipientGuard.php`, preservant la resta de rutes i l'ordre del manifest. Contractes `uc049-mail-boundary-no-db.cjs --strict` i `uc049-preview-manifest-readonly.cjs --strict` actualitzats; la suite offline inclou dues regressions PHP noves.

## Proves executades amb limitacions explícites

**PHP 8.4.24 CLI local: 19/19** comprovacions del predicat de contacte fiscal i **11/11** de la frontera PDO, total **30 PASS / 0 FAIL**. Lint dels tres PHP: PASS. Les fonts del guard i dels dos runners són idèntiques byte a byte als blobs GitHub comprovats. La reconstrucció local, però, substitueix el lector de nom/NIF de UC-069 per una còpia de prova de la mateixa lògica i el repositori `loadFrozen` per una fixture; **no és el checkout íntegre ni una prova MySQL**.

**Inspecció estàtica sobre sis blobs GitHub reals:** **20 PASS / 0 FAIL**, incloent ordre guard → bytes, denegació GRUP i manifest sense duplicats. Evidència verificable: [resultats i SHA](../../05-proves-i-evidencies/UC-049/2026-10-27-fiscal-recipient-native.json).

**NO EXECUTAT:** tot el runner natiu sobre checkout complet, suite strict real, MySQL TEST amb concurrència, POST HMAC, SMTP, QR òptic, hosting i E2E fiscal. CI remot amb zero passos no equival a cap prova.

## Límits funcionals per a DESENVOLUPAMENT COMPLET

Aquesta correcció tracta un **risc concret de privacitat dels adjunts automàtics**, però el cas general encara no té un endpoint operatiu per enviar les variants de factura/document/avís a cada destinatari autoritzat fora de la bústia QA DEV, ni les decisions/controls completes de receptor fiscal de companyia/representant o GRUP, selecció d'instància de document i adjunt/enllaç segur, ni les proves conjuntes amb UC-058. **No activar l'enviament fiscal general ni marcar DESENVOLUPAMENT COMPLET** per aquests 30 tests.

L'objectiu de desenvolupament no inclou autoritzar inventant polítiques fiscals o de protecció de dades. Es manté la decisió de redirecció exclusiva de correu a la bústia privada de DEV i no s'ha fet SMTP en aquesta intervenció.
