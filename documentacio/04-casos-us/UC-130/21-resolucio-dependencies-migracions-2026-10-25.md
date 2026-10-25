# UC130 — Resolució del paquet PAY i del bootstrap de migracions

> **Continuació posterior:** la responsable ha respost «continua» a la proposta concreta de desactivar els formularis. [Decisió -08 i tancament del paquet](22-pausa-uc115-i-paquet-complet-2026-10-25.md). Els resultats d’aquest dossier són la fotografia anterior a aquesta continuació.

Continuació de #1318 sobre `703b18a7224c2e8b692e95abf2cfb9021eb31171`, amb dependència de #1315. Heads reconsultats: main `175bb506144a2b13223f310a83e5a79e8eb4536f`, #976 `cc78ab8038091a57aabd55bfd0ee62a2570aa3f6`, #1099 `701d17a22eb9cf5f3315e412dcbe052151b95132`. Tots els fronts continuen sense merge.

## Dependències i retorns

Les 100 absències del tall anterior eren fitxers declarats al manifest de l'owner i presents amb els mateixos bytes a main i #1099: 69 SIF, 4 WEB i 27 WEB-runtime. La reparació els promociona individualment i conserva les versions existents de l'owner. El tancament real afegeix cinc fonts PACK necessàries i quatre dependències de retorn GRUP ja exigides pel builder: 109 promocions exactes en total. Les tres fonts PHP GRUP difereixen de #1099; s’utilitzen els bytes del main actual, compatibles amb el backend de #976, i es registra expressament aquesta diferència en lloc de barrejar contractes de sessió diferents.

El JSON `2026-10-25-pay-dependency-repair.json` registra origen, destí, Git blob, SHA256, prioritat i motiu dels 109 fitxers. El manifest afegeix els paths de tancament i de la reparació de migració; cap entrada prèvia s'elimina. Els deltes de retorn PACK es reconcilien amb el router i l'allowlist PHP compartits, mantenint CURS/GRUP i el launch UC130. El builder conserva els retorns PACK al runtime privat PAY i no els copia al WEB públic.

## Migració compatible amb l'historial

El CREATE històric de `web_invoice_relation_outbox` i `web_invoice_relation_projection_event` declarava UUID ascii_bin mentre `factura.UUID_FACTURA` hereta utf8mb4_unicode_ci a la instal·lació canònica buida. MySQL rebutja aquestes FK; el defecte no s'ha de corregir modificant el hash d'una migració que podria haver estat aplicada.

La nova `2026_10_14_000000_prepare_web_invoice_relation_uuid_compat.sql`, redactada el 25/10, s'ordena immediatament abans del CREATE antic. Llegeix els metadades del UUID pare i crea només les dues taules absents amb una definició compatible. `WebInvoiceRelationOutboxMigrationGuard` valida el pare i les taules existents abans/després de la preparació. El SQL antic continua executant-se i registrant-se amb el seu hash original mitjançant CREATE IF NOT EXISTS.

Una instal·lació ja compatible conserva dades, UUID i ledger. Una instal·lació parcial compatible es completa; una definició existent incompatible falla tancada. No hi ha conversió de `factura`, backfill de dades, eliminació de FK, ampliació de permisos operatius o perdó d'un hash històric alterat. La DDL MySQL continua sense ser una transacció global: una fallada requereix consultar el ledger i l'esquema abans de reprendre.

## Verificació

El runner complet de **102 migracions i seeds** ha superat **125 comprovacions MySQL 8.4.13/PHP 8.4.27**, incloent ledger literal, replay, estat històric, aplicació parcial i esquema incompatible. Les fixtures UC130 utilitzen ara `MigrationRunner::migrate()` sense exclusions. El consumidor real torna a passar **15 casos**, les fraccions **5 casos**, la projecció fiscal **18 comprovacions** i el pont Intranet **58 comprovacions** amb aquest bootstrap complet.

El formulari natiu PAY també passa **41 comprovacions HTTPS/navegador locals** amb PHP, MySQL, cookies Secure, 303, CSRF i SDK V2 reals: import 75,01 € amb WEB80 intacte. La prova ha reproduït i corregit el rebuig d’un POST legítim amb `Origin:null` causat per `Referrer-Policy:no-referrer`: només s’accepta amb `Sec-Fetch-Site:same-origin`, host exacte, sessió, capacitat i CSRF. Origen aliè, CSRF fals, `null` cross-site o sense Fetch-Site continuen rebutjats. El proxy de prova només tradueix localhost al host DEV esperat; no acredita DNS/TLS ni accés al hosting real.

El servei GRUP preexistent tenia un `catch` amb dos separadors de namespace que impedia carregar-lo. S’ha corregit un únic caràcter, preservant els controls de cèntims/IDPAG i pre-staging de l’owner: **30 regressions PASS**. El retorn PACK incorpora literalment el tractament del selector del main actual; no es perd `view` en el redirector de privacitat.

El builder natiu, **intent04 amb el codi final inclosa la correcció Origin:null**, genera **2.599 còpies verificades byte a byte/SHA256 contra les fonts actuals**. El nucli SIF passa **834 PHP** sense errors ni absències; WEB passa **600 PHP** i **1.110 includes** de 363 fonts sense includes absents ni dinàmics pendents. Els límits privats PACK/UC130 són correctes. Les rutes/selectors passen 25 comprovacions, les declaracions SIF 55 i els helpers WEB 21.

**El gate del paquet WEB complet continua retornant error deliberadament:** només resta la referència AJAX `ajax/enviarLlistaEspera.php`. No existeix al codi canònic; la còpia legacy enviava SMTP per GET sense CSRF. No es promociona per forçar un PASS. La UC115 està ajornada i no bloqueja els pagaments ordinaris; el tractament dels formularis s’ha preguntat a la responsable (desactivar-los mantenint la pausa, o preparar només contacte segur). Fins a resposta no es canvien aquests formularis, no s’implementa la llista d’espera i no es declara el paquet complet.

Resultats i límits: [JSON actual](../../05-proves-i-evidencies/UC-130/2026-10-25-pay-bootstrap-repair-results.json). Els PASS històrics del dossier 20 es conserven com a fotografia del seu arbre.

**SUPERADA PARCIALMENT** la limitació anterior de 100 fonts absents i outbox omès a les proves pels resultats verificats d'aquest increment; es conserva l'inventari històric. Completar codi i comprovar un paquet no activa el hosting. No merge, DDL/grants operatius, flags, FTP, SMTP, banc, AEAT ni desplegament.

[Decisió tècnica -07](../../../00-control/01-governanca/DEC-UC130-PAQUET-MIGRACIONS-2026-10-25-07.md).
