#!/usr/bin/env bash
set -euo pipefail
root="$(cd "$(dirname "$0")/../.." && pwd)"
php -l "$root/intranet/SifLegacyInvoiceMutationGuard.php"
php -l "$root/intranet/SifAuthenticatedActor.php"
php -l "$root/intranet/tests/test-uc007-legacy-relation-mysqli.php"
php -l "$root/intranet/tests/test-uc001-legacy-id-range.php"
php "$root/intranet/tests/test-uc007-legacy-relation-mysqli.php"
php "$root/intranet/tests/test-uc001-legacy-id-range.php"
php -l "$root/intranet/Uc001LegacyRelationProfile.php"
php -l "$root/intranet/cli/uc001-legacy-relation-profile.php"
php -l "$root/intranet/tests/test-uc001-legacy-relation-profile.php"
php "$root/intranet/tests/test-uc001-legacy-relation-profile.php"
