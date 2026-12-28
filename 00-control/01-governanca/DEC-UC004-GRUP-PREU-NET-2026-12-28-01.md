# DEC-UC004-GRUP-PREU-NET-2026-12-28-01 · Compatibilitat del GRUP comercial net-only amb UC004 V7

Data: 28/12/2026. Abast: UC004 / FAC-009 / FAC-037 (demostració DEV del 29/12). Correcció de codi sol·licitada per Meriem, en mode transitori, cap flag activat. No altera cap regla fiscal ni el preu acceptat.

## Evidència i límits

- Log real aportat: `SIF_UC004_CONFLICT ref=fe23274491bd693a stage=CONFIRM code=UC004_CONFLICT_UNCLASSIFIED kind=Prisma\\Sif\\Exception\\SifException source=GroupInvoiceCommercialStager.php:728`.
- A la revisió desplegada, la línia 728 és la comprovació de l'operació comercial (font, moneda, brut, descompte, net i JSON de preu), no una prova de factura duplicada ni que el preu hagi canviat a WEB.
- Incompatibilitat reproduïble en codi: el constructor antic parteix d'A_PAGAR (prestació neta) amb gross=net i discount=0 si no hi ha àlies de preu original. El constructor enriquit per UC091 desglossa el brut i descompte acceptats. Ex. 3 × 70,00 − 39,00 = 171,00, mentre que l'operació net-only preexistent és 171,00 − 0,00. Les files concretes de sif_dev no s'han inspeccionat; no afirmar que aquesta sigui la discrepància exacta d'aquest IDPAG ni donar per resolt el circuit HTTP.
- Alternativa descartada: modificar o eliminar snapshots, canviar IDPAG o crear una segona operació, ometre guard, ajustar l'import net o assumir un cobrament. El registre original continua immutable.

## Implementació

- Només al circuit compartit actual en DEV transitori amb fence habilitat segons les condicions ja existents, el stager admet l'alternativa net-only si coincideix exactament la identitat, classificació, moneda EUR, prova d'exempció E1, net i fotografia net-only coneguda. El preu original ha de provenir del lector/enricher UC091 autenticat: àmbit complet, acceptació, regla i imports originals; coincidència exacta per participant, no només suma.
- La família prèvia ha de ser completa, un únic payer, mateixa quantitat de participants i productes, mateix responsable, NIF, document congelat, ID d'inscripció, edició, ordre, net per línia i procedència; es rebutgen membres absents o sobrants i un descompte històric diferent que no sigui la representació neta. No es creen files faltants sota aquesta excepció. No es reescriu cap dada comercial ni fiscal; es reutilitzen UUIDs i capacitats netes. El payload fiscal conserva el brut i el descompte originals de la tarifa acceptada. Cap relaxació de cobertura, TPV, FLOW, propietari V7, ALTA o idempotència.
- La previsualització executa la mateixa admissió comercial de GRUP, de lectura, sota la transacció SIF existent i la qualificació UC091; es repeteix abans de numerar i a la materialització. Els conflictes reals es classifiquen com COMMERCIAL_EVIDENCE amb `group_reason` fix al log: identitat, net, gross/discount, snapshot, membres, responsable, document, línia. No es registren imports, dades personals ni SQL.
- PRE/PROD i canals no qualificats mantenen la comparació estricta. PACK, CURS, USOC i casos heterogenis/històrics complexos no amplien abast. Sense DDL, secrets, grants nous, crons ni activació de flags.

## Verificació

PASS local: 17 regressions PHP/SQLite (lectures reals de les taules en memòria; adaptació de sintaxi FOR UPDATE només al test; sense MySQL ni operació fiscal real), 43 asserts propietari V7, 23 asserts presentació/correu, 31 Node/PHP↔JS, lint 5 fitxers. El test reprodueix els builders reals, verifica la reutilització sense escriptures i conserva 210−39=171, rebutja diferències de nets, gross històric no net-only, payer, línia/procedència, membres, acceptació i fence tancat. No simula una emissió, TPV, DEV, correu ni AEAT.
Pendent de desplegament i prova real: consultar abans la factura existent; desplegar només fitxers PAY indicats al runbook, recarregar el pas 4, verificar absència de cobertura duplicada i confirmar una única vegada només si està acreditat que no s'ha emès; comprovar F1 pendent, PDF, correu, WEB/SIF i cobrament posterior. Si persisteix el conflicte, correlacionar el nou `group_reason` i revisar les dades originals del GRUP. No reintentar sense comprovar estat fiscal.
