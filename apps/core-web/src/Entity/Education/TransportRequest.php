<?php

namespace App\Entity\Education;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'education_transport_request')]
class TransportRequest extends AbstractEducationEntity
{
    #[ORM\Column(type: Types::STRING, length: 80)]
    private string $protocol = '';

    #[ORM\ManyToOne(targetEntity: Student::class)]
    #[ORM\JoinColumn(nullable: false)]
    private ?Student $student = null;

    #[ORM\Column(type: Types::STRING, length: 255)]
    private string $requester = '';

    #[ORM\Column(type: Types::STRING, length: 80)]
    private string $requestType = '';

    #[ORM\Column(type: Types::STRING, length: 80)]
    private string $status = '';

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $analysisReason = null;

    public function getProtocol(): string
    {
        return $this->protocol;
    }

    public function setProtocol(string $protocol): void
    {
        $this->protocol = $protocol;
    }

    public function getStudent(): ?Student
    {
        return $this->student;
    }

    public function setStudent(?Student $student): void
    {
        $this->student = $student;
    }

    public function getRequester(): string
    {
        return $this->requester;
    }

    public function setRequester(string $requester): void
    {
        $this->requester = $requester;
    }

    public function getRequestType(): string
    {
        return $this->requestType;
    }

    public function setRequestType(string $requestType): void
    {
        $this->requestType = $requestType;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function setStatus(string $status): void
    {
        $this->status = $status;
    }

    public function getAnalysisReason(): ?string
    {
        return $this->analysisReason;
    }

    public function setAnalysisReason(?string $analysisReason): void
    {
        $this->analysisReason = $analysisReason;
    }
}