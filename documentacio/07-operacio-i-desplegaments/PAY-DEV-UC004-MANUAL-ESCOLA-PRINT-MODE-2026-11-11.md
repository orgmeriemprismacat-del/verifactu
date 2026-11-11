# Factura manual d'escoles · mode Concepte / Import (disseny i contracte)

## Disseny acordat

Dos models PDF comparteixen els mateixos elements fiscals: capçalera PrisMa Formació Psicopedagògica, blau corporatiu `#496BAA`, Roboto local, emissor/destinatari, identificació de factura, dates, QR VERI*FACTU 30–40 mm, desglossament fiscal, total i nota legal E1 si correspon.

1. **Automàtica**: `CONCEPTE | QUANTITAT | PREU UNITARI | IMPORT`. Les línies i descomptes apareixen separats.
2. **Manual escola**: `CONCEPTE | IMPORT`. Manté les línies fiscals autoritzades sense modificar imports ni agrupar taxes diferents. Un concepte pot ser llarg, amb salts de línia, dates, acció formativa, grup, durada, assistents i convocatòria.

## Contracte de renderització implementat

- Nova política pura `PrismaFiscalInvoicePrintMode::resolve()` llegeix exclusivament el *payload ALTA immutable verificat*.
- Absència de `document_presentation` -> `STANDARD` (retrocompatible).
- `document_presentation: {mode: SCHOOL_CONCEPT_AMOUNT}` -> format manual, únicament per factures `F1` amb `source_channel=INTRANET` i línies congelades no buides. Altres variants bloquejades.
- `VerifactuFiscalPdfRenderer` transmet la decisió com a atribut intern al HTML fiscal validat, sense canviar quantitats, impostos ni conceptes.
- `PrismaBrandedTfpdfInvoiceLayout` dibuixa capçalera i files de només dues columnes, amb paraules/salts de línia preservats i canvi de pàgina controlat. Els PDFs normals mantenen la taula de quatre columnes.

## L'entrada des d'intranet NO està activada en aquesta PR

El formulari actual de `intranet/public/js/alumnes-genera-factura-abans-pagar.js` deixa `#concepte1` i `#preu` en mode readonly, i `InvoiceBeforePaymentServerPayloadAssembler` deriva línies i imports de les inscripcions. `observations` es limita a 500 caràcters; NO és un camp per substituir el concepte fiscal. La PR no canvia aquests controls.

Per habilitar la modalitat manual real caldrà, en una PR posterior, integrar un nou camp de concepte escolar multilínia i selecció explícita de model amb:

- validació UTF-8, caràcters no permesos, longitud màxima, quantitat i autorització d'accés existent;
- transmissió en contracte intern HMAC versionat **tant en preview com en confirm**, sense confiar en un camp editable de navegador deslligat del fingerprint;
- incorporació al snapshot fiscal abans d'emetre, amb `document_presentation` i `lines[*].concept` congelats, sense canviar imports/IVA autoritzats;
- confirmació visible de destinatari, concepte i imports abans de `issueInvoice()`; no editar PDF fiscal després d'emetre;
- proves d'abusos/replay/idempotència, multipàgina, beneficiaris i descomptes; no usar un sol concepte/total si hi ha diferents taxes que no es poden justificar.

## Estat

Només **presentació PDF i contracte pur**; no s'ha executat PHP/Comvive ni desplegat. No s'ha registrat cap factura, rectificativa, pagament, AEAT o correu. Aquesta PR es basa en la PR #1689 (estils i custòdia) i no s'hauria d'integrar directament a main abans de la base.

Maquetes comparatives mostrades a ChatGPT: dues pàgines amb dades fictícies i QR no escanejable; no certifica tFPDF ni un PDF fiscal real.