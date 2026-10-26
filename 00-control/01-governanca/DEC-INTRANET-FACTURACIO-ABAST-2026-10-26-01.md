# DEC-INTRANET-FACTURACIO-ABAST-2026-10-26-01 — front de revisió de factures

- **Estat:** ACORDADA expressament per la responsable, 26/10/2026 (Europe/Madrid).
- **Font:** continuació de l’encàrrec «Auditoria i reconstrucció de mètodes de negoci de la Intranet — Facturació». Instrucció: «de moment podem deixar les baixes i canvis de curs per el seu cas dus i seguir nomes amb el que seria estrictament per aquest?». Aclariment immediatament anterior: la verificació d’entorn es farà quan es pengi el codi.
- **Abast:** front `feat/intranet-invoice-treatment-review-20261024`, dossier `INTRANET-FACTURACIO-NEGOCI-20261024` i reconstrucció d’«Anul·lar factura» com a consumidor dels serveis fiscals canònics.

## Regla i criteris de tancament

1. L’abast actiu és la revisió del tractament d’una factura: consulta immutable, fets/causa, proposta del servei propietari, confirmació autoritzada i resultat del circuit canònic corresponent. La proposta i la confirmació no es poden substituir per l’última classificació històrica consultada.
2. La implementació de baixes d’inscripció queda als UC-027/072; la de canvi de curs queda als UC-026/071, amb economia UC-006 quan pertoqui. Els seus JS, AJAX, adaptadors WEB, efectes acadèmics/Moodle i comunicacions **no formen part del desenvolupament ni dels criteris de tancament d’aquest front**. Es conserva l’auditoria i la traçabilitat per al traspàs, sense declarar resolts aquells casos. **Correcció documental d’ID:** el canvi complet és UC-071; la menció anterior UC-006 corresponia al servei econòmic, segons el catàleg contrastat i la [decisió de circuit comú](DEC-UC074-TANCAMENT-CIRCUIT-COMU-2026-10-26-01.md).
3. Una baixa o canvi pot ser una causa contextual d’una revisió fiscal, però aquesta pantalla no els executa, no en crea evidència fictícia i no substitueix les autoritzacions dels seus casos d’ús.
4. UC-074 manté la propietat de la classificació/proposta/aprovació. Aquest front consumeix el contracte real quan estigui disponible; no crea una segona API, un altre classificador ni un JSON d’aprovació inventat. L’execució de rectificatives reutilitza UC-005/#880; altres vies continuen als seus serveis propietaris. La devolució bancària és una operació separada.
5. La manca d’un contracte canònic consumible de proposta/confirmació és una dependència d’**implementació/integració**, no una prova d’entorn pendent. Es poden donar per implementats els blocs complets i provats localment, però no tot el recorregut fiscal mentre els seus controls continuïn deshabilitats sense aquesta integració.
6. Les proves locals pertinents formen part del desenvolupament. La verificació amb sessió, permisos, HMAC, BD i serveis de l’entorn real queda identificada com **NO EXECUTADA / AJORNADA fins que la responsable pengi el codi**. No impedeix continuar programant, ni permet ometre els controls backend o confondre fixtures amb validació real.
7. Aquesta decisió no autoritza merge, FTP, desplegament, migracions, activació de flags/pins ni ús de dades reals. Es manté l’autorització expressa exigida per a aquests passos.

## Motiu, alternatives i vigència

Concentrar el treball en la pantalla de factures i evitar que la reconstrucció dels fluxos acadèmics ampliï el front o dupliqui els seus propietaris. L’alternativa descartada és exigir completar baixes/canvis o verificar el hosting per poder acabar el codi d’aquesta pantalla.

**SUPERADA PARCIALMENT PER aquesta decisió:** la interpretació dels pendents de baixa/canvi del dossier inicial i de les explicacions de tancament com a requisits d’implementació d’aquest mateix front. Es preserven el contingut auditat, els SHA, les regles comercials i els defectes detectats com a evidència per als seus UC. No es modifica la decisió fiscal de 18/06/2026, el criteri de rols ratificat a #1296 o la immutabilitat fiscal.

## Traçabilitat i estat de lliurament

- [Dossier i abast vigent](../../documentacio/04-casos-us/INTRANET-FACTURACIO-NEGOCI-20261024/README.md).
- [Matriu dels mètodes, estat i propietari](../../documentacio/04-casos-us/INTRANET-FACTURACIO-NEGOCI-20261024/matriu-metodes.md).
- [Contracte de pantalla consumidora](../../documentacio/04-casos-us/INTRANET-FACTURACIO-NEGOCI-20261024/pantalles-i-contracte.md).
- **Codi base observat:** `ef96139a5d83a5c732a69c43f9cf431ecda1ed7a`; `main` observat `175bb506144a2b13223f310a83e5a79e8eb4536f`.
- **DOCUMENTAT:** decisió i enllaços actualitzats en aquesta branca; encara no integrada a `main`.
- **IMPLEMENTAT / PROVAT LOCALMENT:** mòdul de consulta dels lots 1–6, segons evidències ja publicades. Aquesta actualització d’abast només modifica documentació i no reexecuta ni amplia aquells resultats.
- **PENDENT D’IMPLEMENTACIÓ:** consumidor de proposta/confirmació/execució sobre el contracte canònic disponible; cap contracte nou aprovat aquí.
- **VERIFICACIÓ D’ENTORN / DESPLEGAMENT:** pendents, sense activació. La necessitat de validació fiscal material de cada tractament es manté quan correspongui.

Abans de l’edició s’han reconsultat `main` i les refs conegudes #1296/#1313/#880/#905/#908, sense canvi. Els diffs coneguts no toquen aquesta decisió ni els fitxers documentals del dossier. No s’ha pogut verificar l’inventari global d’OPEN ni crear PR via l’API GitHub, segons el límit d’accés ja documentat; no s’atribueix estat obert només per l’existència d’una ref.
