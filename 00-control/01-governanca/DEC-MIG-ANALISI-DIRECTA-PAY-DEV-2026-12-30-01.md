# DEC-MIG-ANALISI-DIRECTA-PAY-DEV-2026-12-30-01 · Inventari i capacitat directes

**ACORDADA expressament per Meriem, 30/12/2026:** «adapta el planificador perquè analitzi les bases de dades directament des de PAY-DEV i calculi el temps de migració. integra-ho amb el main, sense activar cap flag ni migrar encara.» Continuació de DEC-MIG-LOTS-FTP-2026-12-30-01 i del pla 31/12. Es descarten els bolcats grans com a requisit per a l'inventari observacional i el clon DEV→PROD.

## Abast

- Cron PHP privat, sense arguments, acotat i reprensible, només DEV, amb un lector explícit de gestio i les tres connexions DEV existents. No es reutilitza cap escriptor productiu; si no hi ha lector o TLS CA quan correspon, aturada. No es creen ni canvien grants, secrets, flags, taules ni files. Els informes privats de fitxer són l'única persistència del procés. El GET del formulari autenticat només llegeix l'informe i conserva tots els controls previs.
- Reutilitzar el mapa de rutes de la v3, excloure intranet, params i rutes en revisió. Recórrer amb PK i lots limitats, comparar empremtes de camps llegats en les dues direccions i comptar cobertura SIF, ponts WEB, absències de fotografies i solapaments de referències. No qualificar una coincidència com a prova fiscal, una absència com a alta aprovada o una fila exclusiva de DEV com a prova. No publicar dades de persones, credencials o claus de fila.
- Comptar dates de matrícula/document des del 28/10 (no modificacions), inventariar les taules no mapejades, mostrar durades de lectura observades i estimacions condicionals (rang d'escenaris amb supòsits explícits). El model admet rendiments mesurats en clon i reserves/fixos; no executa escriptures per mesurar. Càrrega WEB PROD inicial des de gestio com a escenari, sense contaminació DEV; falta contrastar els destins i cobertura de producció. No donar GO ni certificar 23:59.
- No se substitueix el contrast de quatre fotografies de la v3 ni l'aprovació de proves. La comparació de dos estats presents sense una línia base amb registres no atribueix un canvi a octubre/desembre, ni determina baixes o modificacions independents. Una observació viva per lots no constitueix una fotografia transaccional, sobretot amb MyISAM.

## Evidència i estat

Documentat i implementat al mòdul `sif/private/migration/lots/analysis-*`; FTP i operació en el [runbook](../../sif/private/migration/lots/README.md#anàlisi-directa-de-pay-dev). Proves locals PHP 8.3 WASM, sintaxi i contractes de lectura/estimació; no s'han fet consultes MySQL reals ni s'ha executat el cron al hosting. Verificació i desplegament pendents. Sense impacte funcional INTRANET o canvi de canals; no es toca inventari funcional. No nova interpretació fiscal.
