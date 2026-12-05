<?php

declare(strict_types=1);

namespace App\Settings;

use App\Entity\Setting;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Réglages de l'instance, avec leurs valeurs par défaut. Une valeur absente de la base vaut le défaut.
 */
final class Settings
{
    public const string PUBLIC_URL = 'publicUrl';
    public const string ATTRIBUTION = 'attribution';
    public const string CORS_ORIGINS = 'corsOrigins';
    public const string CACHE_MAX_AGE = 'cacheMaxAge';
    public const string GEOFABRIK_URL = 'geofabrikUrl';
    public const string JAVA_MEMORY = 'javaMemory';
    public const string BUILD_THREADS = 'buildThreads';
    public const string KEEP_SOURCES = 'keepSources';

    public const array DEFAULTS = [
        self::PUBLIC_URL => '',
        self::ATTRIBUTION => '',
        self::CORS_ORIGINS => ['*'],
        self::CACHE_MAX_AGE => 86400,
        self::GEOFABRIK_URL => 'https://download.geofabrik.de',
        self::JAVA_MEMORY => '',
        self::BUILD_THREADS => 0,
        self::KEEP_SOURCES => true,
    ];

    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    /** @return array<string, mixed> */
    public function all(): array
    {
        $values = self::DEFAULTS;
        foreach ($this->em->getRepository(Setting::class)->findAll() as $setting) {
            if (\array_key_exists($setting->getName(), self::DEFAULTS)) {
                $values[$setting->getName()] = $setting->getValue();
            }
        }

        return $values;
    }

    public function string(string $name): string
    {
        $value = $this->all()[$name] ?? null;

        return \is_string($value) ? $value : '';
    }

    public function int(string $name): int
    {
        $value = $this->all()[$name] ?? null;

        return \is_int($value) ? $value : 0;
    }

    public function bool(string $name): bool
    {
        return true === ($this->all()[$name] ?? null);
    }

    /** @return list<string> */
    public function strings(string $name): array
    {
        $value = $this->all()[$name] ?? null;

        return \is_array($value) ? array_values(array_filter($value, \is_string(...))) : [];
    }

    public function set(string $name, mixed $value): void
    {
        if (!\array_key_exists($name, self::DEFAULTS)) {
            throw new \InvalidArgumentException('Réglage inconnu : '.$name);
        }
        $setting = $this->em->find(Setting::class, $name);
        if (null === $setting) {
            $this->em->persist(new Setting($name, $value));
        } else {
            $setting->setValue($value);
        }
    }
}
