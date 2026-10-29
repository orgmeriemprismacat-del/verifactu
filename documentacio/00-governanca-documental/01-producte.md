# 01 · Documentació de producte

**Finalitat:** explicar a l'entitat usuària i als responsables operatius **què fa realment** el SIF PrisMa, en quins processos intervé i com s'utilitza. No és una història de PR ni una auditoria de codi.

## Fonts existents a revisar

| Font actual | Utilitat | Estat d'aquest índex |
| --- | --- | --- |
| [Arquitectura i separació WWW/PAY](../01-arquitectura-i-context/SEPARACIO-WWW-PAY-2026-10-11.md) | Context i límits entre canals | Candidata; revisió de versió i entorn pendent |
| [Visió global ecommerce/intranet/SIF](../../documentacio-pendent-validacio/02-context-i-estat-actual/12-documentacio-sistema-ecommerce-intranet-sif.md) | Explicació del sistema per a tercers | Històrica / pendent de revalidació |
| [Estat funcional i pantalles previstes](../../documentacio-pendent-validacio/04-estat-final/15-estat-final-sistema.md) | Disseny objectiu, **no evidència d'implementació** | Històrica / TO-BE |
| [Manual operatiu intern](../../documentacio-pendent-validacio/05-governanca-operacio/22-manual-operatiu-intern.md) | Base per a un futur manual de producte | Històrica / pendent |
| [Dossiers de casos d'ús](../04-casos-us/) | Font detallada del comportament, no manual d'usuari directe | Selecció posterior a les verificacions |

## Dossier de producte que es prepararà després del primer E2E

- Fitxa de producte i abast de la versió desplegada, canals i actors.
- Arquitectura de conjunt orientada a producte: WEB, PAY/SIF, intranet i relació amb AEAT.
- Descripció funcional real: compra, pagament, factures, consulta, correccions, notificacions i gestió d'incidències dins l'abast verificat.
- Manuals per rol amb pantalles i procediments operatius verificats.
- Límits coneguts, operacions excloses, errors visibles i recuperació per operadors.
- Registre de versions **publicades**, no llista de PR candidates.

**No promocionar ara:** textos `estat-final` que descriuen només TO-BE; captures no verificades; manuals que assumeixen una integració pendent; llistes de 142 UC com a substitut d'un manual. L'estat de desenvolupament i les proves continuen separats de la documentació per a usuari.
