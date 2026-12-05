<?php

declare(strict_types=1);

/*
 * Point d'entrée du serveur de tuiles (/tiles, /styles, /fonts). Volontairement hors noyau Symfony :
 * une tuile ne coûte qu'un autoload, une lecture de configuration (APCu) et une lecture de fichier.
 */

use App\Tiles\RuntimeConfig;
use App\Tiles\TileServer;
use Symfony\Component\HttpFoundation\Request;

require dirname(__DIR__).'/vendor/autoload.php';

$env = static function (string $name, string $default): string {
    $value = $_SERVER[$name] ?? $_ENV[$name] ?? getenv($name);

    return is_string($value) && '' !== $value ? $value : $default;
};

$dataDir = $env('ATLAS_DATA_DIR', dirname(__DIR__).'/var/data');
$assetsDir = $env('ATLAS_ASSETS_DIR', dirname(__DIR__).'/var/assets');

$server = new TileServer(RuntimeConfig::load($dataDir.'/runtime/config.json'), $assetsDir);
$request = Request::createFromGlobals();
$response = $server->handle($request);
$response->prepare($request);
$response->send();
