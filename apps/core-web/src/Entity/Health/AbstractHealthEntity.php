<?php

namespace App\Entity\Health;

use App\Entity\Education\AbstractEducationEntity;
use Doctrine\ORM\Mapping as ORM;

#[ORM\MappedSuperclass]
abstract class AbstractHealthEntity extends AbstractEducationEntity
{
}