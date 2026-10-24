# UC-130 — Auditoria tècnica i primer contracte executable (24/10/2026)

**Estat: PARCIAL.** Aquest dossier no declara la UC-130 implementada, integrada a main, provada amb HTTP ni desplegada.
**Tall de main:** commit 175bb506144a2b13223f310a83e5a79e8eb4536f; AGENTS.md blob 8ece6077a291e927a528219a3fc70a4564fadaef.
**Decisió expressa de la responsable:** DEC-UC118-UC130-PREVISUALITZACIO-GRUP-2026-10-24-01, documentada a PR #1301, OPEN/DRAFT i encara no a main; issue #1299. El número UC-130 continua proposat, pendent d'alta formal al catàleg. PR #1287 (UC118) i PR #1099/#976 (UC016/GRUP) també estan OPEN/DRAFT.

## Recorregut real auditat

- intranet/Intranet.php (blob main 0d6b91ef0951d6eb0a6877965343b5a526ac960f) conté creaEmpresa_Alumnes (línia aproximada 14417) i efectuarPagamentGrupal (~11988). Aquest codi gestiona empreses i pagaments legacy, però no constitueix un editor UC130 de grup comercial multi-curs amb confirmació de propostes.
- Les rutes intranet/ajax/alumnes/efectuarPagament.php, intranet/ajax/alumnes/sifCobramentCompartit.php i intranet/ajax/alumnes/uc023ScopePreview.php són vies d'altres UC; no han d'escriure cap recàlcul comercial.
- A les dades WEB legacy figuren inscripcions.ID, IDPAG, CURS, ANY, MES, Grup, A_PAGAR, PAGAMENT i FACTURA_RELACIONADA. El camp acadèmic Grup no demostra per si sol un identificador de grup comercial multi-curs; IDPAG tampoc no és aquest identificador universal. A_PAGAR no certifica el saldo fiscal SIF.
- No s'ha localitzat en aquest tall de repositori un endpoint UC130, una pantalla de cerca i edició de grup comercial, un journal de propostes ni un servei executable de confirmació. La PR #1301 només toca quatre fitxers documentals.
- El recorregut real d'HTTP al hosting, les sessions reals, permisos, dades i configuració no s'han pogut comprovar; no s'afirma absència al servidor, sinó absència de prova al repositori canònic.

## Contrast de procedència, fitxer per fitxer

| Ruta | SHA blob o referència | Classificació i acció |
| --- | --- | --- |
| intranet/Intranet.php | 0d6b91ef0951d6eb0a6877965343b5a526ac960f | Adaptat i ja canònic: preservar millores; no copiar el monòlit. |
| codi-drive/intranet-actual/Intranet.php | 1c264f683a9030c3e9954e0dd69dd6b42aeeef17 | Font de contrast, no promocionar literalment. |
| original/intranet/Intranet.php | 2aa4eeb9ced56f196c6119463623752e74c73356 | Font històrica immutada, no restaurar escriptures legacy. |
| intranet/UC116DiscountSummary.php | 1defbcef2cefa240c1cc45727358cb94e0a582e6 | Ja consolidat: patró de política pura, sense heretar permisos UC116. |
| web/DescompteGrup.php | f92159e04b20d891bf1fbb5f8b6c97a2a698304d | Propietat UC118 WEB; no tocar PR #1287. |
| Workers/checkout GRUP a sif/ i web/ | PR #1099/#976 | En branca, pendents d'integració, sense emissor competidor. |
| intranet/Uc130GroupProposalPreview.php | Nou d'aquest lot | Política PHP pura, sense ruta ni escriptura. |
| intranet/tests/uc130_group_proposal_preview_test.php | Nou d'aquest lot | Test unitari PHP pur i sintètic. |

Diferent de codi-drive o original no implica incorrecte. Altres dependències d'Intranet, assets, configuracions i host real resten pendents d'inventari; la promoció d'una carpeta completa no s'autoritza.

## Codi implementat, límits i errors

Uc130GroupProposalPreview::build rep una llista d'inscripcions i imports **ja resolts per fonts autoritzades**, juntament amb una etiqueta de versió. Aquesta primera peça NO calcula les tarifes ni els trams per si mateixa; diferencia curses/edicions, mostra imports vigents, alternatives, deltes i totals en cèntims, conserva el preu pactat com a vigent, detecta candidats absents i estats fiscals no aclarits, i rebutja inscripcions duplicades, imports float/negatius/invàlids i manca de procedència.

El resultat sempre informa can_apply=false, writes_performed=false i authoritative_fiscal_balance=null; effective_cents sempre és current_cents. source_version no és un lock real. No hi ha dades personals, SQL, escriptor fiscal, autorització, cobrament, email ni endpoint públic. El futur adaptador NO pot confiar en candidats proporcionats pel navegador; els ha de reconstruir des de tarifes, pactes i estat SIF sota autorització.

Contracte de recuperació futur (encara no exposat per HTTP): 401/403 per sessió/rol/CSRF, 405 mètode, 422 inputs, 409 versió concurrent, 503 dades SIF o tarifes indisponibles i consulta idempotent després d'incertesa. Cap canvi de preu comercial s'aplica sense confirmació expressa, i mai no es reescriuen factura, pagament o IDPAG històrics. Un receptor fiscal per pagament es conserva.

## Decisions, codi i dependències pendents

1. Reconciliar UC-130 en el catàleg i integrar la decisió de #1301 només amb autorització de merge.
2. Fixar rols reals separats de lectura, negociació, confirmació i excepcions; no inventar identificadors de rol.
3. Dissenyar el grup comercial independent del camp acadèmic Grup i IDPAG, amb membres multi-curs, pactes vigents, versions, motiu, autor, auditoria i clau idempotent. No s'ha creat DDL.
4. Fer la pantalla: cercador, fitxa, composició en esborrany, validació acadèmica i de places UC107, historial i vista abans/després; previsualització automàtica per curs/contracte i fonts tarifàries fiables.
5. Crear servei de confirmació atòmic amb versió/locks i validació d'imports en cèntims, sense aplicar la proposta si existeix cobertura/cobrament incompatible.
6. Integrar només després de reconciliar PRs propietàries UC112/016/021/088, saldo real SIF i intents PENDING, respectant un receptor fiscal per pagament; cap DS_ORDER o CHARGE des de la consulta.
7. Decidir mínim grup administratiu, font de preus pactats, precedència tarifària/descomptes, congelació/caducitat, revocació d'intents i gestió de cobraments previs. Postcobrament i assumpció de deute escolar: **PENDENT VALIDACIÓ FISCAL**.
8. Completar promoció selectiva de dependències, rutes, templates, assets, credencials per entorn i contractes d'errors. No activar una release basada en aquest helper.

## Proves i no-proves

| Nivell | Resultat | Observacions |
| --- | --- | --- |
| PHP 8.4.24 lint classe | PASS | Executat localment sobre còpia de treball contrastable amb GitHub. |
| PHP 8.4.24 lint test | PASS | Executat localment. |
| Test PHP unitari sintètic | 28 PASS, 0 FAIL | Grups mixtos, preus pactats, cèntims, candidats incomplets, SIF desconegut i rebutjos d'inputs. |
| GI-01..GI-13 de l'issue #1299 | NO EXECUTAT | No hi ha pantalla completa, autoritzador ni persistència. |
| HTTP, CSRF, rols reals, MySQL 8, concurrència, SMTP, Redsys, SIF/AEAT, WEB-DEV/PAY-DEV, PDF/QR | NO EXECUTAT | Falten implementació d'integració i proves d'entorn. |
| GitHub Actions | NO EXECUTAT com a evidència | No atribuir PASS a workflows fallits o sense logs. |

**Aquest lot no ha executat:** merge, FTP, DDL, migracions, canvis en original/codi-drive, escrits fiscals, flags, notificacions o desplegament.
