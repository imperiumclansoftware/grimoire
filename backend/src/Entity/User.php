<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\UserRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity(repositoryClass: UserRepository::class)]
#[ORM\Table(name: 'app_user')]
class User implements UserInterface, PasswordAuthenticatedUserInterface
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    private Uuid $id;

    /** @var list<string> */
    #[ORM\Column]
    private array $roles = [];

    #[ORM\Column(nullable: true)]
    private ?string $password = null;

    /** Collection visible en lecture par les autres membres. */
    #[ORM\Column]
    private bool $collectionShared = false;

    /** Langue d'affichage des cartes : « fr » (repli sur l'anglais) ou « en ». */
    #[ORM\Column(length: 2)]
    private string $cardLang = 'fr';

    public function __construct(
        #[ORM\Column(length: 180, unique: true)]
        private string $email,
        /** Nom affiché aux autres membres (l'e-mail ne leur est jamais montré). */
        #[ORM\Column(length: 40, unique: true)]
        private string $displayName,
    ) {
        // UUID v7 : ordonné dans le temps, bon pour les index. Ce n'est PAS un contrôle d'accès.
        $this->id = Uuid::v7();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getEmail(): string
    {
        return $this->email;
    }

    public function getDisplayName(): string
    {
        return $this->displayName;
    }

    public function isCollectionShared(): bool
    {
        return $this->collectionShared;
    }

    public function getCardLang(): string
    {
        return $this->cardLang;
    }

    public function updateProfile(string $displayName, bool $collectionShared, string $cardLang): void
    {
        $this->cardLang = $cardLang;
        $this->displayName = $displayName;
        $this->collectionShared = $collectionShared;
    }

    /** @return non-empty-string */
    public function getUserIdentifier(): string
    {
        \assert('' !== $this->email);

        return $this->email;
    }

    /** @return list<string> */
    public function getRoles(): array
    {
        return array_values(array_unique([...$this->roles, 'ROLE_USER']));
    }

    /** @param list<string> $roles */
    public function setRoles(array $roles): void
    {
        $this->roles = $roles;
    }

    public function getPassword(): ?string
    {
        return $this->password;
    }

    /** Reçoit TOUJOURS un hash produit par UserPasswordHasherInterface, jamais un mot de passe en clair. */
    public function setPassword(string $hashedPassword): void
    {
        $this->password = $hashedPassword;
    }
}
