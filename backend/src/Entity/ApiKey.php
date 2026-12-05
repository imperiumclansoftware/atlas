<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\ApiKeyRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * Clé d'accès aux jeux de tuiles protégés. Seule l'empreinte SHA-256 est conservée (la clé, 32 octets
 * aléatoires, n'est montrée qu'une fois à la création) ; le préfixe sert à la reconnaître dans la liste.
 */
#[ORM\Entity(repositoryClass: ApiKeyRepository::class)]
class ApiKey
{
    public const string PREFIX = 'atl_';

    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    private Uuid $id;

    #[ORM\Column(length: 64, unique: true)]
    private string $hash;

    #[ORM\Column(length: 16)]
    private string $hint;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $revokedAt = null;

    /**
     * @param list<string>|null $tilesets slugs autorisés, null = tous les jeux
     * @param list<string>      $origins  origines navigateur autorisées, vide = liste globale des réglages
     */
    public function __construct(
        #[ORM\Column(length: 80)]
        private string $name,
        string $secret,
        #[ORM\Column(type: Types::JSON, nullable: true)]
        private ?array $tilesets = null,
        #[ORM\Column(type: Types::JSON)]
        private array $origins = [],
    ) {
        $this->id = Uuid::v7();
        $this->hash = hash('sha256', $secret);
        $this->hint = substr($secret, 0, 10);
        $this->createdAt = new \DateTimeImmutable();
    }

    /** Clé : préfixe + 32 octets aléatoires en base64url (caractères admis par le serveur de tuiles). */
    public static function generateSecret(): string
    {
        return self::PREFIX.rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): void
    {
        $this->name = $name;
    }

    public function getHash(): string
    {
        return $this->hash;
    }

    public function getHint(): string
    {
        return $this->hint;
    }

    /** @return list<string>|null */
    public function getTilesets(): ?array
    {
        return $this->tilesets;
    }

    /** @param list<string>|null $tilesets */
    public function setTilesets(?array $tilesets): void
    {
        $this->tilesets = $tilesets;
    }

    /** @return list<string> */
    public function getOrigins(): array
    {
        return $this->origins;
    }

    /** @param list<string> $origins */
    public function setOrigins(array $origins): void
    {
        $this->origins = $origins;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getRevokedAt(): ?\DateTimeImmutable
    {
        return $this->revokedAt;
    }

    public function isRevoked(): bool
    {
        return null !== $this->revokedAt;
    }

    public function revoke(): void
    {
        $this->revokedAt ??= new \DateTimeImmutable();
    }
}
