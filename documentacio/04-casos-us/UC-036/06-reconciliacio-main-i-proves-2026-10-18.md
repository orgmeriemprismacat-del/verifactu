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
