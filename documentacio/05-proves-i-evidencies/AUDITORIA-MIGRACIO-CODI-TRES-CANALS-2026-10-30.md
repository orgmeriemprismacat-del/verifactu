# Auditoria independent de migració de codi — WEB, PAY/SIF, INTRA

**Data:** 30/10/2026 · **Estat:** AUDITAT PARCIALMENT / **NO-GO PER DESPLEGAMENT O ACTIVACIÓ**.  
**Font canònica del codi revisat:** `main@bb95be488c51ab96be01252af434f083fad696b6`.  
**Branca de lliurament auditada:** PR #1426 `6db418e440a265dfc0ea1a9a6b967e45c6f9e7ef` (punt d'inici abans d'aquesta acta).  
**Dependències concurrents verificades:** #1409 `805332ee25cb7622699084e85204a7bc1dbaeedb`; #1424 `6750e81a82f685ce0ec5c3de678beb3e664a5cb2`; #1410 `76061595d66387fed6041427ac7b5bb67ebd7620`; UC011/#870 continua en DRAFT i el seu HEAD pot avançar.  
**Fonts consultades:** AGENTS.md, registre/protocol de decisions, DEC-REL-THREE-CHANNEL-DISCOUNTS, manifestos, arbre Git versionat, codi dels endpoints WEB i SIF, codi de sessió/validació INTRA, generadors/verificadors i descripcions de les PR. **No** s'ha executat un ZIP real ni el codi al hosting.

## Resultat per canal

| Àmbit | Evidència positiva | Límit o incidència | Estat |
|---|---|---|---|
| SIF/PAY — nucli `src/`, `public/api/`, `database/migrations/` | 1.275 blobs reals contrastats amb inventaris: 1.109 declarats incloent les extensions UC053/UC091 i 166 UC090 exclosos de forma exacta; 0 rutes sense classificar en aquest subconjunt | No cobreix execució d'API, esquemes, workers, configuració remota ni tot `public/` i `scripts/` com a proves d'integració | INVENTARI COHERENT, EXECUCIÓ NO PROVADA |
| WEB — arrel PHP | 144 PHP reals: 137 declarats al paquet; set `Uc108*` no declarats | Exigir evidència que no hi ha consumidor desplegat que depengui dels set fitxers, o ampliar manifest/revisió funcional; no interpretar absència com a cobertura completa | REVISIÓ |
| WEB — GRUP | Fitxers del front i JS estan al manifest WEB; `enviaDades_DescompteGrup.php` exigeix POST i token CSRF | **Defecte de privadesa confirmat:** tres AJAX previs fan GET amb nom, cognoms, DNI, telèfon, email, adreça, CP; el JS els envia en query string. Sessió mutada en aquests GET. Vegeu apartat següent | **NO-GO** |
| WEB — callbacks V1 | CURS/REGAL bloquejats específicament per DEV a WEB i PAY; GRUP/TALLER inspeccionats i dissenyats com a arxiu de notificació signada sense factura ni cobrament automàtic | Cal provar realment Apache, resposta Redsys i custòdia/recuperació | PROVA HTTP PENDENT |
| INTRA — validació | Manifest dels 35 PHP/JS i les 8 dependències externes WEB/SIF existents i incloses; els fitxers tenen controls de rol, sessió i flags DEV | **Només overlay**, no shell ni login complet. Cal contrastar l'existent al servidor. `inc/comprovarSessio.php` adverteix expressament que l'IV del contenidor legacy no està autenticat | NO-GO HOST/PERMISOS |
| Paquets físics | Constructor de tres ZIP, SHA, checks de fitxers, split i verificació independent versionats a #1426 | No s'ha construït cap ZIP final dels ~3.000 fitxers reals; proves locals anteriors limitades a fixtures. No afirmem cap PASS d'integració en aquesta auditoria | NO CONSTRUÏT |
| Migració 4 BD (#1410) | Classificació 95 taules/903 camps; migrador/runner en branca pròpia | PR ara qualifica només prefix SIF 1–37, amb **51 fitxers pendents**; CHECKs no autoritzats als passos 38, 78, 80, 84–87, conciliacions pendents. No s'ha aplicat a DEV | **NO-GO** |
| UC011 (#870) | Implementació en branca propietària, separada del preparador de codi | Encara DRAFT; no s'han acreditat totes les suites, conciliació fiscal material o execució DEV | **NO-GO** |

## Defecte de privadesa concret: GET amb PII a GRUP

**Evidència de codi comprovada, no només descripció de PR:**

- `web/js1619773569/mostrarDescompteGrup.min.js`, `mostrarPagina()`, peticions a `/ajax/mostrar_formulari_inscripcions_grup.php`, `/ajax/mostrar_formulari_dades_contacte.php` i `/ajax/mostra_dades_curs_i_grup.php`: `method: "GET"` i camps `nom`, `cognoms`, `dni`, `telefon`, `email`, `adreca`, `cp`.
- Els tres PHP corresponents llegeixen `$_GET` i processen dades del formulari. En alguns passos es serialitza/muta la sessió.
- Els quatre fitxers anteriors consten al manifest de `web-dev/htdocs`; no és una ruta descartada. `Cache-Control: no-store` no impedeix que dades de la URL apareguin en logs, historial intermedi o telemetria.

**Acció bloquejant:** l'equip propietari UC118/UC091 ha de substituir el transport de PII per un contracte POST amb verificació de sessió, mateix origen i CSRF; mantenir compatibilitat del flux, idempotència, reintents, validacions i els seus tests. Revisar totes les peticions de GRUP del mateix JS, no només les tres identificades. Afegir prova negativa que falli si reapareixen camps personals en query strings. **No resoldre-ho desactivant la comprovació del preparador ni copiant fonts legacy.**

## Separació de fronteres

- `sif/` és PAY i únic creador/autoritat fiscal. `web/` conté el front i dades comercials de WEB, i `intranet/` l'administració autenticada. No traslladar `original/` o `codi-drive/` en bloc.
- El contrast de vuit fitxers externs INTRA→WEB/SIF es basa en fonts idèntiques al commit, no substitueix la comprovació de contractes HTTP, classes transitives, grants, esquema ni versions realment instal·lades.
- Els 166 fitxers UC090 són una **exclusió expressa** de la release de compra; no declarar UC090 operativa. El front de migració #1410 documenta, separadament, quatre accions fora de l'allowlist i un `ACTION_CODE VARCHAR(30)` insuficient per a una acció de 35 caràcters: requereixen resolució propietària.
- El paquet privat de PAY pot contenir scripts i 119 migracions SIF de revisió; packaging no els executa ni els converteix en migració de la PR #1410.
- L'overlay d'Intranet és deliberadament parcial: no convertir-lo en una Intranet completa ni donar per acreditat el login remot o l'ACL.
- La documentació/manifestos de routes preveuen 24 rutes WEB informatives de codi **OFF**, quatre transaccionals encara pendents i la GRUP revisada sense E2E. No marcar el WEB sencer com a plenament actiu.
- Falten la comprovació física del DocumentRoot WEB i Intranet, el diff remot de fitxers i secrets (sense revelar-los), la validació d'extensions PHP/Apache, la persistència real de session/token, les proves HMAC i els recorreguts E2E.

## Condicions mínimes d'acceptació

1. **Tancar P0 WEB/GRUP**: POST/CSRF de PII en totes les rutes revisades; proves negatives en navegador, logs sense PII a query strings, i regressions del flux.
2. Reconciliar els set `Uc108*` respecte dels consumidors inclosos; registrar si l'exclusió és deliberada i la prova que cap ruta publicada els invoca.
3. Revisar els HEAD actuals de #1410 i #870 en el moment del congelament; resoldre les dependències de codi, CHECK/DDL i dades requerides per als recorreguts autoritzats. No promoure ni executar SQL des del ZIP de codi.
4. Confirmar host/DocumentRoot WEB i INTRA, codi de login preexistent, ACL, HMAC i connexions d'entorn; banderes OFF per defecte i còpies de seguretat.
5. Construir **realment** els tres ZIPs en un checkout complet del mateix SHA; executar suites, doble construcció, verificadors independents, SHA de cada membre i re-verificació després d'extracció.
6. Després d'autorització expressa, instal·lar només el codi revisat a DEV i executar proves HTTP/DB/E2E amb dades sintètiques i Redsys TEST. Separar transferència de codi, DDL i activació.

**Decisió de QA: NO-GO per declarar la migració de codi correcta, completa o preparada per activar.** L'inventari SIF verificat no compensa el defecte de privadesa WEB ni les dependències materials pendents. Aquest document no canvia decisions fiscals ni autoritza accions remotes.


## Addenda — canvi autoritzat d'abast UC-090 (30/10/2026)

**RECTIFICA el criteri històric de la taula anterior, no els nombres de l'auditoria inicial.** La responsable confirma que UC-090 **ja no està exclosa**. Després de la reconciliació de la branca de #1426 amb `main@25d45eeb2ac412a3871e9df3c0c547c65ac31360`, els 166 fitxers UC090 ara **estan declarats per al paquet PAY**, en lloc de formar part d'una llista d'exclusió. Comparació estàtica dels 166 pins amb l'arbre Git: **166 coincideixen, 0 absències i 0 SHA diferents**. Els 22 endpoints públics són DEV-only/flag-gated i tenen autenticador intern al codi inspeccionat. Els 26 SQL s'inclouen **com a fitxers privats sense autorització d'aplicació**. [Decisió](../../00-control/01-governanca/DEC-REL-UC090-CODI-INCLOS-2026-10-30-01.md).

La correcció GRUP indicada com a feta per la responsable **encara no apareix** als tres endpoints i JS del HEAD `main@25d45...` o de la branca #1426 consultats durant l'auditoria. La release incorpora un gate estàtic de privadesa; mentre aquest gate continuï detectant GET amb PII, no es pot donar per construïble el paquet. Això no afirma que el canvi no existeixi en una altra PR o branca; exigeix composar-lo amb el SHA de la release.

L'estat global continua **NO-GO** per a desplegament/activació. La inclusió de 166 fonts en el manifest i la seva coincidència Git no substitueixen la construcció integral ni l'E2E del recorregut de compra.


## Actualització de l'auditoria: GRUP corregit i topologia Intranet reconciliada

**La descripció inicial de P0 GET/PII GRUP queda SUPERADA per a la candidata #1426**, no per a qualsevol main antic o host no verificat. Els tres AJAX de formulari i el JS s'han passat a POST amb CSRF de sessió, origen autoritzat i llista exacta de camps; el footer GRUP no envia el correu per GET. Evidència específica i límits: [WEB-GRUP-PREVIEW-PRIVADESA-2026-10-30](WEB-GRUP-PREVIEW-PRIVADESA-2026-10-30.md). La incidència general de newsletter no és tancada; continua [#1429](https://github.com/orgmeriemprismacat-del/verifactu/issues/1429).

**La topologia Intranet ha quedat confirmada i reconciliada** amb la PR #1430 fusionada a `main@f5a6c36573026dafb2991957c5b0c7aef90c75f9`: DEV `intranet-pre.prisma.cat/intranet-dev/`, PRE `/intranet-pre/`. S'han corregit dos paths UC116 absoluts de l'overlay, i els constructors/verificadors exigeixen l'URL pública coneguda sense inventar FTP root ni cookies verificades. Evidència: [INTRA-DEV-SHARED-HOST-OVERLAY-2026-10-30](INTRA-DEV-SHARED-HOST-OVERLAY-2026-10-30.md).

**Nota operacional:** la responsable ha pujat el SIF de `main` a PAY-DEV, sense SHA remot comprovat. No es tornarà a instal·lar en bloc; [delta i comprovacions pendents](../07-operacio-i-desplegaments/SIF-MAIN-PUJAT-PAY-DEV-RECONCILIACIO-2026-10-30.md). Resta NO-GO per a FTP addicional, activació, migracions SQL i E2E fins verificar el hosting, DB, sessions/rols, proves d'integració i ZIP real.


## Nova addenda d'entorn — dominis DEV/PRE separats (30/10/2026)

La responsable ha confirmat els dominis separats per igualar les URL d'arrel de producció. La política anterior de `intranet-pre.prisma.cat/intranet-dev/` i `/intranet-pre/` és **SUPERADA**. La PR [#1431](https://github.com/orgmeriemprismacat-del/verifactu/pull/1431) corregeix els retorns SIF, i la candidata de tres paquets #1426 consumeix el codi i revisa els manifestos INTRA. [Evidència revisada](INTRA-DEV-SEPARATE-ROOT-DOMAINS-2026-10-30.md). Els 166 fitxers UC090 continuen inclosos al manifest SIF amb SQL privats sense aplicar. NO-GO de desplegament, integració HTTP i migracions.
