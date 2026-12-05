<?php

declare(strict_types=1);

namespace App\Tiles;

/**
 * Jeton d'aperçu de la console : donne accès à UN jeu de tuiles (même protégé) pendant une durée limitée,
 * sans créer de clé. Forme : atp_<expiration unix>_<HMAC-SHA256(secret, slug|expiration) en base64url>.
 * Le secret est propre à l'instance (<données>/runtime/preview.key) et recopié dans la configuration
 * du serveur de tuiles.
 */
final class PreviewToken
{
    public const string PREFIX = 'atp_';
    public const int TTL = 3600;

    public static function issue(string $secret, string $slug, int $expiresAt): string
    {
        return self::PREFIX.$expiresAt.'_'.self::sign($secret, $slug, $expiresAt);
    }

    public static function verify(string $secret, string $token, string $slug, int $now): bool
    {
        if ('' === $secret || 1 !== preg_match('/^atp_(\d{10})_([A-Za-z0-9_-]{43})$/', $token, $m)) {
            return false;
        }
        $expiresAt = (int) $m[1];

        return $expiresAt >= $now && $expiresAt <= $now + 2 * self::TTL
            && hash_equals(self::sign($secret, $slug, $expiresAt), $m[2]);
    }

    private static function sign(string $secret, string $slug, int $expiresAt): string
    {
        $mac = hash_hmac('sha256', 'preview|'.$slug.'|'.$expiresAt, $secret, true);

        return rtrim(strtr(base64_encode($mac), '+/', '-_'), '=');
    }
}
