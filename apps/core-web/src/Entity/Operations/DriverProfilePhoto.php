<?php

namespace App\Entity\Operations;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'operations_driver_profile_photo')]
class DriverProfilePhoto
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\OneToOne(targetEntity: Driver::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Driver $driver;

    #[ORM\Column(length: 32)]
    private string $mimeType;

    #[ORM\Column(type: Types::TEXT)]
    private string $imageBase64;

    public function __construct(Driver $driver)
    {
        $this->driver = $driver;
    }

    public function replace(string $mimeType, string $contents): void
    {
        $this->mimeType = $mimeType;
        $this->imageBase64 = base64_encode($contents);
    }

    public function getMimeType(): string
    {
        return $this->mimeType;
    }

    public function getContents(): string|false
    {
        return base64_decode($this->imageBase64, true);
    }
}
