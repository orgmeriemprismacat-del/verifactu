# UC-004 · A004-P05 · Validació estricta de la petició SIF (10/10/2026)

**Estat: candidat NO INTEGRAT A MAIN / NO DESPLEGAT.** Complementa el dossier 00–02 de PR #298 i no substitueix les PR P06 #317/#343.

## Fonts i defecte

- Base exacta: main@d2f361a75d02f614915fb9db4f1d2b7a24b5816f.
- Abans del canvi: sif/public/api/factures/before-payment.php, blob 6601ecaccec85cd115fc6050c42df4582a203d40, línies 68–97 i 143–165.
- La conversió de entity_id mitjançant (int) admetia valors com "42rest" convertits a 42 o true convertit a 1. La conversió d'observations a (string) no comprovava el tipus real del JSON i podia generar avisos amb arrays.
- La PR #343 ja valida l'entrada al bridge intranet, però el límit de confiança SIF necessita validació pròpia. La PR #221 manté aquestes conversions permissives. Això és una troballa de codi versionat, **no una explotació en producció verificada**.

## Delta i traçabilitat

| Fitxer | Acció | Git blob |
|---|---|---|
| sif/public/api/factures/before-payment.php | Modificat: valida abans d'accedir a les BD llegades; conserva HMAC, rol, servei d'emissió i cua | 2019375a683b32c3fb1d02908fd378e45c5cf046 |
| sif/src/Service/InvoiceBeforePaymentHttpInputValidator.php | Afegit: valida versió, entity_id, observacions, acció i fingerprint sense coerció de tipus. La selecció continua validant-se al repositori. | 969b9f49092a83236c9645d910c2bb1cb7eb7c92 |
| sif/tests/Unit/InvoiceBeforePaymentHttpInputValidatorTest.php | Afegit: sis proves amb vectors vàlids/invàlids, valors multibyte i límit de 500 caràcters. | a9c0305ddab4e6abd78291527f421261c85ec157 |
| sif/tests/run-uc004-input-unit.php | Afegit: runner unitari sense DB; el runner global detecta també la classe de test. | 75e7d30cb0c5e5fe6b97b582dfbf60366d34aa03 |

No es toca original/, codi-drive/, web/, intranet/, intranet-alumne/, intranet-tutor/, documentacio-pendent-validacio/ ni cap servei compartit de facturació, pagament o Redsys. No s'ha fet cap trasllat en bloc.

## Seqüència A004-P05 desenvolupada en aquesta branca (no producció)

~~~mermaid
sequenceDiagram
  autonumber
  participant B as Bridge intranet (PR343; NO main)
  participant H as InternalApiAuthenticator (main)
  participant P as before-payment.php (aquesta branca)
  participant V as InvoiceBeforePaymentHttpInputValidator (aquesta branca)
  participant C as InvoiceBeforePaymentCommandService (main)
  participant F as InvoiceService (main)
  B->>P: POST signat UC004-V1
  P->>H: authenticate(rawBody, signedPath)
  H-->>P: Actor autenticat
  P->>P: Comprovar rol i scope
  P->>V: normalize(payload)
  alt Dades d'entrada incorrectes
    V-->>P: SifException 422
    P-->>B: 422; no prepara factura
  else Contracte acceptat
    V-->>P: action, entity_id, context, fingerprint
    P->>C: preview() o confirm()
    opt Només confirmació
      C->>F: issueInvoice()
      F-->>C: UUID idempotent
    end
    C-->>P: Resposta
    P-->>B: Resultat sense cobrament inicial
  end
~~~

És una representació contrastada de classes i crides versionades, no una prova HTTP real. El P06 documental depèn de PR #317 i #343.

## Proves i límits honestos

- En PHP 8.4.24: lint de tres fitxers nous, PASS. Git SHA de tres fitxers locals provats igual als blobs GitHub.
- **6/6 mètodes de tests PHP PASS** en entorn local acotat. Com que manca mbstring en aquest entorn, es va fer servir només localment un suport de mb_strlen compatible amb recompte Unicode amb preg_match_all. S'han recuperat SifException (blob 666b776e462322f5112b52908a178e9a026cc979) i Assert (blob d0d2e652fd7129cc9009d9fd1091e0ef1230721f) exactes de main i **6/6 PASS reexecutats** amb aquestes classes reals. **Cap suport temporal no s'ha pujat**.
- No executat encara: el runner dins d'un checkout real del repositori amb mbstring/Assert reals, lint de l'endpoint modificat, integració HTTP+HMAC, MySQL, CI, prova fiscal, E2E ni regressions P06.
- El validator no implementa el claim transversal EXCLUSIVE/ALLOCATED i no acredita cap conformitat PDF/QR.

## Quatre estats

| ORIGINAL | ACTUAL PRODUCCIÓ | DESENVOLUPAT | FINAL |
|---|---|---|---|
| Codi llegat immutable | **NO VERIFICAT** | Endpoint preexistent a main, correcció estricta a aquesta branca, tests locals acotats | HMAC+HTTP+MySQL+CI+P06+cobrament mateix UUID validats, sense doble emissió |

## Portes d'acceptació abans de merge

1. Executar php sif/tests/run-uc004-input-unit.php en checkout complet amb mbstring; php -l del endpoint i tests.
2. Provar HTTP signat amb identificadors malformats i assegurar error 422 sense efecte fiscal ni registre de cobrament.
3. Passar suites de servei, MySQL, regressions amb bridge PR #343 i endpoint P06 PR #317.
4. Revalidar el HEAD de main i el diff abans d'integrar; revisar compatibilitat amb els canvis de Codex i altres UC.
5. No desplegar a producció en aquesta actuació.

**Dictamen: IMPLEMENTAT EN BRANCA; PROVAT PARCIALMENT; VERIFICACIÓ INTEGRADA I DESPLEGAMENT PENDENTS.**
