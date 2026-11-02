<?php
declare(strict_types=1);

/** Navigation only: existing authenticated campus flow authorizes the upload. */
final class Uc111EvidencePortalHandoff
{
    public static function url(): ?string
    {
        if (getenv('UC111_PORTAL_EVIDENCE_ENABLED') !== '1') return null;
        $environment = getenv('SIF_ENV');
        $origin = getenv('PRISMA_CAMPUS_EXPECTED_ORIGIN');
        if (!in_array($environment, ['development','preproduction','production'], true)
            || !is_string($origin)
            || (($environment === 'production') !== ($origin === 'https://campus.prisma.cat'))) {
            return null;
        }
        $parts = parse_url($origin);
        if (!is_array($parts) || ($parts['scheme'] ?? null) !== 'https'
            || !is_string($parts['host'] ?? null) || $parts['host'] === ''
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])
            || isset($parts['path']) || isset($parts['query']) || isset($parts['fragment'])
            || $origin !== 'https://' . $parts['host']
            || preg_match('/^[a-z0-9](?:[a-z0-9.-]*[a-z0-9])$/D', $parts['host']) !== 1
            || str_contains($parts['host'], '..')) {
            return null;
        }
        // This existing portal uses the same /intranet-alumnes/ installation
        // path as its canonical course-payment and document pages.
        return $origin . '/intranet-alumnes/titulacio-docent-novell.php';
    }
}
