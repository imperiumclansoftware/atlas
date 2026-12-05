<?php

declare(strict_types=1);

// Routeur du serveur PHP intégré, pour le développement seulement (php -S 127.0.0.1:8020 bin/dev-router.php) :
// reproduit le partage fait par Caddy en production entre l'API Symfony et le serveur de tuiles.
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$public = dirname(__DIR__).'/public';
if (preg_match('#^/(tiles|styles|fonts)(/|$)#', $path)) {
    require $public.'/tiles.php';

    return true;
}
$_SERVER['SCRIPT_FILENAME'] = $public.'/index.php';
require $public.'/index.php';

return true;
