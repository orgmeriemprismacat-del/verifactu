# UC-069 / UC-128 · Dades obligatòries amb espais Unicode

**Propietari únic: PR #944. Pare revisat:** `1b78b15697d1d029b7ae01a473f2a7e66669cd31`. Aquest lot coordinat de UC-128 s'aplica directament a la branca propietària: no es copien els seus validadors a #945 ni es crea una PR competidora. **Main:** `ac7ca979e6e9019bf425f60054038c9f60a8b6d4`.

## Defecte i regla conservada

Els guards basats exclusivament en `trim($value) === ''` acceptaven noms/adreces/CP/províncies constituïts per NBSP (U+00A0), EM SPACE (U+2003) o NARROW NBSP (U+202F). Tenir dos espais NBSP permetia passar també el mínim de dos caràcters de província. Aquests valors no acrediten una dada obligatòria present.

S'aplica la presència mínima ja acordada amb `preg_match('/\\S/u', $value) === 1`: cal un caràcter no blanc vàlid en UTF-8. No es normalitza geografia, no es canvia el nom del receptor, no s'infereix província, no es retoca un snapshot ni es crea un nou criteri fiscal per país.

- `InvoiceBeforePaymentProvinceInput`: rebutja província de només espais Unicode i bytes UTF-8 invàlids abans de preparar la preview.
- `InvoiceBeforePaymentFiscalConfirmation`: defensa equivalent en camps obligatoris de receptor i en CP/província ES abans de registrar l'acceptació.
- Runners existents ampliats amb aquests valors sense retirar les proves anteriors, inclosos null, camps absents, fingerprint i canvi de província.
- La cadena signada prova tres províncies de només espais amb HMAC autèntic: el receptor retorna 422. Les proves de manipulació de signatura, rol, consentiment i fingerprint continuen actives.

## Execució i límits

[Evidència de fonts, hashes i sortides](../../05-proves-i-evidencies/UC-069/2026-10-16-uc128-unicode.json).

- Sis runners SIF: **69 PASS**, mantenint el recompte de comprovacions agrupades i ampliant els valors exercitats.
- Validador INTRANET existent: **67 PASS**.
- Cadena client real #852@`44cb3587f1f4a549317f51611f82d0e535c4e0fe` + dispatcher #944 + autenticador/ACL/validador SIF reals: **11 PASS**; executa també **21 PASS** del signador/dispatcher. Transport HTTPS interceptat en memòria, PDO/claim doblats; no és HTTP/SQL/E2E.
- Lint dels cinc PHP modificats: **5 PASS**.
- Controls negatius sobre el runtime pare amb els nous fixtures: província **2 FAIL esperats**, confirmació **3 FAIL esperats**. Això demostra el defecte abans de la correcció.

PHP 8.3.6 amb mbstring; fonts selectives, sense clon complet. No sumar les reexecucions/fixtures agrupats com a noves proves E2E. Primera execució local incompleta per falta de fitxers del checkout selectiu: resolta recuperant dependències exactes abans de l'execució final; no és una regressió del repositori.

**SUPERADA PARCIALMENT** la validació de presència només amb trim descrita als talls anteriors. Transport consentiment/província ja implementat a #852/#944; no reclassificar-lo com a codi absent. Cap merge, rebase, desplegament, FTP, migració, dada real ni activació de flags. Pàgina/proxy continuen amb el 503 existent. UC-069 global conserva els altres pendents del dossier 04; aquest lot només tanca la presència mínima UC-128 a la seva frontera d'operador.
