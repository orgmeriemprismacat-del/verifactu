# DEC-INTRA-FAC036-PREU-DESCOMPTE-CADENA-2026-12-29-01

**Estat:** acordada per Meriem el 29/12/2026. **Abast:** FAC-036, UC004/UC023 CURS i lectura de cadena fiscal comuna. Mode transitori, cap flag activat.

## Motiu i decisió

- Amb les dades originals de l'alumne, ocultar el detall redundant a l'editor; conservar el text legal i període a la mostra/document fiscal canònic quan correspongui.
- Reutilitzar l'observador de preus originals del SIF entre l'editor i UC004/UC023. Preu brut acreditat, IVA exempt E1 (0%) i descompte negatiu separat. Alumne PrisMa reutilitza el resolutor històric; descompte documental aprovat UC020B/UC116 exigeix prova de llinatge i conciliació de brut/net; etiqueta pública neutra «Descompte aplicat» sense dades sensibles. Les fraccions conserven l'assignador canònic; no es representa el brut del contracte complet com si fos una fracció.
- No confiar només en VALID_DESC, no llegir el preu actual com a històric, no admetre aprovacions incompletes, rebuigs reclassificats o promocions en conflicte. Es mantenen ACL, HMAC, gates, locks, idempotència i propietaris especialistes.
- Incidència PAY DEV ref 6fe632a76bcc1483 (409 al filtre anterior de descompte) i c573b75d435af5f7 (500 RegistrationSnapshot.php:30). La consulta de només lectura aportada per Meriem confirma LAST_FISCAL_ORDER=36, registre 36 absent, MAX_ORDER=29. Identificar explícitament l'absència o JSON invàlid del predecessor amb 409; no regenerar, saltar ni escurçar la cadena. Cal conciliació/recuperació documentada de les dades DEV abans de reprendre emissions. No reintentar un intent incert; consultar l'original.

## Alternatives descartades

- Eliminar la verificació documental, deduir el brut del net o duplicar criteris de preu al navegador.
- Reduir el comptador fiscal al darrer registre supervivent o reconstruir registres sense evidència.

## Verificació

PHP WASM: proves de projecció de preu, snapshot fiscal UC023 amb descomptes i fraccions, proveïdor UC116 (92 PASS), predecessor fiscal SQLite (genesi, registre vàlid, absent i JSON invàlid, sense mutació); lint dels fitxers PHP modificats i Node visual-parity + sintaxi JS PASS. Proves integrades amb MySQL DEV, emissió/PDF i reconciliació de la cadena: NV. Cap canvi DDL, secrets, flags o dades.
