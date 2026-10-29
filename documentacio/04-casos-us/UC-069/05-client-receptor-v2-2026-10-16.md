> **Addenda 17/10/2026 · corregit al mateix front #852:** [09 · Fallback central UC004 limitat a TEST CLI](09-fallback-central-sapi-2026-10-17.md). `InvoiceService::issueInvoice` ja no considera `SIF_ENV=test` suficient per ometre el guard absent des d'HTTP: exigeix també `PHP_SAPI=cli`. Codi `f7c940c5`, runner central actualitzat `3204645d`; 12 casos de la funció pura executats localment, però runner complet i HTTP/HMAC reals NO EXECUTATS. La PR #944 manté el guard propietari, #852 l'entrada central. SUPERADA PARCIALMENT la dependència tècnica del fallback anterior; continuen pendents la integració i les proves d'entorn. Cap merge/FTP/DDL/flag.

> **Addenda posterior · document signat V2 (16/10/2026):** [08 · Transport de número de document fiscal de l'operador](08-transport-nif-operador-v2-2026-10-16.md). **SUPERADA PARCIALMENT** la capacitat `UC004_RECIPIENT_CONTEXT_VERSION=1` del tall històric d'aquest dossier: el client propietari #852 té ara la **versió 2** exclusivament per impedir descartar `billing_document` explícit. Tipus/país fiscal separats, signatura HMAC íntegra, gate IDOtro OFF, 503 dels clients antics i cap deploy. Les proves sobre el nou HMAC estan versionades però **NO EXECUTADES en aquest HEAD**. La resta de la descripció anterior es conserva com a històric.

# UC-069 — Client compartit per receptor explícit UC004-V2

**Pare #852 reconsultat:** `1add568874580e5fdd287662d0e344de9dbefbdb`, amb la reconnexió GRUP del front UC-112 conservada. Pare inicial revisat `44cb3587f1f4a549317f51611f82d0e535c4e0fe`. Main revisat `ac7ca979e6e9019bf425f60054038c9f60a8b6d4`. Delta limitat a `intranet/SifInternalApiClient.php` i el seu runner; l'emissor central i la resta de F-03 es conserven.

- `billing_country`, `billing_id_type` i `billing_id_country` es normalitzen i entren al mateix cos HMAC que consentiment/província. No s'infereix document des del país fiscal ni del participant.
- Nova capacitat `UC004_RECIPIENT_CONTEXT_VERSION=1` perquè el dispatcher #944 detecti clients antics abans de transportar.
- **Confirm usa sempre `UC004-V2`** i exigeix país explícit i true estricte. Preview sense context nou conserva V1 consultiu. Preview amb context de receptor usa V2.
- Un SIF antic V1 rebutja V2 abans de llegir dades legacy, sense ignorar silenciosament país/tipus; no hi ha fallback de confirmació a V1.
- El signador conserva classificacions tècniques 02..06, però no les aprova ni activa. El guard fiscal #942 manté `IDOtro` OFF; 07 continua rebutjat.

**SUPERADA PARCIALMENT** la limitació de país fix del dossier anterior: #944 ara captura país i identificació, els incorpora al payload després de l'assembler #871 i en conserva font/hash. La descripció funcional actual és el [dossier 05 de #944](https://github.com/orgmeriemprismacat-del/verifactu/blob/audit/uc069-snapshot-fiscal-20261016/documentacio/04-casos-us/UC-069/05-receptor-explicit-v2-i-consolidacio-2026-10-16.md).

**PASS locals:** signador aïllat 22; combinació amb dispatcher #944 25; receptor real HMAC/ACL/validador 15 amb claim simulat; preparació amb assembler/builder reals 9, incloent comprovació conjunta #942/#871; suite monetària #871 13. Resta de regressions i límits a l'[evidència comuna](../../05-proves-i-evidencies/UC-069/2026-10-16-receptor-v2-conjunt.json). Es repeteixen casos entre combinacions; no sumar-los com a escenaris E2E diferents.

**No HTTP/TLS/SQL reals ni emissió real**, cap activació, migració o dades reals. Entrades 503 i NO-GO F-03 preservats. Cal consolidació coherent amb #944, verificació d'entorn i resoldre el defecte de pèrdua d'id_type/id_country a WEB/PAY #945; UC-069 global continua PARCIAL.
