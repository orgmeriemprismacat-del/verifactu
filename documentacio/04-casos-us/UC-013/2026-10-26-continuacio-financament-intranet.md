# UC-013 — continuació del finançament a Intranet, 26/10/2026

**IMPLEMENTAT localment i PROVAT en l'abast indicat. UC global encara oberta.**

Encàrrec: «acabar amb la implentació del cas d'us uc-013». Baseline local
`802fb3dc2` i branca de treball `feat/uc013-intranet-financing-20261026`.
No s'ha fet merge, push, desplegament, migració ni activació de flags.

## Regles i abast

S'apliquen DEC-GOV-2026-10-11-01, DEC-FRAC-2026-10-11-04/05,
DEC-SIF-2026-10-12, DEC-USOC-JASOM-SALDOS-2026-10-15-01 i les decisions
USOC de tarifa/conveni del 16/10. No es modifica cap regla comercial, preu,
receptor, qualificació fiscal ni distribució entre pagadors. Es reutilitzen
els serveis SIF existents. **PENDENT VALIDACIÓ FISCAL** dels supòsits que ja
la requerien; la promoció d'una interfície no resol aquesta validació.

SUPERADA PER aquest increment, exclusivament quant als paths locals de codi,
la descripció del dossier del 14/10 que marca absent el proxy de finançament
canònic. El client `intranet/SifInternalUsocClient.php` ja existia al baseline;
no s'ha substituït ni duplicat. La precisió del servei d'alumne i els productors
de Secretaria també han evolucionat al baseline: els pendents històrics no
s'han de prendre com un inventari executable actual.

## Implementació

- `intranet/alumnes-usoc-financament.php`: consulta, factura d'entitat,
  registre de cobrament, conciliació i pla de canvi/baixa. Autorització de
  lectura abans d'emetre HTML/token, GET explícit, flag desactivada per defecte
  i recursos/endpoint del mateix origen.
- `intranet/ajax/alumnes/usocFinancament.php`: proxy POST de formulari, amb
  sessió validada, origen, CSRF, permís d'edició per a mutacions i actor/rols
  derivats del servidor. Quotes exactes i identificadors sense truncament.
- `intranet/ajax/alumnes/sifUsoc.php`: connexió JSON del modal existent de
  Consulta alumne. Mateixes garanties; usa el token lifecycle que la pàgina
  canònica ja genera. Preserva l'acció de baixa delegada al SIF, que continua
  exigint els seus scopes i aprovacions fiscals independents.
- `intranet/LegacyUsocContext.php`: adapta `LegacyInvoiceReadContext` existent,
  reutilitzant validació de credencials/rols actuals, deserialització limitada
  i permís de `/alumnes/mostrar-alumne/`. No promociona un segon bootstrap
  de sessió ni el monòlit legacy.
- `intranet/UsocInput.php`: només strings/enters per a imports, màxim dues
  decimals i deu dígits enters, import positiu; IDs enters positius sense
  overflow i CSRF amb comparació constant-time.
- JS canònics `alumnes-usoc-financament.js` i
  `alumnes-mostrar-alumne-usoc.js`: URLs relatives, imports sense arrodoniment,
  IDs del DOM conservats com strings, timestamp amb segons i missatge que
  dirigeix a Reconciliar quan el cobrament ja existeix però falta conciliació.
- `UsocEntityPaymentService`: comprova cèntims exactes abans del repositori,
  també per callers interns/CLI; conserva els àlies monetaris llegats del
  builder (`amount`, `import`, `pagament`), l'emissió separada del cobrament
  i la recuperació per conciliació.
- `preview-usoc-entity.php`, `preview-redsys-usoc.php`,
  `process-redsys-usoc.php` i `process-usoc-entity-payment.php`: s'elimina
  l'arrodoniment previ per float; s'usa `DecimalAmount`.

El pla lifecycle de la pantalla **no executa** un canvi de curs. No s'ha
connectat l'executor fiscal de canvi per una via nova ni s'han promogut els
mutadors acadèmics legacy. La baixa delegada tampoc acredita l'handoff
acadèmic complet.

## Procedència i dependències

Promoció selectiva de cinc fitxers de `codi-drive/intranet-actual/`, adaptats;
`original/` i `codi-drive/` romanen intactes. El nou context és un adaptador de
codi canònic actual, no una còpia del deserialitzador històric.

Les dependències directes ja presents són `LegacyInvoiceReadContext`,
`LegacyInvoiceReadAuthorization`, `LegacyInvoiceMutationAuthorization`,
`SifAuthenticatedActor`, `SifInternalUsocClient`, `inc/comprovarSessio.php`,
`Intranet.php`, `Usuari`, `Text`, `ConnexioWeb` i `ConnexioIntranet`.
`Intranet.php` conserva les seves dependències `IntranetProva.php` i
`LegacyConnexioWeb.php`; no s'ha reauditat tot el seu contingut transitiu.
El manifest de procedència associa SHA-256 de font i destí; **no és un manifest
de release ni una certificació de completitud de la intranet**.

## Proves i límits

[Evidència amb sortides reals i SHA-256](../../05-proves-i-evidencies/uc013-2026-10-26/resultats.json).

PHP 8.4.27 en contenidor `php:8.4-cli`; Node per a sintaxi JS. Proves:

```sh
php intranet/tests/test-uc013-financing-boundary.php
php sif/tests/run-uc013-payment-input-no-db.php
php sif/tests/run-uc013-decimal-no-db.php
php sif/tests/run-uc013-entity-input-no-db.php
php sif/tests/run-uc013-permissions-no-db.php
php sif/tests/run-uc013-usoc-s-mode-no-db.php
php sif/tests/run-uc013-claim-boundary-pure.php
```

La prova nova d'Intranet executa els dos controladors PHP reals per HTTP local,
amb fixtures de sessió i client signat; usa les classes reals d'input, actor,
origen i permís d'edició. Comprova imports, identitat de servidor, POST,
CSRF, origen aliè, sessió invàlida i manca de permís. Els rebutjos no arriben
al client. No prova el bootstrap de sessió contra BD ni un HMAC HTTP real.
La regressió de pagament exerceix el servei real amb imports invàlids abans
del repositori i executa els scripts reals en subprocessos amb inputs invàlids.

Workflow dedicat `.github/workflows/uc013-intranet-offline.yml` preparat;
**CI remota no executada**. Sense MySQL, navegador real, Redsys, SMTP,
PDF/QR/AEAT o verificació de hosting. Cap servei extern ha rebut factures,
pagaments ni notificacions.

## Pendents de tancament global

1. Reconciliar el wiring de canvi de curs, constructors, aprovació fiscal
   UC-074, checkpoints i handoff acadèmic de #826 amb el codi actual. L'executor
   conservat no és per si sol una API de canvi completa.
2. Executar la doble factura i pagaments parcials/finals en MySQL aïllat,
   incloent interrupcions, replays i concurrència entre escriptors.
3. Verificar en conjunt WEB → PAY → callback/worker → dues factures →
   documents/relacions/notificacions i consumidors del canal Intranet.
4. Completar la validació fiscal per caller que el dossier ja requereix i
   la configuració del mateix entorn, permisos i dades de conveni reals.

Aquests punts impedeixen declarar la UC global acabada. No es confon codi
local preparat amb integració a main, validació fiscal o desplegament.
