# DEC-FAC044-MODALS-OPERATIUS-2026-12-28-07

**Encàrrec de Meriem, 28/12/2026:** corregir el nom del curs, l'estructura del modal, el peu d'Indicar un problema / Cancelar retorn, la decisió (sol·licitar retorn / conservar / canvi) i la presentació d'import, mètode i justificant. Reiteració que no cal autorització externa addicional per al circuit ordinari.

## Abast i contracte

Les captures DEV mostren expedients QA explícitament de consulta, amb `manage=false` i `decide=false`. L'actor de sessió pot tenir accés WRITE general i, tanmateix, aquests expedients no tenen permís operatiu. La simplificació [DEC -03](DEC-FAC044-ACCIO-INTRANET-2026-12-28-03.md), [-04](DEC-FAC044-DISPOSICIO-INTRANET-2026-12-28-04.md) i [-05](DEC-FAC044-RECTIFICACIO-SALDO-2026-12-28-05.md) elimina l'autorització externa ordinària redundant, no l'ACL, la decisió comercial real, la reserva, la coherència fiscal ni el comprovant de retorn efectuat. No es concedeix permís als expedients QA ni es reclassifica Prova DEV com a baixa/anul·lació.

- Visibles import total/parcial, data, TPV/transferència, referència i zona de justificant en tots els expedients ordinaris pendents de retornar, encara que només siguin consultables. En aquest últim cas són realment deshabilitats i no es crea input de fitxer ni handler de mutació.
- Peu estable amb Indicar un problema i Cancelar retorn per als estats de retorn pendents; si no compleixen els controls originals, es mostren deshabilitats, sense handler. Incidència: Resoldre la incidència, subjecte al contracte original. Un canvi d'estat no registra un retorn bancari. Conservació i canvi de curs no mouen diners en el modal.
- Pendent de decidir: Sol·licitar devolució i Conservar els diners (la conservació només operativa quan el propietari/la reserva/la fiscalitat ho permeten). Marcar canvi de curs pendent **només si l'origen és Anul·lació de curs**; es preserven també les decisions parcials i el traspàs contextual quan són aplicables. Text de conservació alineat amb saldo lliure sota DEC -05.
- Títol principal: nom del curs. Si el snapshot ja conté un títol, es preserva. Si és el codi de l'edició, consulta de catàleg WEB pel `course_code` original inequívoc; `curs` primer, `cursos` aula A únicament si no hi ha edició exacta normalitzada. No es deriva d'una matrícula després d'un canvi. Duplicat, incoherència o absència: nom no disponible i codi separat. Dades addicionals només de presentació, mai persistides ni incloses en la mutació. Error de lectura no bloqueja la cua.
- Proposta de disseny aplicada: capçalera corporativa compacta amb alumne/expedient secundaris, metadades i targetes econòmiques, secció de decisions amb botons grans, retorn en dues columnes i peu permanent. Alçada natural fins al límit de la pantalla; scroller interior i reflow a mòbil. Alternativa no aplicada: resum de l'expedient lateral fix (més espai vertical disponible però menys amplada de formulari). Es manté el shell comú i les tres pestanyes.

## Validació i límits

6 suites Node PASS, 13 assercions pures de títols i lint PHP/JS PASS. Prova Chromium actualitzada però no executada: binari absent de l'executor. No es declara paritat visual ni prova funcional física DEV. Cap flag, migració o cron activat; no s'han creat expedients operatius ni executat devolucions. Les accions amb permisos existeixen sota els mateixos contractes; les denegades no tenen handler, ni s'han falsejat evidències.
 
[Runbook](../../documentacio/07-operacio-i-desplegaments/FAC044-MODALS-OPERATIUS-DEV-2026-12-28.md).
