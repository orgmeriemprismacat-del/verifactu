# UC-111 A111-02 — Reconciliació #965 custòdia privada (18/10/2026)

**Base revisada:** main `055e37d75ff5981290f998a5560f0a9eaeb0a670` (arbre `fae4e2dcb34cc0ab80114215ecdd69e0aa6edf77`). **Original #965:** HEAD `29788f8fda59443240e55fc4ea09554b5b6c07c8`, arxivat en `archive/uc111-pr965-before-reconcile-29788f8-20261018` abans de moure la branca propietària. Sense merge ni activació.

Governança: AGENTS.md, protocol/registre de decisions; DEC-USOC-JASOM-SALDOS-2026-10-15-01 ja és ACORDADA a main i no s'obre cap nova política comercial/fiscal. Dossier original del 16/10 conservat com a històric, **SUPERADA PER aquesta nota només la descripció del merge de #900 com a pendent**.

## Classificació de fitxers i dependències

| Ruta | Classificació |
| --- | --- |
| sif/src/Service/FilesystemNovicePromotionPrivateEvidenceStorage.php | **ADAPTAT** blob `5be192b00d8fe21a255fc9e6c9e4de28e3e99921`; main conservava base `2cd4e5d9c92c63d9c6e8bd66272a26948d90b76d`, idèntica a la base #965. Temp privat amb `link` exclusiu, permisos 0700/0600, sha/mida, symlink denegat. |
| sif/src/Service/NovicePromotionEvidenceService.php | **ADAPTAT** blob `90862194a7937281890abe3d2f09ec392337e50b`; main conservava base `47544cff5e2308bb7465b7c6bb519b5f8c0908fb`, idèntica a la base #965. MIME real abans de PREPARED; metadata immutable i recuperació de FAILED. |
| sif/src/Service/NovicePromotionEvidenceMimeGuard.php | **INCORPORAT** blob `a69c0d06a50b1ff9cd93799f9e754072421ad745`, comprovació `finfo` fail-closed. No és antivirus ni validador PDF complet. |
| sif/tests/run-uc111-mime-guard-offline.php i run-uc111-private-storage-offline.php | **INCORPORADES** proves offline originals #965; fonts exactes preservades, sense assumir que totes s'han reexecutat. |
| documentacio/04-casos-us/UC-111/2026-10-16-custodia-immutable-i-traca-main.md | **HISTÒRIC CONSERVAT**, no certifica entorn. |
| Aquesta fitxa | Revalidació de main i dependencies el 18/10. |

**Receptor encara propietat #1044:** `sif/public/api/novice-promotion/evidence.php` i ingress signat WEB→PAY; no s'ha copiat ni activat. La ruta pública antiga `web/ajax/enviarImatgeSocRecentTitulat.php` té quarantena proposada a #878 reconciliada. Les fonts de matrícula JASOM i staging resten en #1109/#1018; Secretaria en #915. No s'atribueix completitud pel fet de trobar les classes i no es mou res a original/codi-drive.

## Proves i NO-GO

**Blobs execució local exactes:** PHP 8.4.24; `NovicePromotionEvidenceMimeGuard.php` i `run-uc111-mime-guard-offline.php` amb SHA Git `a69c0d06` i `085d0519`. Lint **2/2 PASS**. Runner **7/7 PASS**, casos PDF real, normalització, text disfressat de PDF, PDF disfressat de JPEG, fitxer absent, MIME buit i directori. Autoload equivalent i excepció sintètica `SifException::validation/unavailable` (422/503), no BD/HTTP. Prova storage immutable/concurrent i integració amb `discount_evidence`: **NO EXECUTADA en aquesta revalidació**, sense traspassar PASS històrics de #965 al nou HEAD.

**Pendent entorn posterior:** root privat fora DocumentRoot en WEB/PAY, capacitat `link()`, symlinks/permisos, uploads de titular real, fileinfo, límits i retenció, taules/índexs, versions de secrets, HMAC, dues connexions MySQL, recovery després de bytes PREPARED/FAILED, fitxers de prova sense dades reals. Cap SMTP, HTTP real, DDL, migració, FTP, flags, AEAT ni E2E ara.

**ESTAT:** desenvolupament de custòdia parcial EN BRANCA; tests MIME offline PASS amb l'abast indicat; E2E/hosting no verificat; DESPLEGAT NO; UC-111 NO ACABADA.
