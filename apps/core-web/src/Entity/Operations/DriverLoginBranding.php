<?php

namespace App\Entity\Operations;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'operations_driver_login_branding')]
final class DriverLoginBranding
{
    public const DRIVER_ID = 1;
    public const SUPERVISOR_ID = 2;

    #[ORM\Id]
    #[ORM\Column]
    private int $id;

    #[ORM\Column(length: 32)]
    public string $mimeType;

    #[ORM\Column(type: 'text')]
    public string $imageBase64;
}
