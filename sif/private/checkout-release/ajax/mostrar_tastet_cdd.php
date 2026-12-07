<?php
declare(strict_types=1);
require_once (is_file(__DIR__ . '/../../app/PrismaWebLayout.php')
    ? __DIR__ . '/../../app/PrismaWebLayout.php'
    : __DIR__ . '/../PrismaWebLayout.php');
require_once PrismaWebLayout::path('inc/PublicPrismaSummary.php');

// Transitional JSON adapter for already-cached CDD clients.
// This owns no course queries or modal markup. The canonical endpoint is
// /ajax/mostrar_tastet.php, which renders the same summary for every context.
PublicPrismaSummary::respondLegacyJson();
