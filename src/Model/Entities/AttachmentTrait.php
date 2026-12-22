<?php

declare(strict_types=1);

namespace ADT\Kanbadt\Model\Entities;

use ADT\DoctrineAnonymization\AnonymizationType;
use ADT\DoctrineAnonymization\Attributes\Anonymize;
use Doctrine\ORM\Mapping as ORM;

/** Sloupce a metody přílohy tiketu (rozhraní Attachment); obsah drží AttachmentStorage */
trait AttachmentTrait
{
	#[ORM\ManyToOne(targetEntity: Ticket::class, inversedBy: 'attachments')]
	#[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
	protected Ticket $ticket;

	#[ORM\Column(length: 255)]
	protected string $storageKey;

	#[ORM\Column(length: 255)]
	#[Anonymize(AnonymizationType::FREE_TEXT)]
	protected string $name;

	#[ORM\Column(type: 'integer')]
	protected int $size;

	#[ORM\Column(length: 120)]
	protected string $contentType;

	#[ORM\ManyToOne(targetEntity: Member::class)]
	#[ORM\JoinColumn(name: 'created_by_id', nullable: true, onDelete: 'SET NULL')]
	protected ?Member $author = null;

	#[ORM\Column(type: 'datetime_immutable')]
	protected \DateTimeImmutable $createdAt;

	public function __construct()
	{
		$this->initAttachment();
	}

	protected function initAttachment(): void
	{
		$this->createdAt = new \DateTimeImmutable();
	}

	public function getTicket(): Ticket
	{
		return $this->ticket;
	}

	public function setTicket(Ticket $ticket): static
	{
		$this->ticket = $ticket;
		return $this;
	}

	public function getStorageKey(): string
	{
		return $this->storageKey;
	}

	public function setStorageKey(string $storageKey): static
	{
		$this->storageKey = $storageKey;
		return $this;
	}

	public function getName(): string
	{
		return $this->name;
	}

	public function setName(string $name): static
	{
		$this->name = $name;
		return $this;
	}

	public function getSize(): int
	{
		return $this->size;
	}

	public function setSize(int $size): static
	{
		$this->size = $size;
		return $this;
	}

	public function getContentType(): string
	{
		return $this->contentType;
	}

	public function setContentType(string $contentType): static
	{
		$this->contentType = $contentType;
		return $this;
	}

	public function getAuthor(): ?Member
	{
		return $this->author;
	}

	public function setAuthor(?Member $author): static
	{
		$this->author = $author;
		return $this;
	}

	public function getCreatedAt(): \DateTimeImmutable
	{
		return $this->createdAt;
	}

	public function isImage(): bool
	{
		return in_array($this->contentType, ['image/jpeg', 'image/png', 'image/gif', 'image/webp'], true);
	}
}
