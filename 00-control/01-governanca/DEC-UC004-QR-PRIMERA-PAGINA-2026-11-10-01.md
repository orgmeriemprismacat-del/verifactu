# DEC-UC004-QR-PRIMERA-PAGINA-2026-11-10-01 — QR tributari al principi del PDF

**Data:** 10/11/2026.
**Decisió:** ACORDADA EXPRESSAMENT per la responsable en la revisió del PDF VERI*FACTU («2.4 doncs adapta-ho segons la normativa»).
**Àmbit:** UC-004, renderer fiscal canònic de PAY/SIF per F1/F2 i rectificatives R1–R5; sense canvis a la cadena fiscal, AEAT, Redsys o correus.
**Estat de lliurament:** DOCUMENTAT i IMPLEMENTAT EN BRANCA; proves PHP en hosting, rasterització/lectura òptica del PDF final, MySQL8, AEAT TEST i desplegament PENDENTS; **NO-GO fins a evidència**.

## Motivació i norma

El `VerifactuFiscalPdfRenderer` de `main` col·locava el QR a sota del total, al final del document. L'AEAT indica que el QR tributari ha de constar **una sola vegada**, al principi de la factura i abans del contingut, a la primera pàgina, preferentment a la part superior central en orientació vertical. La seva mida s'ha de mantenir en 30–40 mm; el SIF fa servir 35 mm, nivell de correcció M i la llegenda visible `VERI*FACTU`.

Fonts:
- [FAQ AEAT: ubicació, QR únic, factura multipàgina, mida i coteig](https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/preguntas-frecuentes/posibilidad-remision-informacion-factura-parte-receptor.html).
- [Ordre HAC/1177/2024](https://www.boe.es/buscar/act.php?id=BOE-A-2024-22138).
- [DEC-DOC-2026-10-12-01 — lectura obligatòria del QR del PDF final](DEC-PDF-QR-FINAL-2026-10-12.md).

## Contracte implementat

1. `<div class="qr">` és el **primer element visible de l'HTML de la factura**, anterior a `<h1>` i al contingut fiscal. No s'utilitza una capçalera/peu repetible en pàgines següents.
2. Manté el mateix QR generat des del snapshot immutable, URL fiscal, QR nivell M, mida 35 mm i llegenda `VERI*FACTU`. El QR no es genera a partir d'una resposta AEAT ni és una certificació del PDF per part de l'AEAT.
3. No modifica factures ni registres ja emesos, hash chain, cua fiscal, numèrica, Redsys, destinataris, documents `READY` ni les notificacions d'UC-058. Els PDFs ja custodiats són immutables.
4. Les proves de codi exigeixen exactament un QR anterior al títol tant en F1 com R1. **Això és només una prova de layout HTML**, no del PDF acabat. La prova vinculant rasteritza els bytes exactes del PDF final, verifica una sola lectura QR a la pàgina 1, URL i mida correctes, i `SHA-256` de custòdia.
5. Els tres treballs `document_job.PENDING` de PAY-DEV són elegibles per al worker documental només un cop desplegat i verificat el renderer correctiu. **No recrear ni reencolar feines** amb un altre `GENERATOR_VERSION`: cada job existent conserva identitat/versió. El canvi de versió per a futures factures, si s'estableix, ha de reconciliar-se separadament amb idempotència i custòdia abans d'activar-lo.

## Alternatives descartades

- Deixar el QR al final o duplicar-lo en capçaleres multipàgina.
- Canviar el generador alhora que el circuit SMTP: el `main` canònic ja adjunta el PDF al correu `COURSE_PAYMENT_CONFIRMED`. No crear un segon `COURSE_FISCAL_INVOICE_READY`.
- Fer servir `ACCEPTED` de l'AEAT com a substitut de la prova real «Factura encontrada» al QR.

## Proves i GO/NO-GO

- `sif/tests/Unit/VerifactuFiscalPdfRendererTest.php`: F1/R1, QR únic abans del títol, CSS `page-break-inside:avoid`. **Afegit, no executat**.
- `sif/tests/run-pdf-fiscal-unit.php`, matriu F1/R1/multipàgina, PDF final custodiat i lector independent: **pendents**.
- PAY-DEV amb PHP 8.4.27, motor PDF `tfpdf` i QR `php` declarats disponibles pel preflight del 10/11/2026. Això no acredita la representació òptica final, i no s'ha desplegat la correcció.
- Per un GO cal verificar el PDF real, no només l'HTML o el PNG; no regenerar factures ja custodiades.

**Traçabilitat:** PR específica de QR sobre `main`, amb dependència funcional del pipeline canònic `comvive-postpayment-{pdf,aeat-test,course-mail}.php`.
