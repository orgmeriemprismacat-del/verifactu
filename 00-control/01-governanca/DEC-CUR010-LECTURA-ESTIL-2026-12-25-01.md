# DEC-CUR010-LECTURA-ESTIL-2026-12-25-01 — Paritat d'Estat dels cursos i correcció de la cerca

25/12/2026. **ACORDADA expressament per Meriem:** adequar l'apartat a la intranet original i a l'estil dels apartats ja revisats (DEC-INTRA-SHELL-COMU-2026-12-25-01); la captura DEV posterior a #2308 mostra doble fletxa, botó sense estil i error de cerca. Manté la decisió prèvia de circuit real, mode transitori, cap simulació ni activació.

## Contrast i motiu

- Original immutable: `original/intranet/cursos-previ-inici-cursos-estat-cursos.php`, JS/CSS corresponents i `Intranet::mostrarCursos_PreviIniciCursos`. Dues seleccions Any/Mes, cerca centrada, capçalera del període, set columnes, regals al costat dels pagats, entitats a Altres, colors d'estat, icona d'informació i desament al peu.
- Referència d'adaptació: `Uc004InvoiceBeforePaymentPageView`, `alumnes-genera-factura-abans-pagar.css` i Gestió de devolucions. Shell comú intacte; targetes pròpies, capçalera integrada, camps de 42 px, un sol desplegable natiu, botons explícits sense dependència de `.boto-blau`, taula amb capçalera clara, focus, estats i scroll local. Panell de resultats estable durant càrrega/error, referència de diagnòstic, cap desament fins a lectura verificada.
- Origen verificat al codi: #2308 va canviar la consulta a `WITH`; `InvoiceReadDatabaseConnection::prepareIndependent` només permet `SELECT` inicial. No retorna dades ni arriba a MySQL. Es substitueix CTE per taules derivades en un únic SELECT preparat (quatre paràmetres tipats de període), sense modificar frontera. L'existència del camp opcional USOC es consulta amb SELECT sobre metadades de la mateixa connexió: abans de migrar, Altres reflecteix només entitats identificables mitjançant ENTITAT. No inferir cobertura USOC absent.
- No s'alteren els criteris econòmics de #2308, la cancel·lació nativa, ACL/CSRF, flags, SMTP, DDL, triggers ni permisos. No es recupera el GET legacy de mutació, no es modifica el filtre SELECT-only ni es simula resultat. No s'incorpora la CSS original en bloc.

## Evidència i límits

DOCUMENTAT i IMPLEMENTAT: aquesta PR, CUR-010, full d'auditoria #2308 existent. PROVAT: PHP WASM lint dels tres PHP modificats, unitats de lector/vista/contracte integrat, prova directa de frontera SELECT-only amb transport no connectat, Node sintaxi i 8 comprovacions de resum, fixture SQLite de recomptes amb i sense camp USOC. La prova directa rebutja WITH i UPDATE i deixa passar els dos SELECT reals en la frontera.

VERIFICAT i DESPLEGAT: NO. No hi ha motor Chromium local ni MySQL/HTTP/SMTP/Moodle operatius; no s'ha verificat la pantalla real ni el desplegament a DEV. Abans del tancament funcional: pujar fitxers, repetir l'edició 01/2027, comparar amb dades de la mateixa còpia i provar les operacions després de la migració. No és GO de release; mantenir flags actuals i ajornar revisió general de triggers.
