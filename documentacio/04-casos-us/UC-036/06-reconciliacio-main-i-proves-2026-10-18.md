# UC-036 · Reconciliació selectiva sobre main (18/10/2026)

**Baseline fixa:** `main@72f26c10384dd79ba25aebb4b1a819aaa8b26ae0` (tree `6dfc37e636bef998764b4c80a4f2370755b5f8a4`). **Origen:** PR #923 `@d410dc6acfb0e7b5f43a63c6c8313c5aa369bb3a`. Es preserva aquesta punta a `archive/uc036-pr923-before-reconcile-d410dc6-20261018`. Aquesta reconciliació és una actualització de **la mateixa branca/PR #923**; no és un merge a main, una publicació al hosting o una activació.

## Estat de dependències revalidat

- **#1170 MERGED**: runtime PDF/QR immutable i custòdia millorat, decisió `DEC-UC078-FORMATS-2026-10-16-01` a main; PDF amb QR incrustat per destinatari. XML de registre AEAT separat. No s'exigeixen Facturae/XML destinatari ni PNG QR separat.
- **#939 MERGED**: integració del lector documental i de la consulta de l'històric; no tornar a promocionar `PrivateDocumentStore` de la base antiga.
- **#928 oberta**: part del codi propietari ja s'ha promogut per #1170, però no tota la branca; avaluar qualsevol resta per SHA i funcionalitat, no dir simplement «tot pendent» o «tot integrat».
- **#876 oberta**: correccions restants de lectura privada (especialment symlink intern), amb possible solapament de main/#939. Propietat de #876, no copiada aquí.
- **#921 oberta**: guards de `DocumentRepository`/`DocumentJobRepository`, no copiats aquí.
- **#967/#976**: manifests PAY divergents; no aplicar el seu fitxer antic. L'entrada pròpia `src/Service/DocumentDownloadId.php` s'afegeix al manifest **vigent de main**, preservant-ne les 963 rutes originals i l'ordre existent.

## Lot de codi i arxius

L'endpoint `sif/public/api/documents/download.php` de main encara feia coerció de l'ID HTTP i lectura sense màxim; es proposa el blob de la #923 `ac730efb4cac8f143ec8941ea09102f7fb6816a6`, que valida `document_id` amb `DocumentDownloadId::fromJson` i imposa 128 KiB amb HTTP 413 **abans de config/SQL/claim HMAC**. El parser `cf176e66eaf32766dbe02c658b9734b73e9cdc2e` rebutja booleans, floats, zeros i cadenes no canòniques. El manifest queda basat en `cb9ebd762c54d9fe8ab5ed67f104870d9acdeff7`, amb una única ruta nova. No es toquen les fonts de `#1170`, `#939`, `#876`, `#921`, `#967` ni `#976`.

Es preserven com a històric els dossiers 01–05 i els seus SHAs. **SUPERADA PER aquesta revalidació** qualsevol referència anterior a #939 com a candidata oberta, al manifest de #923 sense parser, o a #928 com a implementació totalment absent. `codi-drive` i `original` es mantenen immutables; els endpoints fiscals legacy no es recuperen.

## Proves i límits

- Històric de proves PHP sobre els **mateixos blobs executius**: parser 27/27 PASS, HMAC/rol/replay amb PDO simulat 23/23 PASS i HTTP loopback 405/413 6/6 PASS. Les proves es van executar abans de la reconciliació: **no és una execució conjunta en el nou HEAD**.
- **Comprovació pura d'aquest canvi:** llista `sifFiles` de main amb 963 elements i candidat amb 964, diferència d'exactament `src/Service/DocumentDownloadId.php`, sense esborrar, reordenar ni duplicar entrades. Runtime del parser i endpoint es conserva amb els blobs indicats. Revalidació de codi/manifest **estàtica**, no PHP executat en el nou HEAD.
- **NO EXECUTAT:** CI amb passos acreditats, full checkout PHP del conjunt nou, índex MySQL de replay, HMAC/ACL de navegador real, accés a bytes custodiats, QR òptic del PDF final, permisos de hosting, correus SMTP, AEAT, migracions o proves de recuperació de crash #696 (ajornades).
- **NO-GO per desplegar o declarar UC-036 completada** mentre faltin #876/#921 i la verificació del perímetre. L'única acció feta és conciliació de codi/font/documentació de la candidata.

## Retorn a la fotografia anterior

Punta original conservada a `archive/uc036-pr923-before-reconcile-d410dc6-20261018`, commit `d410dc6acfb0e7b5f43a63c6c8313c5aa369bb3a`. El canvi actual s'ha de revisar com a delta acotat respecte del main indicat. La branca de revisió no és un desplegament, i main pot avançar per altres fronts posteriorment.

## Verificació posterior a la conciliació publicada

La PR #923 s'ha actualitzat amb **força sota lease** des de l'HEAD preservat `d410dc6acfb0e7b5f43a63c6c8313c5aa369bb3a` al candidat `f2f0d50508444112f3d36a5377773f7b44b03ccf`, sobre `main@72f26c10384dd79ba25aebb4b1a819aaa8b26ae0`. GitHub confirma 1 commit ahead, 0 behind i **20 paths** respecte d'aquella base. L'arxiu anterior continua accessible, sense perdre la feina de cap front.

**Inspecció independent del candidat (10/10 PASS estàtic):** parser i endpoint al manifest sense duplicats; blob del parser exacte; crida `DocumentDownloadId::fromJson`; límit 131072 bytes; HMAC abans de parsejar l'ID; no `(int)` permissiu; `InvoiceDocumentAccessService` de main exigeix `READY`/`ARCHIVED` (no `CREATED`); autoload conserva resolució PSR-4. Blobs runtime `ac730efb4...`, `cf176e66...`, `b9d7641f...` i autoload `90a70691...`. **Són proves estàtiques, NO PHP executat en el candidat.**

**Actions al commit conciliat:** run [39148477791](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/39148477791) reporta `failure` en `uc036-php-boundary` (job 117737090242) i `uc036-pay-package` (job 117737090404), però **tots dos jobs tornen `steps=[]`**. No hi ha evidència que les ordres PHP o Node s'hagin executat; no etiquetar-ho com a FAIL funcional ni PASS de CI.

**Reconsulta després de publicar:** `main@4373d23079c819a4cda4d4c48468ed105eaf46a3` havia avançat 12 commits respecte de la base. El compare GitHub mostra només 8 paths canviats, **cap dels 20 paths de #923**. El manifest de main manté blob `cb9ebd762c54d9fe8ab5ed67f104870d9acdeff7`. La PR continua *mergeable*, oberta i DRAFT; el nou tronc encara no s'ha incorporat a la branca, que marca 12 commits behind fins a una nova reconciliació. No fer merge ni modificar altres fronts per compensar aquesta cursa.

**Estat:** codi propi selectivament reconciliat i documentat en PR, sense accions al servidor. Dependències obertes #876/#921 i proves d'entorn/seguretat/QR real encara NO-GO. #939 i el lot #1170 ja són main. La prova de crash #696 es manté ajornada.
