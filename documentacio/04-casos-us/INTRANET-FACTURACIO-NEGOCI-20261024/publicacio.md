# Publicació i accés — 24/10/2026

## Fusió autoritzada amb main — 26/10/2026

La responsable indica «llavors hauries d’haver fet el merge no?» després de la comprovació tècnica. Autorització registrada a [DEC-UC074-FUSIO-2026-10-26-03](../../../00-control/01-governanca/DEC-UC074-FUSIO-2026-10-26-03.md). S’integra la branca `802fb3dc22f81853226f51580f6bd13f5c78f785` amb main `2743b689cee1a8e6f749614aea2cdc20461b3cff`, conservant les decisions dels altres fronts.

El resultat combinat supera **22 suites PASS / 0 FAIL**, 41 lints PHP i sintaxi JS. [Hashes i resultats de fusió](uc074-fusio-fonts-20261026.json), [log](uc074-fusio-proves-20261026.log). Publicació mitjançant Git normal, sense forçar ni eludir proteccions; el commit de fusió i la seva presència al main remot són l’evidència d’incorporació. L’API havia impedit crear la PR draft: no s’inventa una PR ni un estat merged de PR.

La restricció anterior de merge queda superada únicament per aquesta autorització. Flags OFF; hosting ajornat; cap migració, FTP o desplegament. Els apartats següents conserven l’estat històric anterior a la fusió.

## Lliurament del circuit comú UC-074 — 26/10/2026

- Branca **publicada**: `feat/uc074-common-workflow-20261026`.
- Commit de codi i proves: `534d61271c0cab6cfb70948c55cb67ed169fab20`.
- Push confirmat contra `origin`; cap merge a main.
- **PR draft NO CREADA**: s’ha executat `gh pr create --draft --base main --head feat/uc074-common-workflow-20261026 --title 'UC-074: cas fiscal recuperable i confirmació des de la Intranet' --body-file documentacio/04-casos-us/INTRANET-FACTURACIO-NEGOCI-20261024/uc074-circuit-comu-PR-DRAFT.md`; la xarxa ha retornat `Post https://api.github.com/graphql: Forbidden` abans de crear-la. També està denegat l’inventari global OPEN via API. No és una revisió automàtica d’aprovació rebutjada ni una manca d’autorització de la responsable; el transport API no és disponible.
- [Comparar la branca i preparar la PR](https://github.com/orgmeriemprismacat-del/verifactu/compare/main...feat/uc074-common-workflow-20261026?expand=1); [cos draft versionat](uc074-circuit-comu-PR-DRAFT.md).
- [Implementació, fonts, matriu i estats de proves](uc074-implementacio-circuit-comu-20261026.md): 22 suites PASS/0 FAIL finals; verificació d’entorn ajornada. UC externs/fonts no disponibles queden en revisió explícita. Sense flags, migracions, FTP o desplegament.

## Històric de publicació dels lots anteriors

## Actualització d’abast — 26/10/2026

**Actualització posterior del mateix dia — PASS de publicació:** el push normal de `feat/intranet-invoice-treatment-review-20261024` ha publicat fins a `e092cab510f22fa4eb506a2b6111fffa9d9a933d`, inclosos l’ajust d’abast `6f2b04400`, el registre `cca74d622` i la decisió de tancament UC-074 amb diagrama/resum. Ref remota comprovada amb `git ls-remote`; `main` es manté `0c7449ca7bbe28617bc52069cd2c8d7279f95809`. **SUPERADA PARCIALMENT** la situació «documentació nova només local» dels paràgrafs següents: es conserva l’error anterior com a històric. No s’ha canviat cap credencial o política per resoldre’l. El correu continua **PREPARAT / NO ENVIAT** per manca de transport; el push Git no acredita accés API o correu.

La decisió `DEC-INTRANET-FACTURACIO-ABAST-2026-10-26-01` i els enllaços del dossier s’han registrat al commit **local** `6f2b04400`, branca `feat/intranet-invoice-treatment-review-20261024`. Canvi exclusivament documental; 8 enllaços locals nous i unicitat de l’ID comprovats amb PASS, `git diff --check` PASS. Suites de runtime NO EXECUTADES perquè no hi ha canvi de codi; es conserven les evidències dels lots previs.

**FAIL de publicació Git:** `git push origin feat/intranet-invoice-treatment-review-20261024` ha acabat amb exit 128: `fatal: could not read Username for 'https://github.com': No such device or address`. No s’ha publicat aquest ajust d’abast. `environment_status` reconsultat amb observacions actuals no exposa secrets ni identitats de sortida preparades; no es pressuposa autenticació d’escriptura per haver pogut consultar refs. És un error d’autenticació Git, separat del bloqueig API de la PR que es descriu a sota. No és una denegació d’auto-review. No s’han llegit, afegit o substituït credencials ni s’ha canviat la política de xarxa.

Els lots 1–6 consten publicats fins a `ef96139a5d83a5c732a69c43f9cf431ecda1ed7a` segons la verificació de publicació anterior. La documentació nova queda local i pendent de publicació amb autenticació disponible. Cap merge, desplegament, FTP, migració o activació.

## Històric de l’auditoria inicial

**PASS:** commit inicial de l'auditoria `ad42a7ebb`, branca `audit/intranet-business-methods-facturacio-20261024`, push HTTPS completat a `orgmeriemprismacat-del/verifactu`. Cap canvi a `main`, merge o desplegament. Els commits posteriors d'aquest front només completen aquest registre de publicació i la descripció de PR.

**FAIL d'accés / PR NO CREADA:** ordre real executada:

```sh
gh pr create --repo orgmeriemprismacat-del/verifactu \
  --base main --head audit/intranet-business-methods-facturacio-20261024 \
  --draft --title 'Auditoria Intranet: negoci de factures, baixes i canvis de curs' \
  --body-file /tmp/intranet-business-pr-body.md
```

Resultat: exit 1, `Post "https://api.github.com/graphql": Forbidden`. La [descripció exacta preparada](PR-DRAFT.md) queda versionada; el fitxer temporal no és necessari per revisar-la. No hi ha número/URL de PR confirmada.

El servidor Git ha retornat aquest [enllaç per iniciar la PR de la branca](https://github.com/orgmeriemprismacat-del/verifactu/pull/new/audit/intranet-business-methods-facturacio-20261024). Si es crea manualment, marcar-la **draft** i utilitzar la descripció preparada. L'enllaç no és una PR existent.

Per completar la creació des de l'agent, l'entorn necessita accés permès a `api.github.com` per HTTPS; després cal revalidar l'autorització API del repositori (l'accés Git per si sol no la prova). No s'ha afegit cap PAT, copiat cap credencial ni canviat la política de xarxa en aquest front. El bloqueig observat és de l'API/proxy; **no** una denegació d'auto-review sobre el contingut de la PR.
