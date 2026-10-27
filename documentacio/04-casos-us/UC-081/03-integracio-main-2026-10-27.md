# UC081 · Integració autoritzada a main

Autorització expressa «integra amb el main doncs», 27/10/2026,
DEC-UC081-INTEGRACIO-MAIN-2026-10-27-02 al registre canònic.

Main reconsultat per fetch: `1597450897953a9b8f4252aebec943292a21376b`.
És ancestre dels dos commits propietaris revisats:

- `9d8af4e8a`: replay OPEN vinculat al journal original, evidència i actor.
- `9cba5e8c4`: versió consultada exigida al panell, comparació sota lock,
  binding atòmic i regressions MySQL/HTTP/navegador.

Cap delta nou de main ni conflicte de composició. Els 13 hashes del manifest
de continuació coincideixen amb les fonts presents abans de publicar.
S'han revisat els cinc paths de runtime i els callers existents; es preserven
la compatibilitat interna, les transaccions, els guards de replay/cicle,
les flags OFF i les proteccions de sessió/rol/CSRF/HMAC.
No s'ha inclòs codi d'altres branques ni `original/`, `codi-drive/`, secrets,
work/, noves dependències operatives o migracions.

Proves del mateix codi: 169 MySQL, 24 atòmiques MySQL, 19 HTTP amb
sessió/HMAC/CSRF i 10 recovery HTTP correctes; 48 amb PDO simulat,
59 Node DOM/HTTP, quatre escenaris Chromium sintètics i nou lints PHP.
[Fonts exactes i resultats](../../05-proves-i-evidencies/UC-081/2026-10-27-completion/README.md).
No s'atribueix CI remot PASS a aquests resultats locals.

Estat d'aquesta entrada abans de publicar: candidata revisada i autoritzada
per a fusió ordinària amb SHA esperat. El número de PR i el resultat efectiu
de la fusió es registraran després de la resposta de GitHub; aquesta frase
no acredita encara la fusió.

Desplegament, hosting, configuració de rols i activació continuen separats.
