<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\LocationKind;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/** Rangement physique : classeur, boîte… */
#[ORM\Entity]
#[ORM\Table(name: 'storage_location')]
#[ORM\UniqueConstraint(name: 'uniq_location_owner_name', columns: ['owner_id', 'name'])]
class StorageLocation
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private User $owner,
        #[ORM\Column(length: 80)]
        private string $name,
        #[ORM\Column(length: 10, enumType: LocationKind::class)]
        private LocationKind $kind = LocationKind::Binder,
    ) {
        $this->id = Uuid::v7();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getOwner(): User
    {
        return $this->owner;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getKind(): LocationKind
    {
        return $this->kind;
    }

    public function update(string $name, LocationKind $kind): void
    {
        $this->name = $name;
        $this->kind = $kind;
    }
}
