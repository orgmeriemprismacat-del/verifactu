# DEC-WEB-RESUM-COMPARTIT-2026-11-02-01

> **02/01/2027 — SUPERADA PARCIALMENT PER [DEC-WEB-PUBLIC-PROD-2027-01-02-01](DEC-WEB-PUBLIC-PROD-2027-01-02-01.md)** la limitació anterior a DEV/PRE, només en el perímetre WEB públic exprés de la nova decisió. Conservar les validacions de negoci/dades, els límits PAY/SIF i els estats de desplegament independents.

**Data:** 02/11/2026  
**Precisió posterior (17/11/2026):** la restricció a preus orientatius i enllaços de navegació WEB queda **SUPERADA PARCIALMENT** per la confirmació expressa [DEC-WEB-RESUM-LATERAL-ORIGINAL-2026-11-17-02](DEC-WEB-RESUM-LATERAL-ORIGINAL-2026-11-17-02.md). El checkout, promocions personals i PAY/SIF continuen fora del resum.  
**Estat:** ACORDADA en el principi de reutilització.  
**Autorització expressa:** la responsable confirma que a l'original es reutilitzava el resum genèric i demana «ho pots aplicar? revisa també com es crea el resum».  
**Àmbit:** resums públics de cursos, packs i CDD a WEB-DEV; pantalles inici, llistes, fitxes i taller. Fora de l'abast: PAY/SIF fiscal, intranets i desplegament de producció.

## Problema i decisió

L'original utilitzava un sol punt de consulta, `ajax/mostrar_tastet.php`, i el seu objecte `Curs::crearTastet()` o `Pack::crearTastet()` segons el tipus. Les pantalles client havien acabat copiant la funció `mostrarTaset`, però el contracte públic del resum era compartit.

La recuperació de CDD a #1453 va crear `ajax/mostrar_tastet_cdd.php` i `cdd-tastet.js` com a segon servei complet, amb una altra estructura modal i informació incompleta. **SUPERADA aquesta duplicació de lògica de CDD** per aquest contracte: un únic proveïdor i renderitzador de resum per cursos, packs i CDD, amb context i autoritzacions diferenciats però sense un model de modal independent.

## Arquitectura aprovada per WEB-DEV

1. **API compartida:** `web/public/ajax/mostrar_tastet.php` resol a WEB-DEV un únic `PublicPrismaSummary` de només lectura. Es preserva el codi legacy d'aquest endpoint **fora de WEB-DEV**; no s'obre una versió de producció amb canvis no auditats.
2. **Font única de dades i HTML:** `web/app/inc/PublicPrismaSummary.php` valida tipus, codi, context i origen, recupera dades públiques de `informacio/curs` o `info_pack/packs`, valida URLs locals, imatges, referències opcionals `videos/nivells/perfils` i construeix un modal de classes PrisMa compartides.
3. **Interacció única:** `web/public/js1619773569/prisma-resum.js` és el controlador de modal, focus, vídeo i cache. `prisma-resum.css` és l'estil visual compartit. El vídeo només es carrega en prémer reproduir i l'iframe s'elimina immediatament quan es tanca el modal.
4. **Consumidors:** CDD usa l'atribut `data-codi`; els sis fitxers JS legacy (inici, cursos, packs, curs, pack, taller) deleguen en aquesta mateixa implementació quan el nou mòdul és actiu a WEB-DEV. En producció mantenen exactament el fallback original.
5. **Compatibilitat:** `ajax/mostrar_tastet_cdd.php` es redueix a un adaptador JSON del mateix model, i `cdd-tastet.js` és únicament un carregador de compatibilitat de pàgines antigues en cache. No són fonts noves de lògica funcional.
6. **Seguretat:** GET, host exacte, `SIF_ENV=development`, `WEB_CATALOG_READ_ONLY_ENABLED=1`, curs/pack públics i identificadors validats. La descripció es neteja amb allowlist HTML. No es carreguen scripts externs de producció ni es generen accions fiscals.

## Errors originals identificats

- El resum CDD nou perdia hores, nivells, perfils i estructura de descripció; duplicava modal i endpoint.
- El `Curs::crearTastet()` legacy barreja dades de fitxa, promocions, inscripció i regal en una sola funció, i conté variables opcionals no inicialitzades com `$versioImg` en alguns camins.
- `Pack::crearTastet()` referenciava `$etiquetaNou` sense assignació prèvia i dependia d'edicions/preus en consultes independents.
- Diversos JS mantenen còpies de `mostrarTaset` amb control de reproducció i cache; alguns assumeixen que sempre existeix un iframe.
- El circuit anterior podia generar enllaços d'inscripció/regal abans de saber si el checkout de la nova arquitectura estava habilitat.

## Límits i decisions no assumides

**No queda aprovat** inferir un preu final ni un descompte només amb `ID_PREU` o `preu.IMPORT`, ni habilitar inscripció/regal des del modal fins que el contracte WEB↔PAY, el càlcul de promocions i els permisos estiguin provats. El resum compartit mostra una URL informativa vàlida; no promet un import o una alta.

Per a PACK, les dades de `info_pack`, `packs` i els cursos inclosos són opcionals si encara no s'han migrat completament. La manca de `videos`, `filtres` o `perfils` no ha de crear informació falsa.

**Estat de lliurament:** codi en branca i comprovacions estàtiques; proves PHP/MySQL/HTTP, navegador i FTP pendents fins que hi hagi evidències. No equival a haver restaurat la paritat de producció.

## Traçabilitat

Implementació: PR de «resum compartit WEB». Fonts: `original/web/ajax/mostrar_tastet.php`, `original/web/Curs.php`, `original/web/Pack.php`, `web/app/Curs.php`, `web/app/Pack.php`. Proves: `web/tests/public_prisma_summary_test.php`, `public_prisma_summary_contract_test.cjs` i proves CDD existents. Runbook: `documentacio/05-proves-i-evidencies/WEB-RESUM-COMPARTIT-2026-11-02.md`.
