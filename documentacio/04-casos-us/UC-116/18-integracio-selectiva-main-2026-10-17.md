# UC-116 · Integració selectiva amb main (17/10/2026)

**Estat:** codi composat en branca nova sobre `main`, **sense merge ni desplegament**.  
**Origen principal:** PR #1098, `60f961d057124579574c72e267450fd81bf35636`, amb aportacions #1114/#996/#972/#1029/#1049/#1075/#1086.  
**Main de partida:** `0fe8a34a516c545f144fc0d2263bf378d7dc6a1d`.  
**Proves, CI, MySQL, Redsys, HTTP, SMTP, navegador, desplegaments i verificació final:** **PENDENTS de la validació global acordada**, no executats en aquest front.

## Canvis reals

- **137 rutes del lot UC-116 compostes selectivament**, sense renunciar a cap millora del `main` de partida. Tres commits d'àmbit: Intranet/governança/dossiers; SIF/serveis/DDL offline/manifest; WEB/checkout i circuit privat.
- Quatre fitxers compartits resolts explícitament:
  1. `web/js1619773569/mostrarInscripcions.min.js`: **main** blob `433c953c896c786c361d2f935fe314741e26bb25` era l'autoritat per tot el codi actual, inclosa UC-020/UC-107. Se'n conserva el cos i la preparació UC107 V2; s'hi integra preflight documental 5–8 i `submitDocumentaryEvidence` després de COMMITTED/recepció V2. La crida al `enviarImatgeCarnetInscripcio.php` públic desapareix. Nou blob `a872576c10a64c03f669c114e7a357172021583b`. La resta de promocions `ACUM` i snapshots continua sent la versió de main, no la de #950.
  2. `sif/config/pay-domain-deployment.json`: unió sense eliminacions, mantenint les **7 rutes PAY temporals i les 9 WEB** incorporades després de la baseline antiga. S'afegeixen **41 rutes SIF** UC-116 i **11 rutes WEB runtime** (api/clients JS, pàgina, accessos, .htaccess); `web/js1619773569/mostrarInscripcions.min.js` ja constava a `webFiles`. Resultat: `sifFiles=956`, `webFiles=124`, `webRuntimeFiles=673`; cap nom duplicat al conjunt de cada llista. No es reescriuen manifest de #1060 ni branques propietàries.
  3. `00-control/01-governanca/registre-decisions.md`: es preserva íntegre `main` blob `143c427b03f7846e8eea1b4706517faeb092fcd1` (inclosos acords d'UC020C) i s'hi afegeix l'entrada aprovada `DEC-UC116-CONSULTA-HISTORIC-DESCOMPTES-2026-10-17`; no es substitueix per una versió antiga.
  4. `intranet/README.md`: sobre el README de main amb evolució UC106, s'afegeix només la notícia UC116 i la referència al dossier 17.
- **Interfícies Intranet:** Consulta alumne mostra tipus i import del WEB amb autorització de `usuaris.ROLS` + `rols(ID,ROL)` per Secretaria/Gestió/Facturació; històrics 5–8 consultables a la validació sense `UC116_DOC`. El circuit de decisió USOC continua independent. Tipus originals: 5 discapacitat superior al 33%, 6 família nombrosa, 7 família monoparental, 8 víctima de violència de gènere. No donar accés a documents ni inventar una aprovació històrica SIF.
- **SIF:** custòdia privada, revisió manual, projecció/acceptació, reemissió UC107, outbox, lectura i purga amb journal/hold, lector de procedència i barreres de cobrament #996. Els dos productors alternatius #1035 i #1049 **no** es promouen conjuntament; el productor inclòs és #1049. Igualment es preserva una sola superfície principal de Secretaria/acceptació de #1075 i no es barregen les vies alternatives #1062/#1066.

## Límits d'integració i properes accions

- **CODI COMPÒS EN BRANCA** no és **VERIFICAT NI DESPLEGAT**. Tota la validació (inclòs lint, suites PHP, MySQL i E2E) es deixa per a la campanya global, sense executar GitHub Actions.
- Les migracions SQL són fitxers preparats; no s'han aplicat. Secrets, roots privats, rols/credencials operatives, activació de flags, correus i purga física no s'han modificat.
- La presència dels històrics a Consulta alumne i validació **no implica** procedència SIF acreditada per cobrar; un `UC116_DOC` no es fabrica a partir d'un `VALID_DESC` antic.
- La futura integració a `main` ha de preservar els canvis nous que altres fronts puguin integrar després d'aquest punt de partida. Si `main` avança, cal reconciliar els paths afectats abans del merge, sense fer `copy-all` o force-push.
- Les decisions de negoci ja expressament ratificades no es demanen de nou; qualsevol excepció documental/fiscal que efectivament no estigui aprovada es documentarà, sense comportaments per defecte permissius.

**Frontera d'acció:** s'ha començat la integració real de codi en una branca basada en main; **no s'ha fusionat** perquè l'ordre de treball és primer consolidar sense perdre dependències i separar la publicació a main del desplegament/validació. Cap acció sobre `original/` o `codi-drive/`.
