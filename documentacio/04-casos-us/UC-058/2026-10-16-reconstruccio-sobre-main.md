# UC-058 — Candidata reconstruïda sobre main, 16/10/2026

## Procedència i operació

La continuació autoritzada de la implementació es conserva a la **mateixa PR #969**. Per eliminar la divergència sense incorporar-hi els 247 commits aliens com un lot de canvis UC-058, s'ha preparat una reconstrucció selectiva amb **un únic pare main**:

- Main de destí: `ac7ca979e6e9019bf425f60054038c9f60a8b6d4`, arbre `4acbe126b9719c44bcd8c030f28129cff73d4df5`.
- Font íntegra: `248895e77643de61d282d446dc4101891851ed95`, preservada a `archive/uc058-avant-rebase-20261016-248895e7`.
- Base comuna anterior: `16e9b300680c1b1f8705ab7a26aabe5f6165d6f8`.
- L'actualització de la branca candidata utilitza lease sobre el HEAD font. No es modifica main ni es fa merge de la PR.
- Els 19 commits de la font continuen accessibles a la branca d'arxiu; la reconstrucció n'aplica el delta final, sense afirmar que aquests commits siguin pares del nou commit.

## Tres vies verificades

S'han consultat directament els blobs de cada fitxer existent a la base comuna i a main. **Sis de sis són idèntics**. Els cinc paths nous s'han consultat a main i han retornat NOT_FOUND/404. Per tant, no hi ha canvi de main sobre aquests onze paths que requereixi resoldre un conflicte o que s'estigui sobreescrivint silenciosament.

| Path | Blob base comuna = main (si existent) | Blob font conservat |
| --- | --- | --- |
| documentacio/04-casos-us/UC-058/2026-10-16-guard-entorn-worker-curs.md | Nou, absent a main | 614e9fa75407c8bf1f3f3f65cdde1ada6ca85ea5 |
| documentacio/04-casos-us/UC-058/2026-10-16-implementacio-versio-dry-run.md | Nou, absent a main | 84b1ced51b0812546e3971a534397befbefdc25b |
| documentacio/04-casos-us/UC-058/2026-10-16-reauditoria-main-ac7ca979.md | Nou, absent a main | a40ddc1d3cdb37e01e1b2b8b67ae6653213f314d |
| documentacio/04-casos-us/UC-058/README.md | 621810245c08c04394abe3ad8e1b6bae86422b63 | 7a0040204360ccb9005dc0d8ae34e59bb158dbb5 |
| sif/scripts/README.md | e51e785e8b621cf94071d2572eb6e1e8af0d2efa | 4ed35c710f4400ae223cd00007a2b318e8ea72c5 |
| sif/scripts/process-course-notification-outbox.php | 191537d9479b36836d36429fbec5cd25cd6c3162 | 36266800c37baa80cfb1f00467964953c05bf15e |
| sif/src/Service/CoursePaymentNotificationService.php | 945c7c8be60f951d1670d2df5d994d5e27c587fb | 1203153a67ea95d7d502e8fe83210497f621d4fe |
| sif/tests/Contract/uc058-course-preclaim-pure.php | 123af484b6d0fa23676f9a94582fdb939a58b1d7 | 87887ce8dd62de24004c4952d5f38cca30eebfb8 |
| sif/tests/Unit/CoursePaymentNotificationContractTest.php | efd6a87e0beaf2e5e6ea6fde08e18d1a181267d3 | 5b50613c16149f178946936ab23120f018e34832 |
| sif/tests/run-uc058-replay-pure.php | Nou, absent a main | 05778fffa76c31d0e6cff2c1bcc569e803ec93f1 |
| sif/tests/run-uc058-worker-preflight-pure.php | Nou, absent a main | 2ffd369e206da8791c30cff97a8881661782f88e |

Tots els blobs font de la taula es reapliquen exactament sobre l'arbre main, excepte el README UC-058, que afegeix la nota de vigència d'aquesta reconstrucció. Aquest document és nou. **Els sis PHP candidats es preserven exactes**, incloses les millores prèvies d'entorn, rellotge i replay. Original, codi-drive i tots els paths aliens a aquest delta es conserven de main.

Les afirmacions històriques «247 behind» i «pendent de reconciliar la branca amb main» queden **SUPERADES PER aquesta reconstrucció per al main ac7ca979**. Es conserven als dossiers datats com a fotografia anterior; no se n'infereix cap prova funcional nova.

## Validació i estat

- **PASS estructural executat (JS/V8 + GitHub):** sis igualtats base/main, cinc absències confirmades, preservació de blobs de runtime i ordre dels guards de versió/dry-run documentat a la continuació. La relectura i compare del commit publicat són necessaris per verificar l'actualització efectiva.
- **IMPLEMENTAT EN CANDIDATA:** guard v1, dry-run explícit, guard d'entorn, rellotge d'elegibilitat, replay de fotografia acumulativa i regressions escrites.
- **NO EXECUTAT:** PHP/lint/runners, MySQL, SMTP, concurrència, PDF/QR, Redsys, AEAT, E2E i hosting, respectant l'ajornament consignat. Una reconstrucció Git no substitueix aquestes proves.
- **PENDENT DE VALIDACIÓ FUNCIONAL:** semàntica del saldo històric i tractament operatiu del PENDING invàlid. El dry-run no altera cap dels dos.
- **DEPENDÈNCIES EXTERNES:** #902 transport PACK/REGAL, #862/#882 productor GRUP, #946 projecció; altres canals i operació del panell encara no certificats.

La candidata pot revisar-se contra un main concret sense arrossegar una base antiga. **UC-058 global continua PARCIAL**. No hi ha merge, deploy, FTP, migració ni activació de flags.
