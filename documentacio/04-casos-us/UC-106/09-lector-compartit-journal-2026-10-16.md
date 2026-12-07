# UC-106/09 · Lector compartit de recuperació consolidat

**Main revisat:** `ac7ca979e6e9019bf425f60054038c9f60a8b6d4`. Base d'aquest delta #998 `e828ec241dec1dd746ed9db7d4aa3e47e6e3d00c`; preservats els canvis d'accés/navegació concurrents posteriors a `15ecf726...`. Els blobs de lector i runner revalidats eren idèntics a la versió anterior.

S'adopta **el mateix lector exacte del front propietari #993**, reutilitzat també a #1001; cap tercera implementació divergent. Manté el rellotge opcional de #998, NULL històric, fallback estricte per termini buit/invàlid i notificació RECEIVED. Incorpora identitat literal sense trim, canal USOC_ALUMNE ja creat pel checkout i projecció de quarantena/conflictes del journal. USOC_ENTITAT queda exclosa. No toca matrícula ni crea intencions, pagaments, factures o correus.

El runner existent s'adapta per declarar DS_ORDER dins la fila retornada pel PDO (la consulta SQL real sempre el retorna), permetre la nova SELECT mínima del journal i comptar-la. No s'ha relaxat la barrera SELECT-only, ni substituït la classe del servei. **81/81 PASS PHP 8.3.6**, inclosos tres fusos i rellotge fix/intern. El candidat compartit passa a més el probe #993 de 36 casos (quarantena, conflictes, KO coherent) i 50 casos CURS/USOC. UC-112: 175×3=525 PASS; UC-063:124×3=372 PASS, amb casos repetits; no sumar-los com E2E diferents.

[Dossier propietari #993](https://github.com/orgmeriemprismacat-del/verifactu/blob/audit/uc063-status-recovery-20261016/documentacio/04-casos-us/UC-063/20-lector-unic-journal-resolt-2026-10-16.md) · [Recorregut UC-112](https://github.com/orgmeriemprismacat-del/verifactu/blob/feat/uc112-verified-course-renewal-20261016/documentacio/04-casos-us/UC-112/26-lector-unic-journal-signat-2026-10-16.md).

**SUPERADA PER aquest annex** únicament la versió independent anterior del lector CURS i la manca de quarantena del journal. Codi de portal/secretaria/patches, permisos, AP/USOC i altres fronts no modificats. No README UC-063 (#955), ni una altra variant runtime.

**NO EXECUTAT:** MySQL, concurrència, banc/HTTP/E2E, worker complet, PDF/SMTP/AEAT i hosting. Es preserva l'ajornament d'entorn. IMPLEMENTAT/PROVAT offline en branques coordinades, no main. UC-106 global manté els pendents propis. Sense merge, migració, DDL, flags, FTP ni desplegament.
