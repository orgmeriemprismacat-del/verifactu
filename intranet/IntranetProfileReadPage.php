<?php

declare(strict_types=1);

/**
 * Self-profile, read only. This never dispatches the legacy Intranet::mostrarPage()
 * or the fiscal UC-001 ajax/mostrarMain.php endpoint.
 */
final class IntranetProfileReadPage
{
    public const ROUTE = '/perfil/mostra-perfil/';

    public static function sessionUser(): Usuari
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            throw new RuntimeException('Sessió no disponible', 401);
        }

        $raw = $_SESSION['usuari'] ?? null;
        if (!is_string($raw) || strlen($raw) > 65536) {
            throw new RuntimeException('Sessió d’usuari no vàlida', 401);
        }
        $user = @unserialize($raw, [
            'allowed_classes' => [Usuari::class, Text::class],
            'max_depth' => 64,
        ]);
        if (!$user instanceof Usuari || !$user->getUsuari() instanceof Text
            || !$user->getHashPass() instanceof Text
            || trim((string) $user->getUsuari()->get()) === '') {
            throw new RuntimeException('Sessió d’usuari no vàlida', 401);
        }

        return $user;
    }

    /** Only reads the current authenticated account: no user selector from GET. */
    public static function load(Usuari $user): array
    {
        $username = trim((string) $user->getUsuari()->get());
        if ($username === '') {
            throw new RuntimeException('Identitat no disponible', 401);
        }

        $connection = new ConnexioIntranet();
        try {
            $connection->connectarBD();
            $query = $connection->prepare(
                'SELECT NOM, COGNOMS, DEPARTAMENT, IMG_PERFIL, ROLS '
                . 'FROM usuaris WHERE USUARI = ? LIMIT 2'
            );
            $query->bind_param('s', $username);
            $query->execute();
            $query->store_result();
            if ($query->num_rows !== 1) {
                throw new RuntimeException('No es pot consultar el perfil', 503);
            }
            $query->bind_result($name, $surnames, $department, $image, $roles);
            if (!$query->fetch()) {
                throw new RuntimeException('No es pot consultar el perfil', 503);
            }
            $connection->closeStmt();

            $roleIds = self::roleIds(is_string($roles) ? $roles : '');
            $roleNames = [];
            if ($roleIds !== []) {
                $query = $connection->prepare('SELECT ID, ROL FROM rols');
                $query->execute();
                $query->bind_result($roleId, $roleName);
                while ($query->fetch()) {
                    $key = (string) $roleId;
                    if (in_array($key, $roleIds, true) && is_string($roleName) && trim($roleName) !== '') {
                        $roleNames[$key] = trim($roleName);
                    }
                }
                $connection->closeStmt();
            }

            $resolvedRoles = [];
            foreach ($roleIds as $id) {
                $resolvedRoles[] = [
                    'id' => $id,
                    'label' => $roleNames[$id] ?? ('Rol ' . $id),
                ];
            }

            return [
                'name' => is_string($name) ? $name : '',
                'surnames' => is_string($surnames) ? $surnames : '',
                'department' => is_string($department) ? $department : '',
                'image' => is_string($image) ? $image : '',
                'roles' => $resolvedRoles,
            ];
        } finally {
            $connection->desconectarBD();
        }
    }

    /** The role list comes from the database, not from hardcoded numbers. */
    public static function roleIds(string $serialized): array
    {
        $result = [];
        foreach (explode('|', $serialized) as $part) {
            $part = trim($part);
            if (preg_match('/^[0-9]{1,9}$/D', $part) !== 1 || (int) $part < 1) {
                continue;
            }
            $id = (string) (int) $part;
            $result[$id] = $id;
        }
        return array_values($result);
    }

    /**
     * The original DB stores an image URL. Refuse script/data URLs and
     * third-party hosts before placing it inside an HTML image attribute.
     */
    public static function safeImageUrl(string $url): string
    {
        $url = trim($url);
        if ($url === '') {
            return '';
        }
        if (str_starts_with($url, '/') && !str_starts_with($url, '//')
            && !str_contains($url, '\\') && !preg_match('/[\x00-\x1f]/', $url)) {
            return $url;
        }
        if (filter_var($url, FILTER_VALIDATE_URL) === false) {
            return '';
        }
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        if ($scheme !== 'https' || ($host !== 'prisma.cat' && !str_ends_with($host, '.prisma.cat'))) {
            return '';
        }
        if (parse_url($url, PHP_URL_USER) !== null || parse_url($url, PHP_URL_PASS) !== null) {
            return '';
        }
        return $url;
    }

    public static function render(array $profile): string
    {
        $escape = static fn (string $text): string =>
            htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        $name = $escape((string) ($profile['name'] ?? ''));
        $surnames = $escape((string) ($profile['surnames'] ?? ''));
        $department = $escape((string) ($profile['department'] ?? ''));
        $image = self::safeImageUrl((string) ($profile['image'] ?? ''));
        $photo = $image !== ''
            ? '<img src="' . $escape($image) . '" alt="Imatge de perfil" class="img-profile">'
            : '<div class="img-profile prisma-profile-placeholder" role="img" aria-label="Imatge de perfil no disponible">●</div>';

        $rolesHtml = '';
        foreach (($profile['roles'] ?? []) as $role) {
            if (!is_array($role)) {
                continue;
            }
            $id = (string) ($role['id'] ?? '');
            $label = (string) ($role['label'] ?? '');
            if (preg_match('/^[0-9]{1,9}$/D', $id) !== 1) {
                continue;
            }
            $rolesHtml .= '<span class="rols rol-' . $escape($id) . '">' . $escape($label) . '</span>';
        }
        if ($rolesHtml === '') {
            $rolesHtml = '<span class="prisma-profile-empty">Sense rols assignats</span>';
        }

        return <<<HTML
<main id="perfil" class="prisma-profile">
  <nav class="prisma-profile-breadcrumb" aria-label="Situació"><a href="/home/">Inici</a><span aria-hidden="true"> / </span><span>El meu perfil</span></nav>
  <section class="card card-blau prisma-profile-card" aria-labelledby="profile-heading">
    <div class="card-header"><h1 id="profile-heading">DADES DEL PERFIL</h1></div>
    <div class="card-body">
      <div class="prisma-profile-photo">{$photo}
        <button type="button" class="change-pass" disabled aria-describedby="password-pending">Canvi de contrasenya <span aria-hidden="true">🔑</span></button>
        <p id="password-pending" class="prisma-profile-hint">El canvi de contrasenya estarà disponible quan s'hagi habilitat el circuit segur d'actualització.</p>
      </div>
      <div class="prisma-profile-fields">
        <h2>DADES DE L'USUARI</h2>
        <dl>
          <div><dt>NOM</dt><dd>{$name}</dd></div>
          <div><dt>COGNOMS</dt><dd>{$surnames}</dd></div>
          <div><dt>DEPARTAMENT</dt><dd>{$department}</dd></div>
        </dl>
        <h2>ROLS</h2>
        <div class="prisma-profile-roles">{$rolesHtml}</div>
      </div>
    </div>
  </section>
</main>
HTML;
    }
}
