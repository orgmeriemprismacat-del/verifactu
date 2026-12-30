# FAC044 · Revalidació 30/12/2026 · sessió i errors de la pantalla

Base del contrast auditat: `f59241708f74707cc70daeb00ef056d3b6563d55`; base de la PR: `2d466bd51e8fa13c85b679ea87eddd82bbaaa029`. Meriem informa haver desplegat els nou fitxers de les correctives anteriors. No s'infereix un desplegament dels blobs al hosting a partir de l'afirmació. No es requereixen els 15 expedients de proves.

## Observat físicament a DEV (abans del candidat)

- GET /facturacio/gestio-devolucions/: **401**, `FAC044_SESSION_REVALIDATION`, ref `cf3725286ce0a7a2` després de recarregar.
- GET /: formulari d'accés real. POST d'accés: **403**, `DEV_ACCESS_CSRF_REQUIRED`; no s'ha tramitat la credencial ni s'ha obert el portal. El formulari va estar obert un període llarg durant l'autorització segura; això és compatible amb una sessió/csrf caducats, no prova un defecte en la comprovació de CSRF ni en PAY. No hi ha reintents automàtics de login ni ús d'una altra sessió.
- No s'ha pogut verificar la baixa 125458, el PDF o les accions amb casos natius després dels nou fitxers. No s'han creat expedients, reserves, rectificatives ni moviments. Sense phpMyAdmin.

## Correctiva tècnica implementada

- Accés FAC044 GET: conservar HTTP 401 i diagnòstic original; presentar el shell d'accés no autenticat amb enllaç a la portada i advertiment de verificar l'historial abans de repetir una acció. Cap redirecció POST, concessió de permís, substitució de la sessió ni canvi del límit temporal.
- Accés DEV HTML: un POST amb CSRF invàlid continua en 403, abans del login; mostra un enllaç per obrir un nou GET. La configuració de credencial, bootstrap, POST no HTML i preparació mantenen el comportament anterior.
- FAC044 client: de les respostes HTTP fallides de justificants, decisions, consulta factura/PDF i alta ordinària, mostrar només el diagnòstic fix ja emès per la frontera (codi FAC044 i referència hexadecimal). Diferenciar sessió 401. Alta: no intentar llegir JSON obligatori en errors HTTP buits. Es mantenen exactament els bloquejos i missatges conservadors de relectura si una ordre pot haver tingut efecte.
- Actualització de prova estàtica obsoleta `fac044-original-tpv-static.cjs`: exigeix l'abast natiu únic i guard de retenció després de DEC-FAC044-DISPOSICIO-INTRANET-2026-12-28-04 i DEC-FAC044-RECTIFICACIO-SALDO-2026-12-28-05. No canvia cap política de negoci ni prova una operació real.
- Decisions vigents: DEC-INTRA-COMMON-BROWSER-AUTH-2026-12-25-01, DEC-INTRA-SHELL-COMU-2026-12-25-01, DEC-FAC044-ACCIO-INTRANET-2026-12-28-03, DEC-FAC044-INDIVIDUAL-RECTIFICACIO-2026-12-30-01. Sense nova decisió fiscal.

## Provat localment

- 9 suites Node de presentació/contracte INTRA (inclou nova sessió/diagnòstic) i 3 estàtiques PAY.
- 6 suites PHP WASM 8.5 de contracte pur PAY (direct receipt, operator, mass rectification/free retention, native disposition, native reduction, original TPV) i 1 INTRA (16 assercions factura contextual). Sense BD ni crides a serveis.
- Lint PHP WASM de 10 fitxers, incloent els serveis de rectificativa i baixa als nou fitxers, i node --check dels JS.
- No es modifica el bootstrap pinçat `comprovarSessio.php` ni `SifInvoiceReadContext.php`.

## Desplegament i acceptació

Només INTRANET DEV: publicar `app/IntranetDevAccess.php`, `app/pages/gestio-devolucions.php`, `public/js/gestio-devolucions.js` des de la fusió. Les proves i aquest document no es publiquen per FTP. Cap flag, migració, pin, credencial o cron nou. Reobrir la portada amb una sessió nova; verificar cua, cerca, fitxa, factures originals/rectificatives i previsualització PDF. Verificar cada acció econòmica amb el cas natiu corresponent i el seu fet real, sense inventar baixa, motiu, justificants o retorn; no executar el banc des de la pantalla.

**IMPLEMENTAT** al candidat; **PROVAT** localment; **VERIFICAT** només el 401/403 previ; **DESPLEGAT/QA DEV nou NV**. No GO de tot el circuit fins a la verificació HTTP/BD real. El perímetre complex ajornat es manté.
