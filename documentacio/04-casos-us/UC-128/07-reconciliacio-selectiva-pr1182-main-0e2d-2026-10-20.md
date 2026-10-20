# UC-128 · Reconciliació selectiva de la PR #1182 sobre el nou main (20/10/2026)

> **OPERACIÓ DE BRANCA, NO MERGE:** després de la promoció externa fiscal a `main@0e2d556e8c12c67d9f3e128f37069dbf1ea2de54`, s'han recreat sobre aquest HEAD els **12 mateixos paths Git** de la candidata UC-128 #1182, sense copiar codi d'altres fronts. Cap commit ha estat fusionat a main. **Sense FTP, desplegament, DDL, migració, flags o enviaments reals.**

## SHAs i procedència confirmats

- **Main antic:** `2e896a69ed75921cf65d157b1264f8590341eec5`.
- **Main nou (7 commits addicionals):** `0e2d556e8c12c67d9f3e128f37069dbf1ea2de54`; el darrer commit ja incorpora guard de receptor **120 Unicode** per CURS/GRUP/REGAL i files fiscals de UC087.
- **HEAD #1182 anterior a la conciliació:** `05cbfa019873e52c496e7350c4ed36e6a4200bd3`, preservat íntegrament a `archive/uc128-pr1182-before-main-0e2d-20261020`.
- **Nou commit de la mateixa PR #1182:** `90557d254a01489e34e38c316ef9114aeea391d0`, **pare únic** `0e2d556e8c12c67d9f3e128f37069dbf1ea2de54`, `tree=1af3d40b168eba248f18c68e5163441e93852ce8`. Reconstruït amb `create_tree` sobre el tree de main i 12 referències a blobs Git existents, seguit de `update_ref(force=true, expected_sha=05cbfa0...)` **amb lease**; es preserva l'històric sota l'arxiu indicat.
- **Contrast posterior a la reconstrucció:** GitHub `compare(main, #1182)` va retornar **1 ahead / 0 behind / exactament 12 paths**; PR **DRAFT, merged=false, mergeable=true**. Les comprovacions de `main` i de `archive/` es van fer abans del moviment del ref. Aquest SHA és el tall immutable; commits documentals posteriors de la mateixa PR tenen el seu propi HEAD.

## No solapament i comprovació de blobs

La comparació `2e896a... → 0e2d556...` donava **21 paths** nous de main; el lot #1182 abans de reconciliar donava **12 paths**, **intersecció buida**. Per això s'han preservat els 21 canvis externs sense adaptar cap runtime i s'han mantingut els 12 fitxers propis.

La revisió posterior a la reconstrucció ha tornat a llegir els dos blobs de codi pur:
- `sif/scripts/check-uc128-decision-register.py@c9713c782ab6d25dce71926ea62e01f83976ff74`.
- `sif/tests/test-uc128-decision-register.py@ddd0008a7896ae76b51f198277e8a1d990d462de`.

**PASS EXECUTAT LOCAL:** Python 3.13.5, `git hash-object` de tots dos scripts idèntic als blobs Git publicats, `python3 sif/tests/test-uc128-decision-register.py` **20/20 PASS**, `python3 -m py_compile` **PASS**. No atribuir aquest PASS a GitHub Actions, PHP, Node, WEB/PAY/SIF o E2E.

## Dependència afegida: evitar regressió del límit 120 a #1099

**Troballa estàtica al HEAD propietari #1099 `38775ff9f5093fadfc59c57b5ea8811a290b6659`:**
- `web/inc/CourseBillingConfirmation.php` encara és blob `536cd1d63a32a5682fde8887bd900735866190a7` (receptor **150**), mentre a main ja és `b36e5a8e67f991aa7dec92895748f9e53cb7ce21` (**120**).
- `sif/src/Service/CourseBillingConfirmationPolicy.php` encara és blob `e648ec6c54c94e5810fbf4bb643f94fb985dd0b9` (**150**), mentre a main és `31f6d2ce7978003b9a6e4850e804476eb39d844d` (**120**).

Aquests dos paths **no consten necessàriament al diff propi** de #1099 contra la base antiga: un merge Git normal podria conservar la millora de main. El **risc real** és un desplegament, paquet o promoció selectiva del tree complet antic, que podria sobreescriure els nous validadors. S'ha comunicat al [front integrador #1099](https://github.com/orgmeriemprismacat-del/verifactu/pull/1099#issuecomment-6283030131); **no** s'ha creat una implementació competidora. La #1006, HEAD contrastat, ja conserva els dos blobs nous de main i els guards PACK 120 propis.

## Estat funcional final d'aquest tall

- **A MAIN:** captura CURS/GRUP/REGAL, província ES, identificació condicional defensiva i revalidació fiscal, inclòs límit AEAT 120, manifest WEB/PAY, nucli UC087; PDF/QR/rectificatives d'altres UC ja integrades amb verificació real pendent.
- **A #1182, NO MAIN:** governança Python més forta, fitxa/UML, inventari 75 històric, matriu 55 històrica, evidence i reconciliació sense perdre canvis externs.
- **A #1006/#1099 DRAFT:** PACK, sessions, retorn i contracte SIF; a #856, multireceptor F-01 no validat fiscalment.
- **AJORNAT:** geonormalització CP–població avançada, proves natives completes WEB/PAY/SIF, MySQL8, Redsys, AEAT, SMTP, PDF final, HTTP navegadors i entorns. IDOtro OFF, sense GO d'activació.

**Criteri:** no declarar UC128 global acabada fins que PACK/decisions fiscals i proves ajornades siguin resoltes o expressament descartades; no confondre codi de main amb hosting o homologació.
