# UC-023 · Confirmacions de banc i receptor fiscal lligades al snapshot del formulari

**24/10/2026.** Correcció acotada del formulari `Passar pagaments` que ja és al repositori, sense activar la pàgina ni l'API econòmica.

## Defecte i regla
Abans, un operador podia marcar la confirmació humana de transferència i després editar la referència, o confirmar unes dades fiscals alternatives i canviar-les, conservant el checkbox com si confirmés el valor nou. Això era perillós fins i tot en un esborrany sense submit.

Ara el JS guarda un identificador derivat del **valor exacte de l'origen+referència** quan es confirma el banc i del **valor exacte de referència+mòdul fiscal+ID d'entitat/camps personals** quan es confirma el receptor. `readDraft()` retorna `bank_review_confirmed=true` o `fiscal_confirmed_in_ui=true` només si el valor actual encara coincideix amb el confirmat. Els esdeveniments `input/change` invaliden les marques en editar referència, entitat guardada o qualsevol camp fiscal nou. El canvi de TPV↔BBVA↔Caixa invalida ambdues confirmacions.

No s'afegeix cap actor, comprovació bancària signada, autoritat fiscal, F1, CHARGE o negoci nou al navegador. El servidor i el SIF continuen revalidant-ho tot; el checkbox és solament una declaració humana.

## Regressions i límits
S'ha ampliat `intranet/tests/uc023-passar-pagaments-form-no-browser.test.cjs` amb casos de referència canviada per esdeveniment, mutació silenciosa, dades fiscals alterades i canvi d'origen. **Tests versionats, no executats en aquest tall**; acceptació del conjunt a [#1239](https://github.com/orgmeriemprismacat-del/verifactu/issues/1239).

La pàgina `intranet/alumnes-pagaments.php` encara és hard-503, la flag d'interfície continua OFF i el POST bancari també és 503. No hi ha DDL, SMTP, AEAT, FTP, dades reals ni desplegament. Regla d'integració conjunta `DEC-UC002-023-047-058-INTEGRACIO-CONJUNTA-2026-10-24-01`.
