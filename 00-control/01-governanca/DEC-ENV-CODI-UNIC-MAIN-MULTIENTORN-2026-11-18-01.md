# DEC-ENV-CODI-UNIC-MAIN-MULTIENTORN-2026-11-18-01 — Un únic codi per DEV, PRE i PROD

- **Data:** 18/11/2026
- **Estat de la decisió:** ACORDADA EXPRESSAMENT per la responsable en conversa.
- **Origen:** petició que `main` reconegui DEV, PREPROD i PROD; `preprod` ha de contenir la mateixa aplicació amb connexions actives de PRE, no una variant de codi.

## Decisió

1. `main` és la font canònica del codi WEB, PAY/SIF, INTRANET i dependències compartides. El mateix codi executable ha de reconèixer `SIF_ENV=development`, `SIF_ENV=preproduction` i `SIF_ENV=production` (a més de `test`/`local` només amb les fronteres ja autoritzades).
2. Les branques `preprod` i `prod` són canals de promoció/release d'un commit de la mateixa font, no forks funcionals amb PHP escrit per a una BD fixa ni llocs on s'han de resoldre permanentment els guards d'entorn.
3. Cada host Comvive selecciona l'entorn amb configuració privada, fora del DocumentRoot i fora de Git: DEV `sif_dev` / `web_dev` / `intra_dev`; PRE `sif_pre` / `web_pre` / `intra_pre`; PROD `factures` / `gestio` fins al tall WEB autoritzat / `intranet_prisma`. El WEB PROD podrà canviar a `web` només amb el cutover explícit.
4. URLs, connexions de lectura i escriptura, rols, secrets HMAC, sessions, Redsys, SMTP, AEAT, workers i flags es resolen per `SIF_ENV` i configuració privada del host, validant que corresponen al mateix entorn. **Cap fallback de PRE/DEV a credencials, URLs o BD de PROD.**
5. Compatibilitat de codi NO equival a activació funcional: es preserven cutovers, seguretat, idempotència, gates fiscals, flags per flux, permisos i credencials. DEV manté destinataris QA; PRE envia a destinataris originals únicament amb autorització i flags; PRE manté Redsys sandbox i AEAT TEST. PROD no queda automàticament habilitat per la compatibilitat PRE.
6. El desenvolupament nou es fa primer sobre `main` o PR orientada a `main`; després es promociona el commit aprovat a `preprod` i, després de QA/GO, a `prod`. Els tres hosts han de rebre la seva configuració privada independent.

## Alternatives descartades

- Endurir `SIF_ENV=preproduction` directament al codi de la branca `preprod`: crea dos comportaments PHP difícils de reconciliar i pot ocultar connexions incorrectes.
- Mantenir el suport PRE únicament en PR/branca separada per sempre: permet deriva entre DEV i PRE i duplica correccions.
- Activar totes les flags DEV també a PROD: viola les portes de qualificació, fiscalitat, SMTP i seguretat.

## Implementació i verificació

- Incorporar a `main` la compatibilitat preparada a PR #1920 / branca `preprod`, preservant els canvis posteriors de `main`.
- Comprovar les matrius d'entorns de `sif/config/ENVIRONMENTS.md`, `SifDatabaseCredentialBoundary`, `PrismaPayUrls`, `WebDatabaseConfig`, `IntranetIdentityEnvironment` i els guards de funcionalitats.
- Proves de regressió per DEV/PRE/PROD, i proves negatives contra URL i BD de l'entorn equivocat. Els tests locals de PR #1920 són evidència parcial, no desplegament.
- **Estat en crear la decisió:** integració preparada en branca; validació HTTP/MySQL/SMTP/FTP de PRE pendent. Cap activació o deploy a PROD.

## Relacions

- [DEC-ENV-PRE-DEV-PARITY-NATURAL-MAIL-2026-11-17-01](DEC-ENV-PRE-DEV-PARITY-NATURAL-MAIL-2026-11-17-01.md)
- [Entorns SIF](../../sif/config/ENVIRONMENTS.md)
- [PR #1920](https://github.com/orgmeriemprismacat-del/verifactu/pull/1920)
