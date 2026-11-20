# DEC-WEB-GRUP-MODAL-DADES-ERRORS-INLINE-2026-11-18-01

## Correcció posterior: SUPERADA

La responsable ha aclarit que **només volia ajustar l'espai**, sense canviar el disseny del formulari ni la presentació dels errors. La modificació introduïda amb la PR #1947 no s'ajustava a la petició i ha provocat una regressió visual. Es reverteix el PHP original i les regles CSS noves en la decisió [DEC-WEB-GRUP-MODAL-ESPAI-DOCUMENT-2026-11-18-02](DEC-WEB-GRUP-MODAL-ESPAI-DOCUMENT-2026-11-18-02.md). Tot el contingut següent es manté com a **històric superat, no aplicable**.

- **Data:** 18/11/2026.
- **Origen i aprovació:** petició expressa de la responsable de corregir el formulari «Dades personals» de descompte per a grups, sobre una captura on l'avís «Camp obligatori» tapa els camps.
- **Estat de decisió:** SUPERADA per DEC-WEB-GRUP-MODAL-ESPAI-DOCUMENT-2026-11-18-02 (la interpretació i la solució introduïdes no corresponien a la petició).
- **Abast:** exclusivament el modal «Afegir alumne» de la inscripció GRUP al WEB.

## Incidència

La regla global CSS `.erroni` posa la validació en una bafarada vermella absoluta a la cantonada dreta del camp. Això se superposa als valors i als inputs contigus. Alhora, les etiquetes de nom/cognoms/correu/adreça/codi postal/població són flotants, mentre que les del document i telèfon són fixes, de manera que l'alineació i el llegibilitat són irregulars.

## Regla aprovada i límits

1. Les etiquetes dels camps personals del modal es mostren **sempre damunt** del control, amb l'asterisc de camp obligatori visible. Les etiquetes tenen `for` associat.
2. L'error es mostra **a sota** del camp, com a text vermell petit i llegible, sense bafarada ni posicionament absolut. L'espai creix de manera natural. S'exposa com a regió `role=status` amb `aria-live=polite`.
3. La validació existent en JavaScript (`mostrarError`/`eliminarError`) i els missatges no es canvien: només la classe HTML i el CSS del modal. La validació del document conserva el seu tractament inline previ.
4. No es modifica el nombre de participants, descompte, preu, dades d'inscripció, consentiment, matrícula, pagament, fiscalitat, sessions, Redsys ni SMTP. No aplicar aquest CSS a altres formularis.

## Fitxers i comprovació

- `web/app/DescompteGrup.php`: contenidor CSS del bloc personal, etiquetes associades i errors `uc118-inline-error`.
- `web/public/css1619773569/descompte-grup.min.css`: regles limitades a `#modalAfegirAlumne`, sense tocar el CSS general.
- `web/public/pagina_descompte_grup.php`: nova versió de l'URL CSS per evitar cache antic.
- `web/tests/uc118_group_student_modal_inline_errors_no_db.cjs`: contracte estàtic sense connexions ni mutacions.

**Estat de lliurament:** DOCUMENTAT i IMPLEMENTAT en branca; comprovacions estàtiques preparades. Verificació visual amb navegador en format escriptori i mòbil, PHP/runtime, FTP i desplegament DEV/PRE/PROD: **PENDENTS**.

**Criteris QA:** deixar nom buit i fer blur; el missatge apareix sota el camp i no tapa cognoms. Repetir amb telèfon, correu, codi postal i dades curriculars; comprovar que en corregir-se desapareix l'error i que es pot afegir un alumne vàlid. Repetir a amplada mòbil sense desbordament.
