# Publicació i accés — 24/10/2026

**PASS:** commit inicial de l'auditoria `ad42a7ebb`, branca `audit/intranet-business-methods-facturacio-20261024`, push HTTPS completat a `orgmeriemprismacat-del/verifactu`. Cap canvi a `main`, merge o desplegament. Els commits posteriors d'aquest front només completen aquest registre de publicació i la descripció de PR.

**FAIL d'accés / PR NO CREADA:** ordre real executada:

```sh
gh pr create --repo orgmeriemprismacat-del/verifactu \
  --base main --head audit/intranet-business-methods-facturacio-20261024 \
  --draft --title 'Auditoria Intranet: negoci de factures, baixes i canvis de curs' \
  --body-file /tmp/intranet-business-pr-body.md
```

Resultat: exit 1, `Post "https://api.github.com/graphql": Forbidden`. La [descripció exacta preparada](PR-DRAFT.md) queda versionada; el fitxer temporal no és necessari per revisar-la. No hi ha número/URL de PR confirmada.

El servidor Git ha retornat aquest [enllaç per iniciar la PR de la branca](https://github.com/orgmeriemprismacat-del/verifactu/pull/new/audit/intranet-business-methods-facturacio-20261024). Si es crea manualment, marcar-la **draft** i utilitzar la descripció preparada. L'enllaç no és una PR existent.

Per completar la creació des de l'agent, l'entorn necessita accés permès a `api.github.com` per HTTPS; després cal revalidar l'autorització API del repositori (l'accés Git per si sol no la prova). No s'ha afegit cap PAT, copiat cap credencial ni canviat la política de xarxa en aquest front. El bloqueig observat és de l'API/proxy; **no** una denegació d'auto-review sobre el contingut de la PR.
