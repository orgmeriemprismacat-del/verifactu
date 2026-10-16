# UC-055 · Generar, reintentar i custodiar documents fiscals

**Vigència:** auditoria acotada el 15/10/2026 sobre `main@6f72def5b5b638e0582733a174190da7717bd9c6`. La consolidació de bytes buits és **EN BRANCA**, no a `main`, i la UC continua **PARCIAL / NO-GO d'entorn**.

- [Auditoria de codi, recorregut, comparació original/codi-drive, decisions i proves](00-auditoria-consolidacio-2026-10-15.md).
- Fitxa funcional històrica: [uc-055.md](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-055.md).
- UML històric revalidat selectivament: [uc-055-custodiar-reintentar-documents.md](../../../documentacio-pendent-validacio/07-uml-integrat/uc-055-custodiar-reintentar-documents.md).
- Decisions vigents: [cua PDF transversal](../../../00-control/01-governanca/DECISIO-PDF-EMISSIO-TRANSVERSAL-2026-10-12.md), [recuperació immutable](../../../00-control/01-governanca/DECISIO-RECUPERACIO-PDF-IMMUTABLE-2026-10-12.md), [lectura real del QR final](../../../00-control/01-governanca/DEC-PDF-QR-FINAL-2026-10-12.md).

L'històric es conserva. Les seves etiquetes de disseny que afirmaven que el worker, el renderer o la descàrrega no existien estan **SUPERADES PER** la inspecció dels components integrats a main; els gates de MySQL/hosting i els circuits XML/QR continuen pendents de verificació.

## Revisió del 16/10/2026

Vegeu **§6 del dossier** per la revalidació contra `main@16e9b300680c1b1f8705ab7a26aabe5f6165d6f8`, la reproducció local sobre blobs idèntics (**10/10 PASS** de la protecció de bytes buits; **FAIL esperat** amb el blob antic), l'estat real de CI (jobs sense passos acreditats), i l'evidència **E2E local sintètica del 14/10** ja present a main, datada al commit `c2d4ecb45e1ccb792bfec2708a0505dce76b59ba`. Aquesta última evidència no acredita l'estat del hosting ni substitueix una execució al SHA actual.

**Estat invariable:** codi corregit només a la #921; dependència de lectura #876 sense fusionar. UC-055 **PARCIAL / NO-GO**, sense merge, publicació web ni canvis d'entorn.

## Protecció SQL addicional — revisió 16/10/2026

El [dossier d'auditoria, §7](00-auditoria-consolidacio-2026-10-15.md) documenta una segona correcció **en la mateixa PR #921**: evitar un fals `READY` de metadades quan `PDO::prepare`/`execute` retornen `false`, o quan l'ID insertat és fals/zero. Els quatre errors s'han contrastat amb el blob anterior, i el runner aïllat passa **14/14** amb el nou codi (9 entrades buides, 1 positiva, 4 negatives SQL/ID). No és una prova MySQL real ni substitueix la verificació d'entorn.

La dependència **#876/UC-080** continua oberta i sense duplicació; el resultat del cas és **PARCIAL / NO-GO** fins validació de CI, integració i gates d'entorn.
