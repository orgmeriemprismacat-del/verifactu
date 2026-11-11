# DEC-UC006-INTRA-REVOCACIO-MENU-ACL-2026-11-10-01

**Estat:** ACORDADA expressament per al menú i la política de permisos el 10/11/2026. Els controls auxiliars preexistents de deute de baixa es conserven sense activar-los automàticament.
**Origen:** accepta la jerarquia Facturació → Gestió de pagaments → Anul·lar enllaç de pagament i demana integrar-la a la intranet nova, actualitzar apartats i gestionar permisos exclusivament amb el sistema de rols de la intranet.
**Relacions:** DEC-UC006-BAIXA-DEUTE-CURS-2026-10-12-01, UC-006/015/016/021, issue #741 i #702, PR #747.

## Problema i context

La pantalla /facturacio-sif-bloquejar-enllac.php ja existeix, però està aïllada de la carcassa DEV, no és al menú i imposa variables d'entorn de rols en paral·lel amb la taula apartats. Exigeix un objecte serialitzat de sessió legacy que el login nou no genera i el preflight no valida la parella inscripció-IDPAG.

## Decisió acordada i abast

- El catàleg intra_dev.apartats és l'autoritat de permisos. La ruta serà filla de Gestió de pagaments, fill de Facturació existent, amb una única entrada al menú, el mateix shell, la mateixa sessió i els mateixos estils PrisMa.
- Per visualitzar i executar la revocació es comprova al servidor que l'usuari tingui un rol numèric permès a ROLS_VISUALITZAR **i** un rol a ROLS_EDITAR de la ruta exacta. El POST repeteix el control, revisa CSRF i origen i revalida les credencials i rols actuals des de la BD.
- El servei intern signa el permís comprovat a INTRA amb HMAC, enviant l'afirmació INTRANET_PAYMENT_LINK_REVOCATION_GRANTED. SIF comprova aquesta afirmació i **torna a validar de manera independent** l'actor i els camps ROLS_VISUALITZAR i ROLS_EDITAR a la BD intra_dev mitjançant la connexió de lectura existent SIF_LEGACY_INTRANET_DB. Això impedeix que una altra aplicació que comparteixi l'HMAC inventi un rol i el doni per vàlid. La manca de connexió o una ambigüitat bloqueja l'operació, sense modificar cap registre. SIF rebutja PAYMENT_CHANNEL.
- Alta inicial **només** per a SUPERADMIN existent (rol identificat per la BD, mai per un ID inventat). La responsable pot donar permisos a Secretaria, Facturació o altres rols amb el gestor d'accessos existent; el submenú i els pares han de ser visibles per al rol escollit. Una segona execució del SQL no sobreescriu les decisions posteriors de permisos.
- Els originals Intranet.php i IntranetProva.php ja consulten apartats per URL quan cal el permís d'edició; la intranet DEV té un gateway PHP directe canònic, així que no s'afegeix un dispatch nou al monòlit històric.
- No es canvia el cicle de cobraments: revocar un IDPAG no esborra matrícula, deute, factura, rectificativa, cobrament confirmat ni causa un CHARGE nou. Les notificacions Redsys tardanes amb resultats bancaris es concilien/REVIEW. El canvi de pagador de grup continua sent atòmic, no una revocació manual PAYER_TRANSFER.
- **Compatibilitat preservada:** els controls preexistents de consulta/preparació de deute de baixa, publicació i anul·lació d'enllaç nou es mantenen a la mateixa pantalla; l'ACL d'INTRA DEV substitueix també els whitelists de rols d'entorn per a aquestes accions. Les condicions SIF_WITHDRAWAL_DEBT_AUTHORIZATION_ENABLED i SIF_WITHDRAWAL_DEBT_LINK_ISSUANCE_ENABLED continuen com a **gates operatius** de preparació i publicació (no són permisos de rol). **La cancel·lació d'un enllaç que ja s'ha emès no queda bloquejada si posteriorment es desactiva la publicació:** només exigeix autorització actual, estat revocable sense resultat bancari i entorn SIF DEV/TEST. L'activació funcional i la fiscalitat d'aquest subflux **no** han estat aprovades en aquesta PR.
- Per DEV/TEST, el checkout comprova els bloquejos persistents fins i tot si el vell rollout SIF_PAYMENT_LINK_REVOCATION_ENABLED és OFF; la BD i l'entorn han de seguir aïllats. El valor SIF_ENV i les credencials HMAC són controls tècnics, no nous rols d'intranet.

## Alternatives rebutjades

- Una llista de rols en runtime-secrets.ini: duplica la política del catàleg apartats.
- Un full HTML separat del portal: trenca el menú i l'estètica comuns.
- Exigir sessió Intranet legacy: incompatible amb el login DEV revisat.
- Donar permisos d'edició a Secretaria/Facturació/Administració sense una aprovació explícita dels rols particulars: ampliació innecessària.

## Estat d'entrega i evidències

- **DOCUMENTAT:** aquest acord i el registre de decisions, a la branca de la PR.
- **IMPLEMENTAT:** codi i SQL a la branca fix/intra-dev-payment-link-admin-rbac-20261110.
- **PROVAT:** les suites de regressió estan preparades, però encara no executades en un runtime PHP/MySQL complet.
- **VERIFICAT:** revisió del codi i contractes de la nova ruta; manca prova HTTP, BD, Redsys i callback tardà.
- **DESPLEGAT:** no; la PR o el merge no executen SQL, FTP ni operacions sobre enllaços reals.
- **NO-GO PRE/PROD:** cal preflight/migracions SIF a sif_dev, SQL intra_dev, prova positiva/negativa de permisos, prova de revocació PENDING i reintents, comparació de factures/pagaments, concurrència/callback tardà i aprovació independent.

No modifica cap regla fiscal ni l'exigibilitat del deute de baixes; mantenir PENDENT VALIDACIÓ FISCAL per casos de baixa amb canvis de pagador i rectificatives.
