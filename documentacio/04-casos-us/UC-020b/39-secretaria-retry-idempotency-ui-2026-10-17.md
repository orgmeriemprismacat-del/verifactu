# UC-020b — Reintent segur de Secretaria després d'una resposta incerta (17/10/2026)

**Propietat:** PR #973, en esborrany i sense integració a `main`. **Revisió de referència:** main@74d5f2ea64072ec1107b63f2e8102d63ad8cd1dc. **Regles:** DEC-GOV-2026-10-11-01; DEC-UC020-FALLBACK-2026-10-16-01. No s'aprova cap dret nou ni es modifica una decisió fiscal.

## Defecte reproduït al recorregut executable

La pàgina privada `intranet/validar-descomptes-sensibles.php` ja exigeix document descarregat, hash concordant i revisió explícita abans de `resolve`, però després d'un timeout/409:

- `preview` invocava `reset()`, que eliminava el `resolveRequestId` ja utilitzat. Un nou intent sobre la mateixa decisió podia crear **una altra clau de negoci** en lloc de reutilitzar la petició original.
- Canviar `APPROVED` per `REJECTED` podia reutilitzar la **mateixa clau** amb un payload contradictori.
- Modificar el cas o intentar adjuntar una altra prova podia esborrar el context de l'intent incert, sense confirmar si SIF havia enregistrat la decisió.

Això no prova corrupció del servidor: el SIF ha de denegar els conflictes. Però la pantalla no preservava el contracte d'idempotència exigible per al reintent segur.

## Correcció publicada

`intranet/validar-descomptes-sensibles.php`: blob Git **6a70d18aa6e40f3018e3c577603039ba0a29e71d** (anterior 031c2470e911afa5647f8a9693b7421ba42f1c92).

- `resolveIntent` vincula el `resolveRequestId` al trio **UUID expedient + hash del document verificat + decisió explícita**.
- La relectura/descàrrega de la mateixa prova després d'una resposta incerta **preserva la clau**, que només es reutilitza si l'intent és idèntic.
- Una decisió modificada obliga a revisar el document de nou; un intent contradictori és bloquejat localment sense HTTP i amb instrucció de reconciliació.
- Un document nou o un altre expedient no s'envien des de la mateixa sessió mentre una decisió anterior sigui incerta. Un canvi temporal de camp UUID no esborra la clau original.
- Després d'una confirmació SIF positiva, `reset()` restaura l'estat inicial i elimina l'intent. Aquesta protecció UI **complementa**, no substitueix, els permisos, bloquejos i registres d'idempotència del SIF.

**SUPERADA PARCIALMENT:** la instrucció dels dossiers previs que el navegador només havia de repetir el mateix requestId sense concretar si aquest es conservava en reconsultar el document. La regla actual és vinculació exacta de la *mateixa operació de negoci* abans de reintentar.

## Prova real de JavaScript, sense cap servei extern

Runner nou: `intranet/tests/uc020b-secretaria-resolution-idempotency.test.cjs`, blob Git **63a72d0689ed3d9c23e4b7726201d545411a948c**.

- **Node 22.16.0; 18 PASS / 0 FAIL**, repetits quatre cops. `node --check` PASS.
- El banc executa, amb `vm`, el **JavaScript inline literal** de la pàgina PHP publicada: **9.509 caràcters**, FNV-1a32 **32dbe3ac**, SHA-256 de bytes UTF-8 **22f04a58ab9ae800de2525ce0640bf4e0a34d655e66e303b6fe600be1686cb8a**. Empremta i llargada comparades amb l'extracte de GitHub.
- DOM, `fetch`, `FormData`, `crypto.subtle.digest` i el document PDF són **simulats**. Cobreix primer intent incert, relectura + mateix requestId, denegació d'intent contrari, bloqueig de nova evidència/cas, preservació en canvi temporal d'UUID i decisió modificada abans de la primera crida.
- S'ha corregit el banc de proves per esperar l'estat real de finalització de la UI, no un nombre fix de ticks després de WebCrypto. La suite s'ha executat quatre vegades sobre els fitxers exactes, sense falsos PASS.

**NO EXECUTAT:** PHP complet de la pantalla amb sessions reals, HTTP/HMAC amb PAY, BD WEB i SIF, custòdia privada UC-116, SMTP, Redsys, AEAT, navegadors reals, E2E DEV/PRE i suite global de 34 runners.

## Dependències i no-go

El codi de la UI i el runner són propietat #973. No s'han tocat #972 (custòdia) ni #996 (payment fence) ni altres PR que encara són esborrany. No s'ha alterat `original/` o `codi-drive/`. Una resposta desconeguda després d'enviar una decisió **no** és una denegació definitiva que activi un altre descompte ni un permís de cobrament.

**Estat:** implementat i provat al banc de DOM simulat a la branca; **UC-020b continua PARCIAL / NO-GO** sense merge, flags, migracions, FTP ni desplegament.
