# UC-128 · Tall vigent de la branca propietària #945, després de reconciliar amb main (20/10/2026)

> **Enduriment addicional del 20/10:** la versió de governança #1182 no es limita a trobar `AJORNADA` dins del mateix apartat. Ara exigeix el predicat d'ajornament **afirmatiu i referit a la normalització postal avançada dins de la mateixa frase**, i denega `NO AJORNADA`, activació seguida d'una altra tasca ajornada o ajornament separat per punt i coma. Quatre regressions més, **20/20 PASS** en Python 3.13.5 amb SHA Git locals exactes; `py_compile` PASS. Els 16/16 anteriors són històrics **SUPERATS PARCIALMENT** quant al control nou. [Evidència](../../05-proves-i-evidencies/UC-128/2026-10-20-reconciliacio-55-paths-i-python.json).



> **VIGÈNCIA I LÍMITS:** `main@2e896a69ed75921cf65d157b1264f8590341eec5`, propietària #945 `@b015068327b19a1a1f7dab1ed946dbbddf67fcfc`, PR de consolidació independent #1182. Comparació **immutabilitzada per SHA** `main...#945` → **55 fitxers nets, 218 commits ahead / 0 behind**. `get_pr_info.changed_files` i `list_pr_changed_filenames` retornen **1.498**, que no coincideixen amb els 55 del `compare_commits` amb els SHA fixats. Aquesta discrepància de metadades **no és una prova de 1.498 deltes**; no inferir per què es produeix sense revalidar. El dossier històric [04 · inventari de 75 paths](04-inventari-75-paths-pr945-main-2026-10-19.md) és un **tall anterior SUPERAT PARCIALMENT** quant al diff actual, no s'elimina. La branca #945 segueix **DRAFT / NO MERGED / NO DESPLEGAT**.

## Resultat: diferència real després de #1160, #1166 i #1168

| Classificació | Fitxers | Acció |
| --- | ---: | --- |
| **Pendent de promoció per PR propietària #945** — 5 PHP fiscals WEB/SIF adaptats | 5 | Preservar deltes `NombreRazon` 120 sobre main; no duplicar-los a #1182 |
| **Pendent de promoció per #945** — 1 regressió WEB modificada | 1 | Contrastar el 120/121 Unicode i el pagador 150; suite nativa ajornada |
| **Duplicació deliberada a resoldre abans de merge** — 2 Python d'UC128 | 2 | La versió #1182 és més forta; coordinar que #945 no en restitueixi els blobs antics |
| **Tests compartits amb PACK encara sota #945/#1006** | 2 | No promocionar-los per sobre de les sessions PACK de main; executar només quan es reprengui la suite autoritzada |
| **Workflow fiscal complet de la branca #945** | 1 | No confondre amb workflow offline de decisions #1182 |
| **Dossiers/evidències històrics a #945** | 44 | Preservar i revalidar individualment; no promoure en bloc |
| **Total diff net comprovat** | **55** | `main` no s'ha modificat en aquest lot |

La decisió fiscal `DEC-UC128-MINIM`, el registre global de decisions i `UC-128/README.md` **no figuren** al diff actual de #945 contra main. Això confirma la preservació de la governança canònica en el tall revisat, no l'estat del hosting.

## Els sis fitxers executables/regrés que mantenen una correcció funcional nova

| Fitxer propietari #945 | Blob observat | Delta respecte main |
| --- | --- | --- |
| `web/inc/CourseBillingConfirmation.php` | `b36e5a8e67f991aa7dec92895748f9e53cb7ce21` | Receptor `name` màxim 120 Unicode en lloc de 150; pagador continua 150 |
| `sif/src/Service/CourseBillingConfirmationPolicy.php` | `31f6d2ce7978003b9a6e4850e804476eb39d844d` | Revalidació signada del mateix màxim 120 |
| `web/pagina_confirmar_facturacio_automatic.php` | `bca17f93bb419ea92252dc09b9c80bbd35c57860` | `billing_name maxlength=120` |
| `web/pagina_confirmar_facturacio_grup.php` | `e585d47a71389c8eef70e2b154aff588b71dff57` | Màxim 120 en `name`, pagador 150 |
| `web/pagina_confirmar_facturacio_regal.php` | `f67143a4bc48f2f36da92d9681c939aaf65e107e` | Màxim 120 en `name` |
| `web/tests/uc087_checkout_identity_test.php` | `b3aca31fc0c04899176370f4a348a24e21145e9f` | Vectors 120 Unicode acceptat i 121 rebutjat |

**Inspecció de contingut de les sis peces realitzada** al HEAD indicat: s'ha verificat la presència literal dels límits 120 i 150 i que no s'ha fet promoció implícita de l'IDOtro. **Les regressions PHP/Node del HEAD #945 segueixen NO EXECUTADES / AJORNADES.** La #1179 aporta la defensa del validador fiscal pretransacció però continua oberta: la defensa post-confirmació no substitueix la denegació abans del checkout.

## Fitxers solapats entre #945 i #1182

| Fitxer | #945 (antiga font) | #1182 (adaptació que preval per a aquest lot) |
| --- | --- | --- |
| `sif/scripts/check-uc128-decision-register.py` | `b74507cde597899067dd5a362aabf263231af883` | `c9713c782ab6d25dce71926ea62e01f83976ff74` |
| `sif/tests/test-uc128-decision-register.py` | `903c54ba98d73322e3a8695debc5fbf2e0b85950` | `ddd0008a7896ae76b51f198277e8a1d990d462de` |

El control #1182 busca l'ajornament postal **dins la secció DEC-UC128** i té vuit vectors addicionals. No editar `#945` aquí ni fusionar aquesta PR: quan s'integri un dels dos fronts, resoldre aquest solapament amb selecció de blobs **sense regressió de decisions**. La suite pura Python **20/20 PASS** s'ha repetit avui sobre una còpia local dels **dos blobs exactes** (verificada amb `git hash-object`) i `py_compile` PASS. No és una prova de checkout fiscal.

## Matriu individual dels 55 fitxers actuals

| Path Git (diff de #945 contra main fixat) | Git status | Classificació vigent |
| --- | --- | --- |
| `sif/src/Service/CourseBillingConfirmationPolicy.php` | MODIFIED | PENDENT DE PROMOCIÓ — runtime propietari #945 (correcció 120) |
| `web/inc/CourseBillingConfirmation.php` | MODIFIED | PENDENT DE PROMOCIÓ — runtime propietari #945 (correcció 120) |
| `web/pagina_confirmar_facturacio_automatic.php` | MODIFIED | PENDENT DE PROMOCIÓ — runtime propietari #945 (correcció 120) |
| `web/pagina_confirmar_facturacio_grup.php` | MODIFIED | PENDENT DE PROMOCIÓ — runtime propietari #945 (correcció 120) |
| `web/pagina_confirmar_facturacio_regal.php` | MODIFIED | PENDENT DE PROMOCIÓ — runtime propietari #945 (correcció 120) |
| `web/tests/uc087_checkout_identity_test.php` | MODIFIED | PENDENT DE PROMOCIÓ — test propietari #945 |
| `sif/scripts/check-uc128-decision-register.py` | ADDED | ADAPTAT #1182 / COORDINAR SOLAPAMENT AMB #945 |
| `sif/tests/test-uc128-decision-register.py` | ADDED | ADAPTAT #1182 / COORDINAR SOLAPAMENT AMB #945 |
| `web/tests/uc128_billing_forms_csp_test.cjs` | ADDED | PENDENT DE PROMOCIÓ/ADAPTACIÓ #945 + #1006 |
| `web/tests/uc128_form_recovery_test.py` | ADDED | PENDENT DE PROMOCIÓ/ADAPTACIÓ #945 + #1006 |
| `.github/workflows/uc128-minimum-fiscal-address.yml` | ADDED | PENDENT EN #945 / NO DUPLICAR WORKFLOW #1182 |
| `documentacio/04-casos-us/UC-015/44-pack-confirmacio-post-shape-2026-10-18.md` | ADDED | HISTÒRIC — NO PROMOGUT SENSE REVALIDAR |
| `documentacio/04-casos-us/UC-128/01-auditoria-limit-postal-2026-10-16.md` | ADDED | HISTÒRIC — NO PROMOGUT SENSE REVALIDAR |
| `documentacio/04-casos-us/UC-128/02-coordinacio-uc087-csp-2026-10-16.md` | ADDED | HISTÒRIC — NO PROMOGUT SENSE REVALIDAR |
| `documentacio/04-casos-us/UC-128/03-consolidacio-head-i-proves-2026-10-16.md` | ADDED | HISTÒRIC — NO PROMOGUT SENSE REVALIDAR |
| `documentacio/04-casos-us/UC-128/04-reauditoria-main-i-delegacio-2026-10-16.md` | ADDED | HISTÒRIC — NO PROMOGUT SENSE REVALIDAR |
| `documentacio/04-casos-us/UC-128/05-recuperacio-formularis-i-estat-implementacio-2026-10-16.md` | ADDED | HISTÒRIC — NO PROMOGUT SENSE REVALIDAR |
| `documentacio/04-casos-us/UC-128/06-fase-minima-implementada-i-unicode-2026-10-16.md` | ADDED | HISTÒRIC — NO PROMOGUT SENSE REVALIDAR |
| `documentacio/04-casos-us/UC-128/07-uc087-captura-identificacio-2026-10-16.md` | ADDED | HISTÒRIC — NO PROMOGUT SENSE REVALIDAR |
| `documentacio/04-casos-us/UC-128/08-ordre-autenticacio-abans-recuperacio-2026-10-16.md` | ADDED | HISTÒRIC — NO PROMOGUT SENSE REVALIDAR |
| `documentacio/04-casos-us/UC-128/09-reauditoria-presencia-unicode-i-fonts-2026-10-17.md` | ADDED | HISTÒRIC — NO PROMOGUT SENSE REVALIDAR |
| `documentacio/04-casos-us/UC-128/10-revalidacio-formularis-tipus-i-integracio-2026-10-17.md` | ADDED | HISTÒRIC — NO PROMOGUT SENSE REVALIDAR |
| `documentacio/04-casos-us/UC-128/11-paritat-presencia-unicode-operador-pay-sif-2026-10-17.md` | ADDED | HISTÒRIC — NO PROMOGUT SENSE REVALIDAR |
| `documentacio/04-casos-us/UC-128/12-pagador-visible-recuperacio-pack-i-limits-2026-10-17.md` | ADDED | HISTÒRIC — NO PROMOGUT SENSE REVALIDAR |
| `documentacio/04-casos-us/UC-128/13-runners-purs-executats-237-2026-10-17.md` | ADDED | HISTÒRIC — NO PROMOGUT SENSE REVALIDAR |
| `documentacio/04-casos-us/UC-128/14-tipat-pagador-coordinacio-pack-i-evidencia-2026-10-17.md` | ADDED | HISTÒRIC — NO PROMOGUT SENSE REVALIDAR |
| `documentacio/04-casos-us/UC-128/15-extracte-historic-registre-2026-10-17.md` | ADDED | HISTÒRIC — NO PROMOGUT SENSE REVALIDAR |
| `documentacio/04-casos-us/UC-128/16-gate-integracio-registre-main-2026-10-17.md` | ADDED | HISTÒRIC — NO PROMOGUT SENSE REVALIDAR |
| `documentacio/04-casos-us/UC-128/17-integracio-propietaris-uc069-v2-i-multireceptor-2026-10-17.md` | ADDED | HISTÒRIC — NO PROMOGUT SENSE REVALIDAR |
| `documentacio/04-casos-us/UC-128/17-uc087-text-xml-confirmacio-i-propietat-pack-2026-10-17.md` | ADDED | HISTÒRIC — NO PROMOGUT SENSE REVALIDAR |
| `documentacio/04-casos-us/UC-128/18-preservacio-oferta-usoc-i-sessio-fiscal-2026-10-17.md` | ADDED | HISTÒRIC — NO PROMOGUT SENSE REVALIDAR |
| `documentacio/04-casos-us/UC-128/19-paritat-unicode-limits-format-2026-10-17.md` | ADDED | HISTÒRIC — NO PROMOGUT SENSE REVALIDAR |
| `documentacio/04-casos-us/UC-128/20-estat-final-paritat-utf8-i-dependencies-2026-10-17.md` | ADDED | HISTÒRIC — NO PROMOGUT SENSE REVALIDAR |
| `documentacio/04-casos-us/UC-128/21-csrf-tipatge-formularis-2026-10-18.md` | ADDED | HISTÒRIC — NO PROMOGUT SENSE REVALIDAR |
| `documentacio/04-casos-us/UC-128/22-revocacio-nonce-correcio-fiscal-422-2026-10-18.md` | ADDED | HISTÒRIC — NO PROMOGUT SENSE REVALIDAR |
| `documentacio/05-proves-i-evidencies/UC-087/2026-10-16-connexion-pay.json` | ADDED | HISTÒRIC — NO PROMOGUT SENSE REVALIDAR |
| `documentacio/05-proves-i-evidencies/UC-128/2026-10-16-csrf-order-static.json` | ADDED | HISTÒRIC — NO PROMOGUT SENSE REVALIDAR |
| `documentacio/05-proves-i-evidencies/UC-128/2026-10-16-fase-minima-unicode.json` | ADDED | HISTÒRIC — NO PROMOGUT SENSE REVALIDAR |
| `documentacio/05-proves-i-evidencies/UC-128/2026-10-16-reauditoria-delegada.json` | ADDED | HISTÒRIC — NO PROMOGUT SENSE REVALIDAR |
| `documentacio/05-proves-i-evidencies/UC-128/2026-10-16-recuperacio-formularis.json` | ADDED | HISTÒRIC — NO PROMOGUT SENSE REVALIDAR |
| `documentacio/05-proves-i-evidencies/UC-128/2026-10-16-uc128-head-945-php-real.md` | ADDED | HISTÒRIC — NO PROMOGUT SENSE REVALIDAR |
| `documentacio/05-proves-i-evidencies/UC-128/2026-10-16-validacio-minima-pay-sif.md` | ADDED | HISTÒRIC — NO PROMOGUT SENSE REVALIDAR |
| `documentacio/05-proves-i-evidencies/UC-128/2026-10-17-decision-registry-gate.json` | ADDED | HISTÒRIC — NO PROMOGUT SENSE REVALIDAR |
| `documentacio/05-proves-i-evidencies/UC-128/2026-10-17-paritat-unicode-caracters-pagador.json` | ADDED | HISTÒRIC — NO PROMOGUT SENSE REVALIDAR |
| `documentacio/05-proves-i-evidencies/UC-128/2026-10-17-paritat-unicode-cf-estat-final.json` | ADDED | HISTÒRIC — NO PROMOGUT SENSE REVALIDAR |
| `documentacio/05-proves-i-evidencies/UC-128/2026-10-17-payer-shape-239-pass.json` | ADDED | HISTÒRIC — NO PROMOGUT SENSE REVALIDAR |
| `documentacio/05-proves-i-evidencies/UC-128/2026-10-17-payer-visibility-and-pack-template.json` | ADDED | HISTÒRIC — NO PROMOGUT SENSE REVALIDAR |
| `documentacio/05-proves-i-evidencies/UC-128/2026-10-17-post-shape-and-render.json` | ADDED | HISTÒRIC — NO PROMOGUT SENSE REVALIDAR |
| `documentacio/05-proves-i-evidencies/UC-128/2026-10-17-presencia-format-unicode-php.md` | ADDED | HISTÒRIC — NO PROMOGUT SENSE REVALIDAR |
| `documentacio/05-proves-i-evidencies/UC-128/2026-10-17-runners-php84-237-pass.json` | ADDED | HISTÒRIC — NO PROMOGUT SENSE REVALIDAR |
| `documentacio/05-proves-i-evidencies/UC-128/2026-10-17-runners-reals-sif-pay-php84.json` | ADDED | HISTÒRIC — NO PROMOGUT SENSE REVALIDAR |
| `documentacio/05-proves-i-evidencies/UC-128/2026-10-17-uc019-denied-offer-fiscal-session-parity.json` | ADDED | HISTÒRIC — NO PROMOGUT SENSE REVALIDAR |
| `documentacio/05-proves-i-evidencies/UC-128/2026-10-17-uc019-main-refresh-governance.json` | ADDED | HISTÒRIC — NO PROMOGUT SENSE REVALIDAR |
| `documentacio/05-proves-i-evidencies/UC-128/2026-10-17-unicode-categories-parity.json` | ADDED | HISTÒRIC — NO PROMOGUT SENSE REVALIDAR |
| `documentacio/05-proves-i-evidencies/UC-128/2026-10-18-revocacio-nonce-correcions-422.json` | ADDED | HISTÒRIC — NO PROMOGUT SENSE REVALIDAR |

## Recobrament dels límits, decisions i proves que resten

- **PACK**: #1006 ja ha reconciliat la seva branca amb el `main` objectiu i guarda la pròpia pàgina i confirmador CSRF/422/per IDPAG, però no estan integrats a main; #1099 combina fronteres GRUP/PACK, encara draft. No portar cap codi de PACK des de #945/#1182 en competència.
- **Multireceptor F-01**: #856 i #1099 sense executor fiscal aprovat N factures/1 CHARGE; manca validació tributària. IDOtro OFF per defecte; tipus 07/NIF censal/CP estranger pendents.
- **Postal avançat**: **AJORNAT EXPRESSAMENT** per DEC-UC128-MINIM; la validació mínima del receptor abans de snapshot i immutabilitat posterior sí que són regles vigents.
- **Proves**: inspecció SHA i local Python de #1182 no certifiquen E2E; les suites completes PAY/WEB/SIF i l'entorn MySQL8/HTTP/CSP/Redsys/AEAT/PDF/SMTP estan ajornats. GitHub Actions amb `steps=[]` es classifica NO EXECUTAT.
- **Procedència**: `original/` i `codi-drive/` no s'han modificat; el runtime final canònic no es substitueix perquè sigui diferent del llegat.

**Estat:** UC-128 PARCIAL / NO-GO fiscal i d'entorn, #945 i #1182 DRAFT. Cap merge, FTP, DDL, migració, activació de flags ni desplegament.
