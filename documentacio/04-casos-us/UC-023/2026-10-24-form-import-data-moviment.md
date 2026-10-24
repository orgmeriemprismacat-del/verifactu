# UC-023 · Import i data del moviment al formulari de revisió bancària

**24/10/2026 · implementació de codi preparatori.** La política server-side `PassarPagamentsUc023FormPolicy::normalize()` ja exigia `amount` amb cèntims exactes i `movement_date` en format `YYYY-MM-DD`. El fragment de la pantalla muntat per #1264 no disposava d'aquests camps i el JS `readDraft()` tampoc no els lliurava: la revisió no podia superar mai el contracte del servidor.

## Correcció
- `uc023-passar-pagaments-form.fragment.html`: nous controls accessibles **Import del moviment (€)** (text decimal sense càlcul flotant) i **Data del moviment** (`type=date`), obligatoris. L'import segueix sent proposta del navegador, mai autoritat bancària.
- `passar-pagaments-uc023-form.js`: `readDraft()` afegeix `amount` i `movement_date` sense conversions. L'acceptació humana es lliga a `[origen, referència, import, data]`; el snapshot fiscal confirmat depèn també de la mateixa identitat. Qualsevol edició `input/change`, o una mutació de valor sense esdeveniment, invalida el reconeixement previ.
- `uc023-passar-pagaments-form-no-browser.test.cjs`: nous casos de lectura exacta, import diferent, data diferent i mutació silenciosa. **Versionats i no executats aquí**; acceptació conjunta a #1239.

## Fronteres
La UI ja queda estructuralment compatible amb el contracte `PassarPagamentsUc023FormPolicy` quant a origen, referència, import i data; això **no implementa la captura bancària completa** ni confirma dades fiscals reals. Encara falta el snapshot SIF/WEB, l'accés autoritzat a entitats i el cablejat al servei de revisió humana; les rutes de la pantalla i l'API SIF continuen hard-503 i les flags OFF. Cap cobrament, F1, AEAT, SQL, SMTP o FTP.
