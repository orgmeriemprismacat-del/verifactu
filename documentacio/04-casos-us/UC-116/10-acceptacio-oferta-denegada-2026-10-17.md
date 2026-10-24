# UC-116 · Contracte d'acceptació d'oferta denegada — 17/10/2026

**Baseline revalidat:** main `489c2bcff4a1dae1b95c369c171e817f199a1142`. **Base de la candidata:** #1049 @ `fcf21879006a4685ba58cd8cbd0f9cbce8799f3c` (apilada sobre #972/#958). **Estat: codi parcial en branca, NO-GO, no integrat ni desplegat.**

## Regla i dependències
La fitxa històrica UC-116 v2.2 conserva DEC116-01…05: decisió manual de Secretaria, no cobrar documental pendent, conservar la mateixa inscripció després de denegació i oferir preu Alumne PrisMa quan acreditat o ordinari en cas contrari. El registre DEC-UC020-FALLBACK no autoritza convertir errors tècnics en denegació. No s'han creat permisos, preus, ni decisions fiscals nous; final de mes/retenció i matriu d'accés continuen pendents. Original i codi-drive intactes.

El projector de #1049 escriu `discount_documentary_projection` amb `STATE=AWAITING_RECONFIRMATION` després de `REJECTED`; això **no modifica** `inscripcions.VALID_DESC`, `TIPUS_DESC`, `A_PAGAR`, ni cobra. Nova classe `DiscountEvidenceDenialAcceptancePolicy`: barrera pura per al futur POST d'acceptació autenticat. Exigeix matrícula/IDPAG/identitat validada, tipus documental original 5–8, `VALID_DESC=0`, cap cobrament ni factura, decisió `REJECTED`, oferta amb ID/UUID/estat coherent, preu original inalterat i **tarifa vigent recomputada pel backend** idèntica en cèntims al snapshot; una reconfirmació positiva ha de ser explícita. Rebutja canvis de titular, preu, estat o request. Retorna només el pla que el writer haurà de verificar de nou sota lock.

## Llindar de seguretat i recuperació
La classe **NO** implementa autenticació de la pantalla, no fa UPDATE, no activa el pagament, no prepara Redsys ni emet factura. El consumidor propietari haurà d'usar el rebut UC107 V2/identitat, CSRF i sessió, comprovar sota lock la nova tarifa AP/ordinària, conservar la matrícula i escriure journal d'acceptació atòmic. La frontera de #996 ha de bloquejar fins a aquest checkpoint verificat. L'absència de la pantalla i consumidor continua bloquejant UC-116 E2E. Això evita una segona implementació competidora als handlers WEB de #950/#963 o Secretaria de #1004/#906/#915.

## Proves i classificació
Nou runner `sif/tests/run-uc116-denial-acceptance-pure.php`, 30 escenaris declarats de vinculació i denegació (sintètics). **NO EXECUTAT en aquesta sessió** sobre PHP real ni MySQL; cap CI PASS atribuït. La seva presència en branca no equival a E2E, aprovació de política o funcionalitat completa. Les proves DEV/PRE, configuració d'actors, schema físic, flags, autoritzacions, retenció, còpies antigues i SMTP estan expressament ajornades. Cap merge, FTP, deploy ni migració executada.

**Classificació dels fitxers:** els dos nous (policy i runner) són implementació nova en branca; projecció #1049 pendent d'integració; custòdia #958/#972 pendent; bloqueig de cobrament #996 pendent; JS WEB #950/#963 i pantalla Secretaria ja tenen propietari, no modificats. Històric preservat, cap promoció documental automàtica.
