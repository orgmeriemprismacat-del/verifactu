# Consolidació de desenvolupament WEB → PAY/SIF → factures — 28/10/2026

**Tall de lectura de main:** `98f7cb5d67895cb9eba1eaa4fa39c513dea09a91`.
**Origen:** encàrrec de la responsable de completar primer el codi i els consumidors, revisar després les migracions, i reservar l'acceptació/QA conjunta fins al final.

## Criteri vigent (no és una nova regla fiscal ni un canvi de funcionalitat)

La decisió [DEC-GOV-UC-DEV-2026-10-16-01](../01-governanca/DEC-GOV-UC-DEV-2026-10-16-01.md)
separa els pendents de **desenvolupament** dels de **proves i entorn**. S'avalua
l'arquitectura executable, productors/consumidors, persistència, transaccions,
errors, recuperació i dependències integrades. Les proves MySQL/HTTP/Redsys/AEAT
ajornades no són un defecte de codi; l'existència d'una PR, fitxa o classe tampoc
acredita que un recorregut de desenvolupament sigui complet.

## Correcció transversal implementada en aquesta branca

- `sif/config/pay-domain-deployment.json` inclou 19 fitxers PHP reals que
  faltaven al package builder: 18 de devolució/UC028 i
  `src/Service/InvoiceQueryReadinessInspector.php` d'UC007.
- `sif/tests/release-runtime-inventory-no-db.cjs`: gate de només codi
  que exigeix cobertura de tot PHP de `sif/src`, `sif/public/api` i
  migracions `sif/database/migrations/*.sql`, sense accedir a BD.
- `scripts/audit-web-pay-sif-migration-catalog.cjs`: catàleg de només
  lectura amb SHA-256 dels SQL WEB/SIF/INTRA, excloent-ne l'aplicació.

Comparació GitHub del tall esmentat: arbre recursiu sense truncament;
**1.108 PHP/SQL crítics** i **0 absències** després de completar la composició
del manifest (base + overlays UC091 i UC053). Aquesta és una comprovació de
presència/procedència; no és una execució del package builder o PHP.

**Integració:** pendent de merge d'aquesta PR. No equiparar aquest lot acotat
amb el tancament de tots els fluxos fiscals i bancaris.

## Recorrents i responsables

| Àmbit | Codi verificat a main | Pendents estrictes de desenvolupament |
| --- | --- | --- |
| CURS → Redsys → factura | UC014 checkout, intent, callback signat, worker i emissor fiscal; assignació a F1 prèvia en els casos ordinaris | Variants especials de factura prèvia (AP/USOC) rebutjades explícitament per `RedsysCoursePaymentIntentService`; revisar la regla pròpia abans d'ampliar-la |
| PACK/GRUP | UC015, UC016, UC088, UC091 i UC118 integrades selectivament | No absorbir els deltes de PR històriques sense contrastar els blobs i els consumidors |
| Manual, repartiment i notificacions | UC002/023/047/058 tenen serveis compartits integrats a #1331, apart de #946; el codi dels dos endpoints roman darrere un `503` incondicional | `Passar pagaments`/UC1233 té l'abast d'operador, UI i relació bancària pendent de consolidació; no retirar `503` per satisfer un gate documental |
| Devolució i consulta | UC028 #1390 i UC007 #1395 integrades amb SHA; el runtime no era complet al manifest | Cobertura de fitxers corregida en aquesta branca; altres variants mantenen propietaris propis |
| Descompte posterior | Polítiques/journal de UC090 en #1295 OPEN/DRAFT | L'issue #1308 confirma P0-A..E: productor de concessió, guards consumits, pagador/fons N:M, resolució fiscal, elecció i execució econòmica |
| Fiscal/AEAT | UC005, UC030, UC031, UC035, UC054, UC077, UC080 tenen integracions recents | No recuperar massivament PR antigues #945/#1296/#1316; composició selectiva i decisions fiscals vigents |

## Catàleg SQL i ordre de revisió (NO APLICAR)

**119 migracions SIF** a `sif/database/migrations/`. La classe
`MigrationRunner` ordena pel **nom complet** del fitxer i controla el
registre `sif_schema_migration` amb SHA-256. Les coincidències del prefix
data/sequència són compatibles amb noms complets diferents; **no renomenar
migracions ja aplicades** ni saltar-se l'historial. El manifest PAY inclou
els 119 SQL SIF.

**26 migracions WEB** versionades però fora del `MigrationRunner` SIF.
La font `2026_10_17_uc106_verified_campus_binding.sql` és un antecedent
**SUPERAT**: el SQL executable està completament comentat, no és una taula
a crear. L'ordre comercial rellevant inclou `usoc_enrollment_contract_quote`
abans de `usoc_financing_discount_tariff` i `course_enrollment_temporal_snapshot`
abans de `course_enrollment_temporal_immutability`.
Cada script requereix revisió contra la BD WEB seleccionada, no una execució
automàtica per nom.

**4 migracions INTRANET** versionades. Les dues
`2026_10_11_000003_add_notificacions_and_recipients_dev.sql` i
`2026_10_11_000003_add_notifications_greenfield.sql` són
**alternatives per a estats inicials diferents**, mai un batch per defecte.
Tres fitxers són específics d'`intra_dev` i contenen `USE intra_dev`:
no són scripts genèrics vàlids per a `intra_pre`.

La revisió de SQL físic, FKs, índexs, col·lisions de dades i prerequisits
dels esquemes es farà com a **fase de migracions després del codi**.
Aquest inventari és estàtic i no prova compatibilitat MySQL.

## Ordre de continuació acordat

1. Tancar els pendents reals de productors/consumidors de codi i portar només
   deltes nets a main: primer UC090 #1308 i el recorregut manual de #1233
   segons el propietari autoritzat; no duplicar UCs ja integrades.
2. Revisar totes les migracions SIF, WEB i INTRANET sobre el codi definitivament
   integrat, resoldre conflictes de definicions i preparar una seqüència
   documentada sense executar DDL ni alterar fitxers registrats.
3. **Després**, les suites compartides, MySQL8, HTTP, Redsys TEST, PDF/QR,
   AEAT TEST, recuperació i desplegament. Els tests ajornats romanen com a
   acceptació separada, no com a excusa per deixar codi sense acabar.

**No inclòs en aquest lot:** canvis de factures, CHARGE, rectificacions,
reemborsaments, secrets, FTP, flags, DB real, correus o AEAT.
