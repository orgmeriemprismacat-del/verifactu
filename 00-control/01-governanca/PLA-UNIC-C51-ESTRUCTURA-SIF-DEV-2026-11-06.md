# C51 — Un sol procediment de migració estructural per a `sif_dev`

**Data:** 06/11/2026 · **Destí:** `sif_dev` de PAY-DEV, UUID `3d870c36-e324-11e4-9158-002590e1d9aa`. **PR:** #1606 (draft sobre #1410). **Issue:** #1604.

**Objectiu operatiu expressat per la responsable:** deixar l'estructura del SIF coherent amb totes les migracions canòniques (taules, columnes, tipus, índexs, FK, CHECK i triggers) i executar-ne el procés d'aplicació **d'un sol cop operatiu**, sense crear noves bases de dades ni treballar amb una successió indefinida de paquets vN.

## Estat real confirmat

- El C51 conté **149 fitxers SQL de migració canònics** i **1 seed separat no autoritzat** per a aquest procés.
- Les primeres **58 fonts** ja constaven al ledger.
- La **19 col·lacions DEFAULT** de taula a `sif_dev` es van corregir i verificar separadament (zero conversió de columnes).
- El CHECK `usoc_lifecycle_execution.chk_usoc_lifecycle_operation` estava físicament final però el successor no apareixia al ledger: la v10 va completar **una reconciliació de ledger** i el servidor reporta **59 migracions registrades** (0 DDL, 1 INSERT al ledger).
- **90 migracions de fitxer encara pendents al ledger**: les 89 de les posicions 2–90 del pla original i la #91 de convivència de factures històriques.
- El preflight original **prefix90** va passar amb v8 en lectura abans de registrar USOC; la v11 **prefix14** va passar després de registrar USOC, amb **13 pendents** dins del sublot i **77 fora**.
- El programa `c51-prefix14-v12-apply.php` s'ha arxivat per traçabilitat a `scripts/migration/c51-comvive/`; **no hi ha rebut de la seva execució**. No considerar-lo una migració completa ni executar-lo per inèrcia.
- La responsable declara disposar de backup actual de `sif_dev` i rebutja crear una nova base de dades. **La restauració de la còpia no està acreditada**, ni hi ha prova real E2E de l'execució dels 90 DDL/DML.
- El pla original de 91 incloïa **33 revisions especials** i **22 fonts marcades com a prohibides per aplicació directa en aquella tasca**. Les adaptacions canòniques i decisions posteriors qualifiquen algunes excepcions; això **no constitueix permís automàtic per saltar els guards ni per executar 91 SQL crus**.

## Procediment únic desitjat (un sol procés, internament 90 + 1)

1. **Preflight global immediat, una vegada:** després del ledger 59, invocar `MigrationRunner::planStructurePrefix(limit=90)` amb els fonts i manifest exactes. Verificar 58 originals + 1 successor, 89 pendents al prefix i 1 fora; SHA de codi, SQL, sessió i destí; validar triggers/CHECK/columnes i totes les dependències. No crear cap taula ni escriure al ledger en aquesta fase.
2. **Permís per aquell pla físic:** generar la proposta `StructureDevTransitionAuthority` sobre aquest resultat fresc. Registrar autorització específica vinculada al SHA del pla revisat, les cinc excepcions de triggers i tres CHECK ja acordades, i els efectes tècnics exactes. La confirmació general de tenir backup no substitueix el permís `APPROVED` vinculat al resultat. No generar permisos ficticis o aprovar un pla encara no conegut.
3. **Una invocació operativa de migració:** desactivar escriptors afectats i executar el **runner canònic**, `MigrationRunner::migrateStructurePrefix(limit=90)`, amb bloqueig MySQL, llista immutable, SHA, comprovació per font, postflight i anotació al ledger només després de cada postcondició. La migració USOC #1, ja registrada, s'omet; les altres 89 s'apliquen dins **la mateixa invocació** amb punts de control interns.
4. **Pas final dins el mateix procediment, condicionat a èxit del prefix90:** executar el guard i `MigrationRunner::migrateHistoricalCoexistenceHoldMigration` per la font #91, amb el seu binding físic revisat després del prefix. No executar-la si els 90 no han passat.
5. **Certificació final independent:** comprovar `sif_schema_migration` amb **149/149 noms i SHA exactes**, 0 migracions pendents, (90/90) postcondicions de `planStructurePrefix` (totes `already_registered=true`, `remaining_selected_count=0`), postcondicions del guard #91, i comparar les definicions físiques de taules, columnes, índexs, FK, CHECK i triggers pels guards canònics. Generar **un rebut final** amb objectes verificats, desviacions, hash del paquet i marcadors de fallada.
6. **Si falla qualsevol DDL:** aturar l'operació, deixar el registre real dels passos completats i el report amb l'últim checkpoint, sense reintentar a cegues ni marcar èxit. MySQL DDL fa commits implícits; **una sola invocació no és una transacció atòmica**. Reprendre només a través del runner i d'un nou preflight físic que qualifiqui els objectes parcials.

**Èxit únic i mesurable:** `COMPLETE_149_149_PHYSICAL_POSTFLIGHT_VERIFIED` únicament si s'han verificat totes les condicions anteriors. Cap frase «estructura garantida» abans d'aquest rebut.

## Restriccions de procés

- **No** executar el ZIP de 149 SQL directament, no `DROP TABLE`, no `TRUNCATE`, no tornar a executar col·lacions, no afegir files al ledger manualment, no executar seeds, no migrar PRE/PROD, no relaxar FK ni guards.
- Cap nova base de dades requerida per als preflights o per l'aplicació a `sif_dev`; aquest acord **no converteix un procediment amb DDL irreversible en segur o atòmic**.
- La PR #1606 encara és **esborrany** i no està integrada a `main`. L'estat del runtime del paquet C51 complet no s'ha recertificat; els paquets reduïts v6–v10 no són el lliurament privat complet immutable.
- L'execució per Comvive requereix una operadora, ja que l'assistent **no té connexió de MySQL amb permisos d'escriptura**. Per reduir passos manuals, l'orquestrador hauria de generar un sol informe en lloc de diversos fitxers cron vN.

## Decisions de continuació

- Abandonar la recomanació de fer **13 migracions amb v12** com a via principal. No hi ha evidència que s'hagi executat.
- El pròxim lliurament operatiu ha de ser un **orquestrador únic limitat al SIF-DEV**: preflight global, aprovació del pla, execució 90+1 i postflight, reutilitzant classes C51; no una nova col·lecció de migradors.
- No presentar-lo com a construït o provat en el servidor fins que existeixi el fitxer únic, passi tests de sintaxi/contractes i hi hagi rebut real. Aquest document descriu el contracte, **no és un script executable**.

## Prototip unificat creat al mateix torn (PRELIMINAR, no executat)

El lliurament provisional `C51-migracio-estructura-unificada-PRELIMINAR.zip`, SHA256 `a7b87d1d7fbfef7737edc786f2ace9ed7aa72a4db40263189f9344cef8b062d5`, conté `c51-estructura-sif-unificada.php` (SHA `8763b165b38d7e5ee009cd242f9550e4419abdb829754028db4693c82fe9ce87`) i instruccions.

**Una sola implementació amb dues fases, no múltiples cron vN:** si no hi ha cap permís aprovat, fa únicament el preflight global `planStructurePrefix(limit=90)` i escriu el review més un template `PENDING`. Només si existeix un permís extern `APPROVED` exactament vinculat a aquest review, verificat per `StructureDevTransitionAuthority::approved`, permet **una única invocació d'aplicació** del prefix90 i la font91, amb lock, punts de control i postflight de 149/149. Cap aprovat automàtic, cap SQL DDL manual, cap seed ni base de dades nova. L'eina no altera el marcador de v12.

**Validació realitzada només en local:** `php -l` OK; tests pures PASS de 89 pendents, prefix90 complet, #91 aplicada, 149 noms/hash i política d'aprovació; smoke amb staging absent PASS (falla sense DB ni marcador); CRC del ZIP correcte. **No hi ha cap E2E en MySQL Comvive ni test de temps d'execució real**. La fase d'aplicació roman NO-GO fins a revisió del pla físic actual i permís extern. Aquesta eina no s'ha desplegat ni executat a `sif_dev`.

Aquesta secció actualitza la declaració prèvia de «proper lliurament»: el fitxer de prototip **ja existeix**, però **no és encara un procediment d'aplicació qualificat**. No confondre preparació de codi amb migració real.
